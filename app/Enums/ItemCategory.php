<?php

declare(strict_types=1);

namespace App\Enums;

// Our own short category list. The API has 30+ overlapping ones, named differently per ruleset
// ("ring" / "rings"), so the importer maps them onto these.
enum ItemCategory: string
{
    case Weapon = 'weapon';
    case LightArmor = 'light-armor';
    case MediumArmor = 'medium-armor';
    case HeavyArmor = 'heavy-armor';
    case Shield = 'shield';
    // Only for magic types that fit several sorts of armor (Mithral Armor).
    case Armor = 'armor';
    case Ring = 'ring';
    case WondrousItem = 'wondrous-item';
    case Wand = 'wand';
    case Staff = 'staff';
    case Rod = 'rod';
    case Potion = 'potion';
    case Scroll = 'scroll';
    case Ammunition = 'ammunition';
    case Tool = 'tool';
    case Gear = 'gear';
}
