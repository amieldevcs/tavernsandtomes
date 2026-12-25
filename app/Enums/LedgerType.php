<?php

declare(strict_types=1);

namespace App\Enums;

// Why money changed hands. The sign of the amount says in which direction.
enum LedgerType: string
{
    case Gained = 'gained';
    case Spent = 'spent';
    case Sold = 'sold';
    case Transfer = 'transfer'; // between the party and a character
    case Exchange = 'exchange'; // other coins of the same worth, so the amount is 0

    // For a change without a more precise reason.
    public static function forAmount(int $copper): self
    {
        return $copper < 0 ? self::Spent : self::Gained;
    }
}
