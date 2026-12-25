<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Models\Rules\DndItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Works out which base items a magic weapon or armor can be. The API only says so in the first
 * line of the description, worded differently per ruleset:
 *
 *   2014: "Weapon (any sword), rare"         2024: "Weapon (Glaive, Greatsword, or Longsword)"
 *   2014: "Armor (light, medium, or heavy)"  2024: "Armor (Any Medium or Heavy, Except Hide Armor)"
 */
class BaseItemMatcher
{
    // 2014 says "any sword" / "any axe" without listing them, and no field marks a weapon as one.
    private const GROUPS = [
        'sword' => ['greatsword', 'longsword', 'rapier', 'scimitar', 'shortsword'],
        'axe' => ['battleaxe', 'greataxe', 'handaxe'],
    ];

    private const ARMOR_WORDS = [
        'light' => ItemCategory::LightArmor,
        'medium' => ItemCategory::MediumArmor,
        'heavy' => ItemCategory::HeavyArmor,
    ];

    /**
     * @param  string  $typeLine  first line of the item's description
     * @param  Collection<int, DndItem>  $bases  the ruleset's normal items, weaponStats.damageType loaded
     * @return Collection<int, DndItem>
     */
    public function match(string $typeLine, Collection $bases): Collection
    {
        // Only the part between the brackets says what it can be.
        if (! preg_match('/\(([^)]+)\)/', $typeLine, $found)) {
            return collect();
        }
        $text = Str::lower($found[1]);

        if (str_contains($text, 'any ammunition')) {
            return $bases->filter(fn (DndItem $item) => $item->category === ItemCategory::Ammunition)->values();
        }

        return str_starts_with(Str::lower($typeLine), 'armor')
            ? $this->armor($text, $bases)
            : $this->weapons($text, $bases);
    }

    private function armor(string $text, Collection $bases): Collection
    {
        // "light", "medium", "heavy" as whole words mean a group. Otherwise it's a list of names.
        $categories = collect(self::ARMOR_WORDS)
            ->filter(fn (ItemCategory $category, string $word) => preg_match("/\b{$word}\b/", $text) === 1);
        if ($categories->isEmpty()) {
            return $this->byName($text, $bases);
        }

        // "but not hide" (2014) / "except hide armor" (2024).
        $noHide = preg_match('/\b(not|except) hide\b/', $text) === 1;

        return $bases
            ->filter(fn (DndItem $item) => in_array($item->category, $categories->all(), true)
                && ! ($noHide && $item->slug === 'hide-armor'))
            ->values();
    }

    private function weapons(string $text, Collection $bases): Collection
    {
        // Named weapons. Looked up among all items, because "arrow" is ammunition, not a weapon.
        if (! str_starts_with($text, 'any')) {
            return $this->byName($text, $bases);
        }

        $weapons = $bases->filter(fn (DndItem $item) => $item->kind === ItemKind::Weapon);

        // "any sword", "any axe or sword".
        $slugs = collect(self::GROUPS)
            ->filter(fn (array $slugs, string $word) => preg_match("/\b{$word}\b/", $text) === 1)
            ->flatten();
        if ($slugs->isNotEmpty()) {
            $weapons = $weapons->whereIn('slug', $slugs);
        } elseif (str_contains($text, 'melee')) {
            $weapons = $weapons->filter(fn (DndItem $item) => $item->weaponStats?->range_type === 'melee');
        }

        // "any sword that deals slashing damage".
        if (str_contains($text, 'slashing')) {
            $weapons = $weapons->filter(fn (DndItem $item) => $item->weaponStats?->damageType?->slug === 'slashing');
        }

        return $weapons->values();
    }

    // "chain mail or chain shirt" -> those two. The whole slug must match, so "plate" finds Plate
    // Armor and not Half Plate Armor. 2014 leaves out the word "armor"; ammunition may be plural.
    private function byName(string $text, Collection $bases): Collection
    {
        $slugs = collect(preg_split('/,\s*(?:or\s+)?|\s+or\s+/', $text))
            ->map(fn (string $name) => Str::slug($name))
            ->filter()
            ->flatMap(fn (string $slug) => [$slug, $slug.'-armor', $slug.'s']);

        return $bases->whereIn('slug', $slugs)->values();
    }
}
