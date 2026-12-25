<?php

declare(strict_types=1);

namespace App\Enums;

// The coins of the Player's Handbook, most valuable first. The astral diamond isn't in 5e; our
// table uses its old value of 10,000 gp.
enum Coin: string
{
    case Astral = 'ad';
    case Platinum = 'pp';
    case Gold = 'gp';
    case Electrum = 'ep';
    case Silver = 'sp';
    case Copper = 'cp';

    // What one is worth in copper pieces.
    public function copper(): int
    {
        return match ($this) {
            self::Astral => 1_000_000,
            self::Platinum => 1_000,
            self::Gold => 100,
            self::Electrum => 50,
            self::Silver => 10,
            self::Copper => 1,
        };
    }
}
