<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\EquipmentSlot;
use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\OwnedItem;
use App\Models\Rules\DndItem;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Everything that can happen to items somebody owns: add, take away, move, wear, attune.
 * Call these inside a transaction, after lock().
 */
class Inventory
{
    // Which words in a worn item's name say where it goes. The catalog only knows "wondrous item".
    private const WORN = [
        'head' => 'hat|helm|helmet|headband|circlet|crown|goggles|eyes|mask',
        'amulet' => 'amulet|necklace|periapt|medallion|scarab|brooch|talisman|pendant',
        'cloak' => 'cloak|cape|mantle|wings',
        'armor' => 'robe|robes',
        'hands' => 'gloves?|gauntlets?|bracers?',
        'belt' => 'belt|girdle',
        'boots' => 'boots?|slippers|shoes|sandals|greaves',
    ];

    // One change at a time per campaign: otherwise two clicks could both take the last potion.
    public function lock(Campaign|Character $owner): void
    {
        $owner->campaign_id
            ? Campaign::whereKey($owner->campaign_id)->lockForUpdate()->first()
            : Character::whereKey($owner->id)->lockForUpdate()->first();
    }

    /**
     * Puts items in somebody's bag, on the stack of the same thing when there is one.
     *
     * @param  array<string, mixed>  $identity  see OwnedItem::IDENTITY; item_id is required
     * @param  bool  $limited  false when something is only being put back: then a full pouch must not stop it
     */
    public function add(Campaign|Character $owner, array $identity, int $quantity, bool $limited = true): OwnedItem
    {
        $new = new OwnedItem($this->normalize($identity));
        if ($limited && $owner instanceof Character && $new->isPotion()) {
            $this->mustFitPouch($owner, $quantity);
        }

        $same = $this->bag($owner)->first(fn (OwnedItem $o) => ! $o->is_attuned && $o->identity() === $new->identity());
        if ($same) {
            $same->increment('quantity', $quantity);

            return $same;
        }

        $new->quantity = $quantity;

        return $owner->items()->save($new);
    }

    public function take(OwnedItem $item, int $quantity): void
    {
        if ($quantity > $item->quantity) {
            $this->fail("There are only {$item->quantity} × {$item->name()}.", 'quantity');
        }
        $quantity === $item->quantity ? $item->delete() : $item->decrement('quantity', $quantity);
    }

    // Attunement and the slot stay behind: they belong to the wearer, not to the item.
    public function move(OwnedItem $item, int $quantity, Campaign|Character $to): OwnedItem
    {
        if ($item->owner()->is($to)) {
            $this->fail('It is already there.', 'character_id');
        }
        $identity = $item->identity();
        $this->take($item, $quantity);

        return $this->add($to, $identity, $quantity);
    }

    /**
     * Takes items by what they are instead of by row, for the session log. Belt potions go first
     * (that's the one you grab in a fight), then the bag, and worn things last.
     *
     * @param  array<string, mixed>  $wanted  item_id, magic_type_id, bonus, value_cp
     * @return list<array{0: array<string, mixed>, 1: int}> what was taken: [identity, quantity]
     */
    public function takeMatching(Campaign|Character $owner, array $wanted, int $quantity, string $name): array
    {
        $wanted = array_intersect_key($this->normalize($wanted), array_flip(['item_id', 'magic_type_id', 'bonus', 'value_cp']));
        $rows = $owner->items()->with(OwnedItem::DETAILS)->get()
            ->filter(fn (OwnedItem $o) => array_intersect_key($o->identity(), $wanted) === $wanted)
            ->sortBy(fn (OwnedItem $o) => match ($o->slot) {
                EquipmentSlot::Potion => 0, null => 1, default => 2
            });

        if ($rows->sum('quantity') < $quantity) {
            $who = $owner instanceof Character ? $owner->character_name : 'The party';
            $this->fail("{$who} only has {$rows->sum('quantity')} × {$name}.", 'details.items');
        }

        $taken = [];
        foreach ($rows as $row) {
            if ($quantity === 0) {
                break;
            }
            $part = min($quantity, $row->quantity);
            $taken[] = [$row->identity(), $part];
            $this->take($row, $part);
            $quantity -= $part;
        }

        return $taken;
    }

    // ---- Wearing ------------------------------------------------------------------------------

    /**
     * @param  list<string>  $tags  of the item or of one copy: "boots" says where it goes
     * @return list<EquipmentSlot> where this can go, the most likely place first; empty = nowhere
     */
    public static function slotsFor(DndItem $item, array $tags = []): array
    {
        $named = self::namedSlot($item, [...$item->tags ?? [], ...$tags]);

        $hands = [EquipmentSlot::RightHand, EquipmentSlot::LeftHand];

        return match (true) {
            $item->category === ItemCategory::Shield => array_reverse($hands),
            $item->kind === ItemKind::Armor => [EquipmentSlot::Armor],
            $item->kind === ItemKind::Weapon => [...$hands, EquipmentSlot::Utility],
            $item->category === ItemCategory::Potion => [EquipmentSlot::Potion],
            $item->category === ItemCategory::Ring => [EquipmentSlot::Ring],
            // Somebody said where it goes. The categories above can't be anything else.
            $item->equip_slot !== null => [$item->equip_slot],
            $item->kind === ItemKind::Accessory => self::wornSlots($named),
            // Loot typed in a hurry is "gear" until somebody describes it, but boots are boots.
            $item->category === ItemCategory::Gear && $item->campaign_id !== null && $named !== null
                => [$named, EquipmentSlot::Utility, ...$hands],
            // Torches, wands, tools, a rope kept at hand.
            default => [EquipmentSlot::Utility, ...$hands],
        };
    }

    /** @return list<EquipmentSlot> */
    private static function wornSlots(?EquipmentSlot $named): array
    {
        // When neither the name nor a tag tells (an Ioun Stone, homebrew), the player decides.
        return $named ? [$named] : [EquipmentSlot::Utility, ...array_map(EquipmentSlot::from(...), array_keys(self::WORN))];
    }

    // What the tags say, and otherwise the name: homebrew boots can be called "Warthog".
    /** @param list<string> $tags */
    private static function namedSlot(DndItem $item, array $tags): ?EquipmentSlot
    {
        foreach ([implode(', ', $tags), $item->item_name] as $text) {
            foreach ([...self::WORN, 'ring' => 'rings?'] as $slot => $words) {
                if (preg_match("/\b({$words})\b/i", $text)) {
                    return EquipmentSlot::from($slot);
                }
            }
        }

        return null;
    }

    // Puts ONE of a stack on. In a slot that exists once, it replaces what was there.
    public function equip(OwnedItem $item, ?EquipmentSlot $slot = null): void
    {
        $character = $item->character ?? $this->fail('Give it to a character first.', 'slot');
        $allowed = self::slotsFor($item->item, $item->tags ?? []);
        $slot ??= $allowed[0];
        if (! in_array($slot, $allowed, true)) {
            $this->fail("{$item->name()} can't go in the {$slot->label()} slot.", 'slot');
        }
        if ($item->slot === $slot) {
            return;
        }

        $hands = [EquipmentSlot::RightHand, EquipmentSlot::LeftHand];
        $twoHanded = $this->isTwoHanded($item) && in_array($slot, $hands, true);
        if ($twoHanded) {
            $slot = EquipmentSlot::RightHand; // shown in both hands
        }

        $worn = $character->items()->whereNotNull('slot')->whereKeyNot($item->id)->with(OwnedItem::DETAILS)->get();
        $inSlot = $worn->where('slot', $slot);

        // A weapon drawn from Utility changes places with the one in the right hand. That one never
        // leaves the character's hands, so it stays attuned.
        $swapped = $item->slot === EquipmentSlot::Utility && $slot === EquipmentSlot::RightHand
            ? $inSlot->first(fn (OwnedItem $o) => in_array(EquipmentSlot::Utility, self::slotsFor($o->item, $o->tags ?? []), true))
            : null;

        if (Limits::slot($slot) > 1) {
            if ($inSlot->sum('quantity') >= Limits::slot($slot)) {
                $this->fail('All '.Limits::slot($slot)." {$slot->label()} slots are in use. Unequip one first.", 'slot');
            }
        } else {
            $replaced = $worn->filter(fn (OwnedItem $o) => $o->slot === $slot
                // A two-handed weapon needs both hands, whichever of the two comes last.
                || (in_array($o->slot, $hands, true) && in_array($slot, $hands, true) && ($twoHanded || $this->isTwoHanded($o)))
                // You can't benefit from two shields.
                || ($item->item->category === ItemCategory::Shield && $o->item->category === ItemCategory::Shield));
            $replaced->reject(fn (OwnedItem $o) => $o->is($swapped))->each(fn (OwnedItem $o) => $this->unequip($o));
            $swapped?->update(['slot' => EquipmentSlot::Utility]); // the place $item leaves
        }

        $this->placeOne($item, $slot);
    }

    // Taking an item off also ends the attunement to it.
    public function unequip(OwnedItem $item): void
    {
        if (! $item->isEquipped()) {
            return;
        }
        if ($item->isPotion()) {
            $this->mustFitPouch($item->character, $item->quantity);
        }

        // Back on its stack, if there is one.
        $same = $this->bag($item->character)
            ->first(fn (OwnedItem $o) => ! $o->is_attuned && $o->identity() === $item->identity());
        if ($same) {
            $same->increment('quantity', $item->quantity);
            $item->delete();
        } else {
            $item->update(['slot' => null, 'is_attuned' => false]);
        }
    }

    // More than the limit is allowed on purpose (homebrew can give a 4th); the app shows a warning.
    public function attune(OwnedItem $item, bool $attuned): void
    {
        if (! $item->character_id) {
            $this->fail('Only a character can attune to an item.', 'is_attuned');
        }
        if ($attuned && ! $item->requiresAttunement()) {
            $this->fail("{$item->name()} doesn't need attunement.", 'is_attuned');
        }
        if ($attuned && $item->quantity > 1) {
            $item = $this->splitOne($item, $item->slot);
        }
        $item->update(['is_attuned' => $attuned]);
    }

    private function placeOne(OwnedItem $item, EquipmentSlot $slot): void
    {
        // Belt potions of one kind share a row, like in the pouch.
        $same = $slot === EquipmentSlot::Potion
            ? $item->character->items()->where('slot', $slot)->get()->first(fn (OwnedItem $o) => $o->identity() === $item->identity())
            : null;

        if ($same) {
            $same->increment('quantity');
            $this->take($item, 1);
        } elseif ($item->quantity === 1) {
            $item->update(['slot' => $slot]);
        } else {
            $this->splitOne($item, $slot);
        }
    }

    private function splitOne(OwnedItem $item, ?EquipmentSlot $slot): OwnedItem
    {
        $one = new OwnedItem([...$item->identity(), 'slot' => $slot]);
        $item->owner()->items()->save($one);
        $item->decrement('quantity');

        return $one;
    }

    private function isTwoHanded(OwnedItem $item): bool
    {
        return $item->item->weaponProperties->contains('slug', 'two-handed');
    }

    // ---- Shared -------------------------------------------------------------------------------

    private function mustFitPouch(Character $character, int $more): void
    {
        $max = Limits::potionPouch();
        $has = $this->bag($character)->filter->isPotion()->sum('quantity');
        if ($has + $more > $max) {
            $this->fail("{$character->character_name}'s potion pouch holds {$max} potions and has {$has}.", 'quantity');
        }
    }

    /** @return Collection<int, OwnedItem> what isn't worn */
    private function bag(Campaign|Character $owner): Collection
    {
        return $owner->items()->whereNull('slot')->with('item')->get();
    }

    // The same thing always looks the same, so identical copies can be compared with ===.
    /** @return array<string, mixed> */
    private function normalize(array $identity): array
    {
        $int = fn (string $key) => isset($identity[$key]) ? (int) $identity[$key] : null;

        return [
            'item_id' => $int('item_id'),
            'magic_type_id' => $int('magic_type_id'),
            'bonus' => $int('bonus') ?? 0,
            'value_cp' => $int('value_cp'),
            'tags' => ItemTags::clean($identity['tags'] ?? null),
            'note' => trim($identity['note'] ?? '') ?: null,
        ];
    }

    private function fail(string $message, string $field): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
