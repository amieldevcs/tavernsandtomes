<?php

declare(strict_types=1);

namespace App\Enums;

// Where a character can wear or hold something. How many of each: config/inventory.php.
enum EquipmentSlot: string
{
    case Head = 'head';
    case Amulet = 'amulet';
    case Cloak = 'cloak';
    case Armor = 'armor';
    case Hands = 'hands'; // gloves, gauntlets, bracers
    case Belt = 'belt';
    case Boots = 'boots';
    case Ring = 'ring';
    case RightHand = 'right_hand';
    case LeftHand = 'left_hand';
    case Utility = 'utility'; // an extra dagger, a torch, a wand
    case Potion = 'potion';   // on the belt

    /** @return list<self> the slots for clothes and jewellery, which a homebrew item can be made for */
    public static function worn(): array
    {
        return [self::Head, self::Amulet, self::Cloak, self::Armor, self::Hands, self::Belt, self::Boots];
    }

    public function label(): string
    {
        return match ($this) {
            self::RightHand => 'right hand',
            self::LeftHand => 'left hand',
            self::Potion => 'belt potion',
            default => $this->value,
        };
    }
}
