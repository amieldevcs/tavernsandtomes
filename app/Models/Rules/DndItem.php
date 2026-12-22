<?php

namespace App\Models\Rules;

use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// An item in the shared catalog, or a magic type that goes on one (see the items migration).
// Imported by dnd:sync-rules.
class DndItem extends Model
{
    protected $table = 'dnd_items';
    protected $primaryKey = 'item_id';
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => ItemKind::class,
            'category' => ItemCategory::class,
            'is_magical' => 'boolean',
            'requires_attunement' => 'boolean',
            'is_magic_type' => 'boolean',
            'bonuses' => 'array',
        ];
    }

    // Only normal weapons / armor have these; a magic type takes them from its base item.
    public function weaponStats(): HasOne
    {
        return $this->hasOne(DndWeaponStats::class, 'item_id', 'item_id');
    }

    public function armorStats(): HasOne
    {
        return $this->hasOne(DndArmorStats::class, 'item_id', 'item_id');
    }

    public function weaponProperties(): BelongsToMany
    {
        return $this->belongsToMany(DndWeaponProperty::class, 'dnd_item_weapon_properties', 'item_id', 'weapon_property_id');
    }

    // On a magic type: the items it can go on (Flame Tongue -> the swords).
    public function baseItems(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'dnd_item_bases', 'magic_type_id', 'base_item_id');
    }

    // The other way round, on a base item: the magic types that fit it.
    public function magicTypes(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'dnd_item_bases', 'base_item_id', 'magic_type_id');
    }
}
