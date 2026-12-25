<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\EquipmentSlot;

// How much a character can carry and wear. The one place that reads config/inventory.php, so
// per-campaign rules set by the DM only need a change here.
class Limits
{
    public static function slot(EquipmentSlot $slot): int
    {
        return config("inventory.slots.{$slot->value}", 1);
    }

    public static function potionPouch(): int
    {
        return config('inventory.potion_pouch');
    }

    public static function attunement(): int
    {
        return config('inventory.attunement');
    }

    /** @return array<string, mixed> for the web app */
    public static function all(): array
    {
        return [
            'potion_pouch' => self::potionPouch(),
            'attunement' => self::attunement(),
            'slots' => collect(EquipmentSlot::cases())->mapWithKeys(fn (EquipmentSlot $s) => [$s->value => self::slot($s)]),
        ];
    }
}
