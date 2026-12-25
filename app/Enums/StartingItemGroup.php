<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Rules\DndItem;

// "Any martial weapon", "a holy symbol": what a player can pick a starting item from.
enum StartingItemGroup: string
{
    case Simple = 'simple';
    case SimpleMelee = 'simple-melee';
    case Martial = 'martial';
    case MartialMelee = 'martial-melee';
    case Instrument = 'instruments';
    case ArtisanOrInstrument = 'artisan-or-instrument';
    case ArcaneFocus = 'arcane-focus';
    case DruidicFocus = 'druidic-focus';
    case HolySymbol = 'holy-symbol';

    public function label(): string
    {
        return match ($this) {
            self::Simple => 'Any simple weapon',
            self::SimpleMelee => 'Any simple melee weapon',
            self::Martial => 'Any martial weapon',
            self::MartialMelee => 'Any martial melee weapon',
            self::Instrument => 'Any musical instrument',
            self::ArtisanOrInstrument => "Any artisan's tools or musical instrument",
            self::ArcaneFocus => 'Any arcane focus',
            self::DruidicFocus => 'Any druidic focus',
            self::HolySymbol => 'Any holy symbol',
        };
    }

    // Weapons are recognised by their stats; the catalog has no groups for the rest, so those
    // are listed by slug.
    public function includes(DndItem $item): bool
    {
        $stats = $item->weaponStats;

        return match ($this) {
            self::Simple => $stats?->weapon_class === 'simple',
            self::SimpleMelee => $stats?->weapon_class === 'simple' && $stats->range_type === 'melee',
            self::Martial => $stats?->weapon_class === 'martial',
            self::MartialMelee => $stats?->weapon_class === 'martial' && $stats->range_type === 'melee',
            self::Instrument => in_array($item->slug, ToolGroup::Instrument->slugs(), true),
            self::ArtisanOrInstrument => in_array($item->slug, [...ToolGroup::Artisan->slugs(), ...ToolGroup::Instrument->slugs()], true),
            self::ArcaneFocus => in_array($item->slug, ['crystal', 'orb', 'rod', 'staff', 'wand'], true),
            self::DruidicFocus => in_array($item->slug, ['sprig-of-mistletoe', 'totem', 'wooden-staff', 'yew-wand'], true),
            self::HolySymbol => in_array($item->slug, ['amulet', 'emblem', 'reliquary'], true),
        };
    }
}
