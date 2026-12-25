<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The groups a rule can let a player choose a tool from ("one type of artisan's tools").
 *
 * Listed here by item slug because the catalog can't tell them apart: every tool has the same
 * category there, and the 2014 kits (Herbalism Kit...) are filed under gear. Both rulesets are in
 * one list, so a slug that only one of them has is simply not found in the other.
 */
enum ToolGroup: string
{
    case Artisan = 'artisan-tools';
    case Instrument = 'instruments';
    case Any = 'any-tool';

    /** @return list<string> */
    public function slugs(): array
    {
        $artisan = [
            'alchemists-supplies', 'brewers-supplies', 'calligraphers-supplies', 'carpenters-tools',
            'cartographers-tools', 'cartographer-tools', 'cobblers-tools', 'cooks-utensils', 'glassblowers-tools',
            'jewelers-tools', 'leatherworkers-tools', 'masons-tools', 'painters-supplies', 'potters-tools',
            'smiths-tools', 'tinkers-tools', 'weavers-tools', 'woodcarvers-tools',
        ];
        $instruments = ['bagpipes', 'drum', 'dulcimer', 'flute', 'horn', 'lute', 'lyre', 'pan-flute', 'shawm', 'viol'];

        return match ($this) {
            self::Artisan => $artisan,
            self::Instrument => $instruments,
            self::Any => [
                ...$artisan, ...$instruments,
                'disguise-kit', 'forgery-kit', 'herbalism-kit', 'poisoners-kit', 'navigators-tools', 'thieves-tools',
                // Gaming sets
                'dice-set', 'dice', 'playing-card-set', 'playing-cards', 'dragonchess', 'three-dragon-ante',
            ],
        };
    }
}
