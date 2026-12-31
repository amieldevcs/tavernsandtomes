<?php

declare(strict_types=1);

namespace App\Models\Rules;

use App\Enums\EquipmentSlot;
use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

// An item in the shared catalog, or a magic type that goes on one (see the items migration).
// Imported by dnd:sync-rules.
class DndItem extends Model
{
    protected $table = 'dnd_items';
    protected $primaryKey = 'item_id';
    protected $guarded = [];

    public const SHARED = 'shared';

    // Everything that reads the rules (the importer, starting items, proficiencies) means the
    // shared catalog. So a campaign's own items are left out unless somebody asks for them:
    // see forCampaign() and OwnedItem::item().
    protected static function booted(): void
    {
        static::addGlobalScope(self::SHARED, fn (Builder $query) => $query->whereNull('dnd_items.campaign_id'));
    }

    // What one campaign can choose from: the shared items, except the ones it has its own version
    // of, plus its own.
    public static function forCampaign(Campaign $campaign): Builder
    {
        return static::withoutGlobalScope(self::SHARED)
            ->where('ruleset', $campaign->ruleset)
            ->where(fn (Builder $q) => $q->where('campaign_id', $campaign->campaign_id)
                ->orWhere(fn (Builder $q) => $q->whereNull('campaign_id')
                    ->whereNotIn('item_id', static::withoutGlobalScope(self::SHARED)
                        ->where('campaign_id', $campaign->campaign_id)
                        ->whereNotNull('replaces_item_id')->select('replaces_item_id'))));
    }

    // Everything the campaigns made, of all campaigns together. Only for the admin panel.
    public static function homebrew(): Builder
    {
        return static::withoutGlobalScope(self::SHARED)->select('dnd_items.*')->whereNotNull('dnd_items.campaign_id');
    }

    // Empty for the shared rules items.
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }

    // The rules item this one was edited from.
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_item_id', 'item_id');
    }

    // The uploaded picture, or the one from the rules API.
    public function pictureUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : $this->image_url;
    }

    protected function casts(): array
    {
        return [
            'kind' => ItemKind::class,
            'category' => ItemCategory::class,
            'equip_slot' => EquipmentSlot::class,
            'is_magical' => 'boolean',
            'requires_attunement' => 'boolean',
            'is_magic_type' => 'boolean',
            'bonuses' => 'array',
            'tags' => 'array',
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
