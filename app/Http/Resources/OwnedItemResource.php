<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\EquipmentSlot;
use App\Models\OwnedItem;
use App\Services\Inventory\Inventory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One owned item, finished: the magic type and the +1 are already worked into the name, rarity
 * and numbers. Load OwnedItem::DETAILS first.
 *
 * @mixin OwnedItem
 */
class OwnedItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $item = $this->item;
        $type = $this->magicType;

        return [
            'id' => $this->id,
            'character_id' => $this->character_id, // null = the party inventory
            'item_id' => $this->item_id,
            'magic_type_id' => $this->magic_type_id,
            'bonus' => $this->bonus,

            'name' => $this->name(),
            'kind' => $item->kind,
            'category' => $item->category,
            'rarity' => $this->rarity(),
            'is_magical' => $this->isMagical(),
            'requires_attunement' => $this->requiresAttunement(),
            'attunement_by' => $type?->attunement_by ?? $item->attunement_by,
            // Both texts: what the magic does, then what the weapon under it is.
            'description' => implode("\n\n", array_filter([$type?->description, $item->description])) ?: null,
            'image_url' => $type?->pictureUrl() ?? $item->pictureUrl(),
            'weight' => $item->weight === null ? null : (float) $item->weight,
            'bonuses' => [...($type->bonuses ?? []), ...($item->bonuses ?? [])],
            'source' => $type->source ?? $item->source,

            'quantity' => $this->quantity,
            // What one is worth: this copy's own value, or the price in the rules. null = unknown.
            'value_cp' => $this->value_cp ?? $item->cost_cp,
            'own_value_cp' => $this->value_cp,
            'tags' => $this->allTags(),
            'own_tags' => $this->tags ?? [],
            'note' => $this->note,

            'slot' => $this->slot,
            'slots' => array_map(fn (EquipmentSlot $s) => $s->value, Inventory::slotsFor($item, $this->tags ?? [])),
            'is_equipped' => $this->isEquipped(),
            'is_attuned' => $this->is_attuned,

            'armor' => ItemResource::armor($item, $this->bonus),
            'weapon' => ItemResource::weapon($item),
        ];
    }
}
