<?php

declare(strict_types=1);

namespace App\Enums;

// The four groups the app treats differently: each has its own fields and card.
enum ItemKind: string
{
    case Weapon = 'weapon';
    case Armor = 'armor';
    case Accessory = 'accessory'; // worn: rings, cloaks, boots...
    case Other = 'other';
}
