<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Coin;
use App\Enums\LedgerType;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\GameSessionEvent;
use App\Models\LedgerEntry;
use App\Models\OwnedItem;
use App\Models\SessionItemMove;
use Illuminate\Validation\ValidationException;

/**
 * What a line in the session log does to the inventory and the money:
 *
 *  - details.loot   items that come in (looted, bought, crafted) -> to_character, or the party
 *  - details.items  items that go out <- from_character, or the party. "gave" hands them to
 *                   to_character (or the party); "used" and "sold" make them disappear, and so
 *                   does "gave" with to_npc: an NPC has no inventory of its own
 *  - gold_delta     money of gold_character, or of the party
 *
 * Everything can be undone, so editing or deleting a line corrects the inventory as well.
 * Call it inside a transaction.
 */
class LogEffects
{
    // The parts of details that move items. Changing anything else leaves the inventory alone.
    private const ITEM_KEYS = ['loot', 'items', 'from_character', 'to_character', 'to_npc'];

    private const GIVE = 'gave';

    private readonly CampaignCatalog $catalog;

    public function __construct(
        private readonly Campaign $campaign,
        private readonly Inventory $inventory = new Inventory,
        private readonly Purse $purse = new Purse,
    ) {
        $this->catalog = new CampaignCatalog($campaign);
    }

    /**
     * Links the typed items to real ones and adds the names the log shows.
     *
     * @param  array<string, mixed>|null  $details
     * @return array<string, mixed>|null
     */
    public function prepare(?array $details): ?array
    {
        foreach (['loot', 'items'] as $key) {
            foreach ($details[$key] ?? [] as $i => $row) {
                $details[$key][$i] = $this->link($row, isLoot: $key === 'loot');
            }
        }
        foreach (['from', 'to'] as $side) {
            if ($details !== null && (isset($details['loot']) || isset($details['items']))) {
                $details["{$side}_name"] = $this->owner($details["{$side}_character"] ?? null) instanceof Character
                    ? $this->owner($details["{$side}_character"])->character_name : 'Party';
            }
        }
        if (isset($details['items'], $details['to_npc'])) {
            $details['to_name'] = $details['to_npc'];
        }
        if (isset($details['gold_character'])) {
            $details['gold_name'] = $this->owner($details['gold_character'])->character_name;
        }

        return $details;
    }

    public function apply(GameSessionEvent $event): void
    {
        $this->applyItems($event);
        $this->applyMoney($event);
    }

    // Takes lines back, in the order given. All of them together, because a purse only has to add
    // up at the end: halfway through deleting a session it may be below zero for a moment.
    public function revert(GameSessionEvent ...$events): void
    {
        $lost = [];
        foreach ($events as $event) {
            $this->revertItems($event);
            $lost += $this->revertMoney($event);
        }
        $this->mustStillCover($lost);
    }

    // Saves an edited line. $event still has its old values in the database.
    public function update(GameSessionEvent $event): void
    {
        $itemsOf = fn (?array $details, ?string $action) => [
            // Loose comparison further down: the order of JSON keys means nothing.
            array_filter(array_intersect_key($details ?? [], array_flip(self::ITEM_KEYS)), fn ($v) => $v !== null),
            $action === self::GIVE,
        ];
        $changed = $itemsOf($event->getOriginal('details'), $event->getOriginal('log_action')) != $itemsOf($event->details, $event->log_action);

        // Only when the items themselves changed: fixing a typo in a note must not fail because
        // the party sold the loot in the meantime.
        if ($changed) {
            $this->revertItems($event);
        }
        $event->save();
        if ($changed) {
            $this->applyItems($event);
        }

        // The entry copies the note, so it's simply written again.
        $lost = $this->revertMoney($event);
        $this->applyMoney($event);
        $this->mustStillCover($lost); // the gold may have been removed, or moved to someone else
    }

    // ---- Items --------------------------------------------------------------------------------

    private function applyItems(GameSessionEvent $event): void
    {
        $details = $event->details ?? [];
        $to = $this->owner($details['to_character'] ?? null);

        foreach ($details['loot'] ?? [] as $row) {
            $this->inventory->add($to, $row, $row['quantity']);
            $this->record($event, $row, $row['quantity'], null, $to);
        }

        $from = $this->owner($details['from_character'] ?? null);
        // To an NPC it leaves the inventory like something used up: there is nobody to add it to.
        $gives = $event->log_action === self::GIVE && ! isset($details['to_npc']);
        if ($gives && isset($details['items']) && $from->is($to)) {
            $this->fail('Choose somebody else to give the items to.');
        }
        foreach ($details['items'] ?? [] as $row) {
            foreach ($this->inventory->takeMatching($from, $row, $row['quantity'], $row['name']) as [$identity, $quantity]) {
                if ($gives) {
                    $this->inventory->add($to, $identity, $quantity);
                }
                $this->record($event, $identity, $quantity, $from, $gives ? $to : null);
            }
        }
    }

    private function revertItems(GameSessionEvent $event): void
    {
        // Backwards, so a line that touched the same item twice ends where it began.
        foreach (SessionItemMove::where('event_id', $event->getKey())->orderByDesc('id')->get() as $move) {
            $identity = $move->only(OwnedItem::IDENTITY);
            if ($to = $this->side($move, 'to')) {
                $name = (new OwnedItem($identity))->name();
                $this->inventory->takeMatching($to, $identity, $move->quantity, $name);
            }
            if ($from = $this->side($move, 'from')) {
                $this->inventory->add($from, $identity, $move->quantity, limited: false);
            }
            $move->delete();
        }
    }

    /** @param array<string, mixed> $identity */
    private function record(GameSessionEvent $event, array $identity, int $quantity, Campaign|Character|null $from, Campaign|Character|null $to): void
    {
        $side = fn (string $name, Campaign|Character|null $owner) => [
            "{$name}_owner" => $owner ? OwnedItem::ownerKind($owner) : null,
            "{$name}_character_id" => $owner instanceof Character ? $owner->id : null,
        ];
        SessionItemMove::create([
            'event_id' => $event->getKey(), 'quantity' => $quantity,
            ...array_intersect_key($identity, array_flip(OwnedItem::IDENTITY)),
            ...$side('from', $from), ...$side('to', $to),
        ]);
    }

    private function side(SessionItemMove $move, string $side): Campaign|Character|null
    {
        return $move->{"{$side}_owner"} === null ? null : $this->owner($move->{"{$side}_character_id"});
    }

    // ---- Money --------------------------------------------------------------------------------

    private function applyMoney(GameSessionEvent $event): void
    {
        $details = $event->details ?? [];
        // Typed in gold pieces; 0.1 is one silver. round(): 0.29 * 100 is 28.999... in a computer.
        $copper = (int) round(($details['gold_delta'] ?? 0) * 100);
        if ($copper === 0) {
            return;
        }

        $owner = $this->owner($details['gold_character'] ?? null);
        $this->purse->change($owner, $copper, [
            'type' => $event->log_action === 'sold' ? LedgerType::Sold : LedgerType::forAmount($copper),
            'session_id' => $event->session_id,
            'event_id' => $event->getKey(),
            'items' => $this->itemList([...$details['loot'] ?? [], ...$details['items'] ?? []]),
            'description' => $event->note,
            'entry_date' => $event->gameSession->session_date->toDateString(),
        ], Coin::tryFrom($details['gold_coin'] ?? '') ?? Coin::Gold);

        // The party may go below zero here: the log is often written after the fact and in any
        // order. A character's own purse can't.
        if ($owner instanceof Character) {
            $this->purse->mustCover($owner, 'details.gold_delta');
        }
    }

    /** @return array<int, Character> the characters who lost money by it, by id */
    private function revertMoney(GameSessionEvent $event): array
    {
        $lost = [];
        foreach (LedgerEntry::where('event_id', $event->getKey())->with('character')->get() as $entry) {
            $this->purse->undo($entry);
            if ($entry->character && $entry->amount_cp > 0) {
                $lost[$entry->character->id] = $entry->character;
            }
        }

        return $lost;
    }

    // Gold that was already spent can't be taken back. Only for characters: the party may go
    // below zero through the log (see applyMoney).
    /** @param array<int, Character> $characters */
    private function mustStillCover(array $characters): void
    {
        foreach ($characters as $character) {
            $this->purse->mustCover($character, 'details.gold_delta');
        }
    }

    // "Rope × 2, Torch"
    /** @param list<array<string, mixed>> $rows */
    public static function itemList(array $rows): ?string
    {
        return implode(', ', array_map(
            fn (array $row) => $row['name'].(($row['quantity'] ?? 1) > 1 ? " × {$row['quantity']}" : ''), $rows)) ?: null;
    }

    // ---- Shared -------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function link(array $row, bool $isLoot): array
    {
        // Only loot may bring a new item into the campaign. You can't use what doesn't exist.
        $item = $isLoot || isset($row['item_id'])
            ? $this->catalog->resolve($row)
            : ($this->catalog->findByName($row['name']) ?? $this->fail("Nobody has {$row['name']}."));
        $type = $this->catalog->resolveMagicType($row['magic_type_id'] ?? null, $item);

        $owned = new OwnedItem([
            'item_id' => $item->item_id, 'magic_type_id' => $type?->item_id,
            'bonus' => $row['bonus'] ?? 0, 'value_cp' => $row['value_cp'] ?? null,
        ]);

        return [
            'name' => $owned->name(),
            'quantity' => (int) ($row['quantity'] ?? 1), // no quantity = one of them
            'item_id' => $owned->item_id,
            'magic_type_id' => $owned->magic_type_id,
            'bonus' => $owned->bonus,
            'value_cp' => $owned->value_cp,
            'is_magical' => $owned->isMagical(),
            'requires_attunement' => $owned->requiresAttunement(),
        ];
    }

    // Null = the party. Only characters of this campaign.
    private function owner(int|string|null $characterId): Campaign|Character
    {
        return $characterId === null
            ? $this->campaign
            : ($this->campaign->characters()->find($characterId) ?? $this->fail('That character is not in this campaign.'));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['details.items' => $message]);
    }
}
