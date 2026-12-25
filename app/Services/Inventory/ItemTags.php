<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\ItemCategory;
use App\Models\Rules\DndItem;

/**
 * The tags of an item. Most follow from what it is, so nobody has to type them; the rest is
 * added by hand, on a campaign's own item or on one owned copy.
 */
class ItemTags
{
    // Suggestions in the app. Any other text is fine too.
    public const SUGGESTED = [
        'consumable', 'unconsumable', 'potion', 'poison', 'food', 'component', 'scroll', 'ammunition',
        'tool', 'gem', 'quest item', 'treasure',
        // These also say where homebrew is worn, see Inventory::slotsFor().
        'helmet', 'amulet', 'cloak', 'robe', 'gloves', 'belt', 'boots', 'ring',
    ];

    // Whole words in the name of ordinary gear, because the catalog files all of it under "gear".
    private const WORDS = [
        'food' => 'rations?|bread|cheese|meat|ale|wine|feast|food|fruit|fish',
        'poison' => 'poison|venom|drow poison',
        'component' => 'component|components|incense|holy symbol|focus',
    ];

    // Gear that is gone after using it.
    private const USED_UP = 'acid|alchemist\'?s fire|antitoxin|candle|torch|oil|holy water|incense|chalk|soap|parchment|paper';

    /**
     * @param  list<string>  $added  by hand on this copy
     * @return list<string>
     */
    public static function for(DndItem $item, array $added = []): array
    {
        $tags = array_unique([...self::automatic($item), ...($item->tags ?? []), ...$added]);

        // "unconsumable" is there to overrule us: an endless alchemy jug, a potion that refills.
        if (in_array('unconsumable', $tags, true)) {
            $tags = array_diff($tags, ['consumable']);
        }

        return array_values($tags);
    }

    // "Quest Item " and "quest item" are one tag. Null when nothing is left, like the column.
    /** @return list<string>|null */
    public static function clean(?array $tags): ?array
    {
        $clean = array_unique(array_filter(array_map(fn ($tag) => mb_strtolower(trim((string) $tag)), $tags ?? [])));
        sort($clean); // so the same tags in another order still stack

        return $clean ?: null;
    }

    /** @return list<string> */
    private static function automatic(DndItem $item): array
    {
        $tags = match ($item->category) {
            ItemCategory::Potion => ['potion', 'consumable'],
            ItemCategory::Scroll => ['scroll', 'consumable'],
            ItemCategory::Ammunition => ['ammunition'],
            ItemCategory::Tool => ['tool'],
            default => [],
        };

        if ($item->category === ItemCategory::Gear) {
            foreach (self::WORDS as $tag => $words) {
                if (preg_match("/\b({$words})\b/i", $item->item_name)) {
                    $tags[] = $tag;
                }
            }
            if (array_intersect($tags, ['food', 'poison']) || preg_match('/\b('.self::USED_UP.')\b/i', $item->item_name)) {
                $tags[] = 'consumable';
            }
        }

        return $tags;
    }
}
