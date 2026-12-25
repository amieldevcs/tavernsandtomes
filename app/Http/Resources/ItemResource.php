<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\EquipmentSlot;
use App\Models\Rules\DndItem;
use App\Services\Inventory\Inventory;
use App\Services\Inventory\ItemTags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// An item in the compendium with all its details, for the item card and the edit form.
class ItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->item_id,
            'name' => $this->item_name,
            'kind' => $this->kind,
            'category' => $this->category,
            'equip_slot' => $this->equip_slot, // chosen by hand; null = automatic, see slots
            'rarity' => $this->rarity,
            'is_magical' => $this->is_magical,
            'requires_attunement' => $this->requires_attunement,
            'attunement_by' => $this->attunement_by,
            'is_magic_type' => $this->is_magic_type,
            'description' => $this->description,
            'image_url' => $this->pictureUrl(),
            'cost_cp' => $this->cost_cp,
            'weight' => $this->weight === null ? null : (float) $this->weight,
            'tags' => ItemTags::for($this->resource),
            'own_tags' => $this->tags ?? [], // the ones added by hand, for the form
            'bonuses' => $this->bonuses ?? [],
            'slots' => array_map(fn (EquipmentSlot $s) => $s->value, Inventory::slotsFor($this->resource)),
            'source' => $this->source,
            // shared = as in the rules; edited = this campaign's version of one; homebrew = its own.
            'origin' => match (true) {
                $this->campaign_id === null => 'shared',
                $this->replaces_item_id !== null => 'edited',
                default => 'homebrew',
            },
            'armor' => self::armor($this->resource),
            'weapon' => self::weapon($this->resource),
        ];
    }

    // The numbers of a weapon or armor; $bonus is the +1 of an owned copy.
    /** @return array<string, mixed>|null */
    public static function armor(DndItem $item, int $bonus = 0): ?array
    {
        $armor = $item->armorStats;

        return $armor ? [
            'base_ac' => $armor->base_ac + $bonus,
            'max_dex_bonus' => $armor->max_dex_bonus,
            'strength_required' => $armor->strength_required,
            'stealth_disadvantage' => $armor->stealth_disadvantage,
        ] : null;
    }

    /** @return array<string, mixed>|null */
    public static function weapon(DndItem $item): ?array
    {
        $weapon = $item->weaponStats;

        return $weapon ? [
            'weapon_class' => $weapon->weapon_class,
            'range_type' => $weapon->range_type,
            'damage_dice' => $weapon->damage_dice,
            'two_handed_damage_dice' => $weapon->two_handed_damage_dice,
            'damage_type' => $weapon->damageType?->damage_type_name,
            // In feet. A melee weapon that can be thrown has only the throw range.
            'range_normal' => $weapon->range_normal,
            'range_long' => $weapon->range_long,
            'throw_range_normal' => $weapon->throw_range_normal,
            'throw_range_long' => $weapon->throw_range_long,
            'properties' => $item->weaponProperties->where('type', 'property')->pluck('property_name')->values(),
        ] : null;
    }
}
