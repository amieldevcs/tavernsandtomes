<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Models\Rules\DndDamageType;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndWeaponProperty;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * GET /equipment and /magic-items -> dnd_items and its tables (weapon stats, armor stats,
 * weapon properties, and which base items a magic type fits), then our own items.csv on top.
 *
 * Run AFTER damage types and weapon properties; missing links are skipped, like in SpellImporter.
 */
class ItemImporter extends RulesImporter
{
    // The API's equipment categories we keep => ours. In this order: a 2024 quarterstaff is both a
    // weapon and an arcane focus, and the first match wins.
    private const EQUIPMENT_CATEGORIES = [
        'weapon' => ItemCategory::Weapon,
        'weapons' => ItemCategory::Weapon,
        'light-armor' => ItemCategory::LightArmor,
        'medium-armor' => ItemCategory::MediumArmor,
        'heavy-armor' => ItemCategory::HeavyArmor,
        'shields' => ItemCategory::Shield,
        'ammunition' => ItemCategory::Ammunition,
        'tools' => ItemCategory::Tool,
        'adventuring-gear' => ItemCategory::Gear,
    ];

    private const SKIPPED_CATEGORIES = ['mounts-and-vehicles', 'equipment-packs'];

    // "+1 / +2 / +3" rows: the plus will be a number on the owned item, not an item of its own.
    // (2024 also has a magic "shield", with the same slug as the normal one.)
    private const PLUS_ITEMS = '/^(weapon|armor|shield|ammunition)(-[123])?$/';

    // The API files cloaks and bags alike under "wondrous items". These words in the name mean
    // it's worn. An item they get wrong is fixed with the `kind` column in items.csv.
    private const WORN_WORDS = [
        'amulet', 'belt', 'boots', 'bracers', 'brooch', 'cape', 'circlet', 'cloak', 'eyes', 'gauntlets',
        'gloves', 'goggles', 'hat', 'headband', 'helm', 'ioun', 'mantle', 'medallion', 'necklace',
        'periapt', 'robe', 'scarab', 'slippers', 'talisman', 'winged', 'wings',
    ];

    public const RARITIES = ['common', 'uncommon', 'rare', 'very_rare', 'legendary', 'artifact'];

    private const COPPER_PER_COIN = ['cp' => 1, 'sp' => 10, 'ep' => 50, 'gp' => 100, 'pp' => 1000];

    public function __construct(
        DndApiClient $api,
        private readonly BaseItemMatcher $matcher,
        private readonly ItemCorrections $corrections,
    ) {
        parent::__construct($api);
    }

    public function import(string $ruleset, ?callable $progress = null): int
    {
        $api = $this->api->forRuleset($ruleset);
        $this->warnings = [];

        // Normal equipment first: magic types link to it.
        $imported = $this->importEquipment($ruleset, $this->details($api, 'equipment'), $progress);

        // A row with variants is only a heading: nobody finds "Potion of Healing (rarity varies)",
        // they find one of its variants, which have rows of their own.
        $magicItems = array_filter(
            $this->details($api, 'magic-items'),
            fn (array $detail) => empty($detail['variants']) && ! preg_match(self::PLUS_ITEMS, $detail['index']),
        );
        $imported += $this->importMagicItems($ruleset, $magicItems, $progress);

        // Last, so our own data always wins from the API's.
        array_push($this->warnings, ...$this->corrections->apply($ruleset));

        return $imported;
    }

    private function details(DndApiClient $api, string $endpoint): array
    {
        return $api->getMany(array_map(
            fn (array $ref) => $endpoint.'/'.$ref['index'],
            $api->getAll($endpoint),
        ));
    }

    // ---------------------------------------------------------------- normal equipment

    private function importEquipment(string $ruleset, array $details, ?callable $progress): int
    {
        // Looked up once up front (slug => id) instead of one query per item.
        $damageTypeIds = DndDamageType::where('ruleset', $ruleset)->pluck('damage_type_id', 'slug');
        $propertyIds = DndWeaponProperty::where('ruleset', $ruleset)->pluck('weapon_property_id', 'slug');
        $images = $this->workingImages($details);

        $imported = 0;
        foreach ($details as $detail) {
            $slugs = array_column($detail['equipment_categories'] ?? [], 'index');
            $category = $this->equipmentCategory($slugs);
            if ($category === null) {
                continue;
            }

            // The item, its numbers and its links are saved together or not at all.
            DB::transaction(function () use ($ruleset, $detail, $slugs, $category, $damageTypeIds, $propertyIds, $images) {
                $item = $this->save($ruleset, $detail, [
                    'item_name' => $this->equipmentName($detail['name'], $category),
                    'kind' => $this->kindOf($category),
                    'category' => $category,
                    // 2024 puts some rules in "notes" ("Two-handed unless mounted").
                    'description' => $this->joinText($this->text($detail, 'desc', 'description'), $this->text($detail, 'notes')),
                    'image_url' => $images[$detail['image'] ?? ''] ?? null,
                    'cost_cp' => $this->copper($detail['cost'] ?? null),
                    'weight' => $detail['weight'] ?? null,
                ]);

                if ($category === ItemCategory::Weapon) {
                    $this->saveWeapon($item, $detail, $slugs, $damageTypeIds, $propertyIds);
                } elseif (isset($detail['armor_class'])) {
                    $this->saveArmor($item, $detail);
                }
            });

            $imported++;
            if ($progress) {
                $progress();
            }
        }

        return $imported;
    }

    private function saveWeapon(DndItem $item, array $detail, array $categorySlugs, Collection $damageTypeIds, Collection $propertyIds): void
    {
        $item->weaponStats()->updateOrCreate([], [
            // Read from the categories, which both rulesets have. 2024 has no weapon_category field.
            'weapon_class' => in_array('martial-weapons', $categorySlugs, true) ? 'martial' : 'simple',
            'range_type' => in_array('ranged-weapons', $categorySlugs, true) ? 'ranged' : 'melee',
            'damage_dice' => $detail['damage']['damage_dice'] ?? null,
            'two_handed_damage_dice' => $detail['two_handed_damage']['damage_dice'] ?? null,
            'damage_type_id' => $damageTypeIds[$detail['damage']['damage_type']['index'] ?? ''] ?? null,
            'range_normal' => $detail['range']['normal'] ?? null,
            'range_long' => $detail['range']['long'] ?? null,
            'throw_range_normal' => $detail['throw_range']['normal'] ?? null,
            'throw_range_long' => $detail['throw_range']['long'] ?? null,
        ]);

        // sync(): exactly these, so a property the API drops also disappears here. Ones we don't
        // import ("Monk") have no id and are left out.
        $slugs = array_column($detail['properties'] ?? [], 'index');
        $slugs[] = $detail['mastery']['index'] ?? '';
        $item->weaponProperties()->sync($propertyIds->only($slugs)->values()->all());
    }

    private function saveArmor(DndItem $item, array $detail): void
    {
        $ac = $detail['armor_class'];

        $item->armorStats()->updateOrCreate([], [
            'base_ac' => $ac['base'],
            // No DEX at all is 0; "all of it" is NULL (the API then has no max_bonus).
            'max_dex_bonus' => ($ac['dex_bonus'] ?? false) ? ($ac['max_bonus'] ?? null) : 0,
            // The API says 0 for "no requirement".
            'strength_required' => ($detail['str_minimum'] ?? 0) ?: null,
            'stealth_disadvantage' => (bool) ($detail['stealth_disadvantage'] ?? false),
        ]);
    }

    private function equipmentCategory(array $slugs): ?ItemCategory
    {
        if (array_intersect($slugs, self::SKIPPED_CATEGORIES)) {
            return null;
        }
        foreach (self::EQUIPMENT_CATEGORIES as $slug => $category) {
            if (in_array($slug, $slugs, true)) {
                return $category;
            }
        }

        return null;
    }

    // "Crossbow, light" -> "Light Crossbow", so a magic one reads "Vicious Light Crossbow".
    private function equipmentName(string $name, ItemCategory $category): string
    {
        return in_array($category, [ItemCategory::Weapon, ItemCategory::Ammunition], true)
            && preg_match('/^(.+), (.+)$/', $name, $parts)
                ? Str::ucfirst($parts[2]).' '.$parts[1]
                : $name;
    }

    // ---------------------------------------------------------------- magic items

    private function importMagicItems(string $ruleset, array $details, ?callable $progress): int
    {
        $bases = DndItem::where('ruleset', $ruleset)->where('is_magical', false)
            ->with('weaponStats.damageType')->get();
        $images = $this->workingImages($details);

        $imported = 0;
        foreach ($details as $detail) {
            // The first line is the item's type ("Weapon (any sword), rare (requires attunement)");
            // the rest is the actual description.
            $lines = $detail['desc'] ?? [];
            $typeLine = (string) array_shift($lines);

            $category = $this->magicCategory($typeLine);
            $isMagicType = in_array($category, [ItemCategory::Weapon, ItemCategory::Armor], true);
            $fits = $isMagicType ? $this->matcher->match($typeLine, $bases) : collect();
            if ($isMagicType && $fits->isEmpty()) {
                // It could never be given to anyone, so say so instead of importing it silently.
                $this->warnings[] = "{$ruleset} {$detail['name']}: no base item found for \"{$typeLine}\".";
            }

            // Fits one sort only: then that's its category (shield, heavy-armor, ammunition...).
            $fitCategories = $fits->map(fn (DndItem $item) => $item->category->value)->unique();
            if ($fitCategories->count() === 1) {
                $category = ItemCategory::from($fitCategories->first());
            }

            DB::transaction(function () use ($ruleset, $detail, $lines, $typeLine, $category, $isMagicType, $fits, $images) {
                $item = $this->save($ruleset, $detail, [
                    'item_name' => $detail['name'],
                    'kind' => $this->kindOf($category, $detail['name']),
                    'category' => $category,
                    'rarity' => $this->rarity($detail['rarity']['name'] ?? ''),
                    'is_magical' => true,
                    'is_magic_type' => $isMagicType,
                    'description' => $this->text(['desc' => $lines], 'desc'),
                    'image_url' => $images[$detail['image'] ?? ''] ?? null,
                    ...$this->attunement($typeLine, $detail),
                ]);
                $item->baseItems()->sync($fits->pluck('item_id')->all());
            });

            $imported++;
            if ($progress) {
                $progress();
            }
        }

        return $imported;
    }

    // From the type line, not equipment_category: 2024 files rods and scrolls under wondrous items.
    private function magicCategory(string $typeLine): ItemCategory
    {
        $line = Str::lower($typeLine);
        foreach ([
            ItemCategory::Weapon, ItemCategory::Armor, ItemCategory::Ring, ItemCategory::Wand, ItemCategory::Staff,
            ItemCategory::Rod, ItemCategory::Potion, ItemCategory::Scroll,
        ] as $category) {
            if (str_starts_with($line, $category->value)) {
                return $category;
            }
        }

        return ItemCategory::WondrousItem;
    }

    // Anything we don't recognise ("Rarity Varies", "Rare (Silver or Brass), ...") is "varies".
    private function rarity(string $name): string
    {
        $rarity = str_replace(' ', '_', Str::lower(trim($name)));

        return in_array($rarity, self::RARITIES, true) ? $rarity : 'varies';
    }

    // 2024 has fields for it. 2014 only writes "(requires attunement by a paladin)" in the type line.
    private function attunement(string $typeLine, array $detail): array
    {
        if (isset($detail['attunement'])) {
            return [
                'requires_attunement' => (bool) $detail['attunement'],
                'attunement_by' => $detail['limited-to'] ?? null,
            ];
        }

        $required = preg_match('/requires attunement(?: by ([^)]+))?/i', $typeLine, $found) === 1;

        return ['requires_attunement' => $required, 'attunement_by' => $found[1] ?? null];
    }

    // ---------------------------------------------------------------- shared

    // `bonuses` and `name_pattern` are not set here: the API doesn't have them, only items.csv.
    private function save(string $ruleset, array $detail, array $values): DndItem
    {
        return DndItem::updateOrCreate(
            ['ruleset' => $ruleset, 'slug' => $detail['index']],
            $values + ['source' => self::SOURCES[$ruleset]],
        );
    }

    private function kindOf(ItemCategory $category, string $name = ''): ItemKind
    {
        return match ($category) {
            ItemCategory::Weapon => ItemKind::Weapon,
            ItemCategory::Armor, ItemCategory::LightArmor, ItemCategory::MediumArmor,
            ItemCategory::HeavyArmor, ItemCategory::Shield => ItemKind::Armor,
            ItemCategory::Ring => ItemKind::Accessory,
            ItemCategory::WondrousItem => array_intersect(explode('-', Str::slug($name)), self::WORN_WORDS)
                ? ItemKind::Accessory
                : ItemKind::Other,
            default => ItemKind::Other,
        };
    }

    // API path => full URL, only for pictures that really load: many the API lists don't exist.
    private function workingImages(array $details): array
    {
        return $this->api->workingUrls(array_values(array_unique(array_filter(array_column($details, 'image')))));
    }

    private function copper(?array $cost): ?int
    {
        return isset($cost['quantity'], self::COPPER_PER_COIN[$cost['unit'] ?? ''])
            ? (int) round($cost['quantity'] * self::COPPER_PER_COIN[$cost['unit']])
            : null;
    }

    private function joinText(?string ...$parts): ?string
    {
        return implode("\n", array_filter($parts)) ?: null;
    }
}
