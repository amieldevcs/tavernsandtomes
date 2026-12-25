<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Models\Campaign;
use App\Models\OwnedItem;
use App\Models\Rules\DndDamageType;
use App\Models\Rules\DndItem;
use App\Models\SessionItemMove;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The compendium as ONE campaign sees it: the shared items, its own homebrew, and its own version
 * of shared items somebody edited. Other campaigns never notice.
 */
class CampaignCatalog
{
    private const FIELDS = [
        'item_name', 'rarity', 'is_magical', 'requires_attunement', 'attunement_by', 'description',
        'cost_cp', 'weight', 'tags', 'equip_slot', 'bonuses',
    ];

    public function __construct(private readonly Campaign $campaign) {}

    public function find(int $id): ?DndItem
    {
        $item = DndItem::withoutGlobalScope(DndItem::SHARED)->where('ruleset', $this->campaign->ruleset)
            ->where(fn ($q) => $q->whereNull('campaign_id')->orWhere('campaign_id', $this->campaign->campaign_id))
            ->find($id);

        // Somebody may have edited the item after this id was handed out: use the campaign's version.
        return $item && $item->campaign_id === null
            ? (DndItem::withoutGlobalScope(DndItem::SHARED)->where('campaign_id', $this->campaign->campaign_id)
                ->where('replaces_item_id', $item->item_id)->first() ?? $item)
            : $item;
    }

    public function findByName(string $name): ?DndItem
    {
        return DndItem::forCampaign($this->campaign)->where('is_magic_type', false)
            ->whereRaw('lower(item_name) = ?', [mb_strtolower(trim($name))])
            ->orderByRaw('campaign_id is null')->first(); // the campaign's own first
    }

    /**
     * What a form means: an item from the list, or free text. Unknown text becomes a homebrew
     * item, so loot never has to wait until somebody describes it.
     *
     * @param  array<string, mixed>  $row  item_id?, name?, is_magical?, requires_attunement?
     */
    public function resolve(array $row): DndItem
    {
        $item = isset($row['item_id']) ? $this->find((int) $row['item_id']) : null;
        $name = trim($row['name'] ?? '');
        $item ??= $name !== '' ? $this->findByName($name) : null;
        if ($item) {
            return $item;
        }
        if ($name === '') {
            throw ValidationException::withMessages(['item_id' => 'That item does not exist in this campaign.']);
        }

        return $this->create([
            'item_name' => $name,
            'category' => ItemCategory::Gear->value,
            'is_magical' => ($row['is_magical'] ?? false) || ($row['requires_attunement'] ?? false),
            'requires_attunement' => $row['requires_attunement'] ?? false,
        ]);
    }

    // A magic type must fit the item it's put on: no Flame Tongue bow.
    public function resolveMagicType(?int $id, DndItem $base): ?DndItem
    {
        $type = $id ? $this->find($id) : null;
        if ($id && ! ($type?->is_magic_type && $this->basesOf($type)->whereKey($base->item_id)->exists())) {
            throw ValidationException::withMessages(['magic_type_id' => 'That magic type does not fit this item.']);
        }

        return $type;
    }

    /**
     * The items a magic type fits, in this campaign's versions.
     *
     * The links are only stored between the shared originals, because the rules sync rewrites
     * them. So an edited sword or type is looked up through the one it replaces.
     */
    public function basesOf(DndItem $type): Builder
    {
        $links = DB::table('dnd_item_bases')->select('base_item_id')
            ->where('magic_type_id', $type->replaces_item_id ?? $type->item_id);

        return DndItem::forCampaign($this->campaign)
            ->whereIn(DB::raw('coalesce(replaces_item_id, item_id)'), $links)->orderBy('item_name');
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): DndItem
    {
        $item = new DndItem([
            'ruleset' => $this->campaign->ruleset,
            'slug' => 'homebrew-'.Str::lower((string) Str::ulid()),
            'source' => 'Homebrew',
            'campaign_id' => $this->campaign->campaign_id,
        ]);

        return $this->fill($item, $data);
    }

    /**
     * Changes an item for this campaign. Editing a shared one first makes the campaign its own copy.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(DndItem $item, array $data): DndItem
    {
        return $this->fill($this->own($item), $data);
    }

    public function own(DndItem $item): DndItem
    {
        if ($item->campaign_id !== null) {
            return $item;
        }

        $copy = $item->replicate(['item_id'])->fill([
            'campaign_id' => $this->campaign->campaign_id, 'replaces_item_id' => $item->item_id,
        ]);
        $copy->save();
        foreach (['weaponStats', 'armorStats'] as $stats) {
            if ($item->{$stats}) {
                $copy->{$stats}()->create($item->{$stats}->replicate()->toArray());
            }
        }
        $copy->weaponProperties()->sync($item->weaponProperties->modelKeys());

        $this->swap($item->item_id, $copy->item_id);

        return $copy->refresh();
    }

    // An edited item goes back to the original; homebrew is deleted, but only when nobody has it.
    public function remove(DndItem $item): void
    {
        if ($item->replaces_item_id) {
            $this->swap($item->item_id, $item->replaces_item_id);
        } elseif ($this->owned()->where(fn ($q) => $q->where('item_id', $item->item_id)->orWhere('magic_type_id', $item->item_id))->exists()
            || SessionItemMove::where('item_id', $item->item_id)->orWhere('magic_type_id', $item->item_id)->exists()) {
            throw ValidationException::withMessages(['item' => "{$item->item_name} is in an inventory or a session log, so it can't be deleted."]);
        }
        $item->delete();
    }

    // Everything this campaign owns or logged points at the other version from now on.
    private function swap(int $from, int $to): void
    {
        $events = DB::table('game_session_events')->select('game_session_event_id')
            ->join('game_sessions', 'game_sessions.session_id', '=', 'game_session_events.session_id')
            ->where('game_sessions.campaign_id', $this->campaign->campaign_id);

        foreach (['item_id', 'magic_type_id'] as $column) {
            $this->owned()->where($column, $from)->update([$column => $to]);
            SessionItemMove::whereIn('event_id', $events)->where($column, $from)->update([$column => $to]);
        }
    }

    // The party's items and those of every character in the campaign.
    private function owned(): Builder
    {
        return OwnedItem::query()->where(fn ($q) => $q->where('campaign_id', $this->campaign->campaign_id)
            ->orWhereIn('character_id', $this->campaign->characters()->select('id')));
    }

    /** @param array<string, mixed> $data only what is being changed */
    private function fill(DndItem $item, array $data): DndItem
    {
        $item->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        if (array_key_exists('tags', $data)) {
            $item->tags = ItemTags::clean($data['tags']);
        }
        if (array_key_exists('bonuses', $data)) {
            $item->bonuses = $data['bonuses'] ?: null; // the column says NULL for "none", never []
        }
        if (isset($data['category']) && $data['category'] !== $item->category?->value) {
            $item->category = $data['category'];
            $item->kind = match ($item->category) {
                ItemCategory::Weapon => ItemKind::Weapon,
                ItemCategory::Armor, ItemCategory::LightArmor, ItemCategory::MediumArmor,
                ItemCategory::HeavyArmor, ItemCategory::Shield => ItemKind::Armor,
                ItemCategory::Ring, ItemCategory::WondrousItem => ItemKind::Accessory,
                default => ItemKind::Other,
            };
        }
        // Something you attune to is magical by definition.
        $item->is_magical = $item->is_magical || $item->requires_attunement;
        $item->save();

        if ($item->kind === ItemKind::Weapon && isset($data['weapon'])) {
            $stats = $data['weapon'];
            if (array_key_exists('damage_type', $stats)) {
                $stats['damage_type_id'] = DndDamageType::where('ruleset', $item->ruleset)
                    ->whereRaw('lower(damage_type_name) = ?', [mb_strtolower((string) $stats['damage_type'])])->value('damage_type_id');
                unset($stats['damage_type']);
            }
            $item->weaponStats()->updateOrCreate([], $stats + ($item->weaponStats ? [] : ['weapon_class' => 'simple', 'range_type' => 'melee']));
        }
        if ($item->kind === ItemKind::Armor && isset($data['armor'])) {
            $item->armorStats()->updateOrCreate([], $data['armor']);
        }

        return $item->refresh();
    }
}
