<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Rules\DndItem;

// The weapon groups a class can be trained with, instead of naming every weapon.
enum WeaponGroup: string
{
    case Simple = 'simple';
    case Martial = 'martial';
    // 2024 only: the Monk and the Rogue get part of the martial weapons.
    case MartialLight = 'martial-light';
    case MartialFinesseLight = 'martial-finesse-light';

    public function label(): string
    {
        return match ($this) {
            self::Simple => 'Simple weapons',
            self::Martial => 'Martial weapons',
            self::MartialLight => 'Martial weapons with the Light property',
            self::MartialFinesseLight => 'Martial weapons with the Finesse or Light property',
        };
    }

    public function includes(DndItem $weapon): bool
    {
        $class = $weapon->weaponStats?->weapon_class;
        // A closure, so the properties are only looked up for the groups that need them.
        $hasOneOf = fn (string ...$slugs) => $weapon->weaponProperties->whereIn('slug', $slugs)->isNotEmpty();

        return match ($this) {
            self::Simple => $class === 'simple',
            self::Martial => $class === 'martial',
            self::MartialLight => $class === 'martial' && $hasOneOf('light'),
            self::MartialFinesseLight => $class === 'martial' && $hasOneOf('finesse', 'light'),
        };
    }
}
