<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentSlot;
use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Models\Rules\DndItem;
use App\Services\Inventory\ItemTags;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something the party or a character owns: a catalog item, plus what makes this copy special
 * (a magic type, +1, its value, tags).
 *
 * Change these through App\Services\Inventory\Inventory: it keeps stacks, slots and limits right.
 */
class OwnedItem extends Model
{
    // Everything the app needs to describe an item, so a list doesn't query once per row.
    public const DETAILS = [
        'item.armorStats', 'item.weaponStats.damageType', 'item.weaponProperties', 'magicType',
    ];

    // What makes two copies the same thing. Only then may they share a stack.
    public const IDENTITY = ['item_id', 'magic_type_id', 'bonus', 'value_cp', 'tags', 'note'];

    // campaign_id and character_id are NOT fillable: rows are only made through an owner's items().
    protected $fillable = [
        'item_id', 'magic_type_id', 'bonus', 'quantity', 'slot', 'is_attuned', 'value_cp', 'tags', 'note',
    ];

    // The same as the column defaults, so a new model already has them before it's read back.
    protected $attributes = ['bonus' => 0, 'quantity' => 1, 'is_attuned' => false];

    protected function casts(): array
    {
        return [
            'slot' => EquipmentSlot::class,
            'is_attuned' => 'boolean',
            'bonus' => 'integer',
            'quantity' => 'integer',
            'value_cp' => 'integer',
            'tags' => 'array',
        ];
    }

    // DndItem hides campaign-made items by default; an owned item may well be one.
    public function item(): BelongsTo
    {
        return $this->belongsTo(DndItem::class, 'item_id', 'item_id')->withoutGlobalScope(DndItem::SHARED);
    }

    public function magicType(): BelongsTo
    {
        return $this->belongsTo(DndItem::class, 'magic_type_id', 'item_id')->withoutGlobalScope(DndItem::SHARED);
    }

    // Empty for something the party holds.
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }

    public function owner(): Campaign|Character|null
    {
        return $this->character_id ? $this->character : $this->campaign;
    }

    /** @return array<string, mixed> */
    public function identity(): array
    {
        return array_combine(self::IDENTITY, array_map(fn (string $key) => $this->{$key}, self::IDENTITY));
    }

    public function isEquipped(): bool
    {
        return $this->slot !== null;
    }

    public function isPotion(): bool
    {
        return $this->item->category === ItemCategory::Potion;
    }

    // "Vicious Battleaxe +1"
    public function name(): string
    {
        $name = $this->item->item_name;
        if ($this->magicType) {
            // No pattern: the type fits one base only and is the finished name (Dwarven Plate).
            $name = $this->magicType->name_pattern
                ? str_replace('{item}', $name, $this->magicType->name_pattern)
                : $this->magicType->item_name;
        }

        return $this->bonus ? "{$name} +{$this->bonus}" : $name;
    }

    public function isMagical(): bool
    {
        return $this->bonus > 0 || $this->magicType !== null || $this->item->is_magical;
    }

    public function requiresAttunement(): bool
    {
        return $this->item->requires_attunement || ($this->magicType?->requires_attunement ?? false);
    }

    public function rarity(): ?string
    {
        $rarity = $this->magicType?->rarity ?? $this->item->rarity;
        if ($rarity !== null || $this->bonus === 0) {
            return $rarity;
        }

        // The Dungeon Master's Guide: weapons, shields and ammunition +1/+2/+3 are uncommon, rare
        // and very rare. Armor is one step rarer.
        $isArmor = $this->item->kind === ItemKind::Armor && $this->item->category !== ItemCategory::Shield;

        return ['uncommon', 'rare', 'very_rare', 'legendary'][$this->bonus - 1 + ($isArmor ? 1 : 0)];
    }

    /** @return list<string> */
    public function allTags(): array
    {
        return ItemTags::for($this->item, $this->tags ?? []);
    }

    // Which of the three owners a log line or a transfer means.
    public static function ownerKind(Campaign|Character $owner): string
    {
        return $owner instanceof Character ? 'character' : 'party';
    }
}
