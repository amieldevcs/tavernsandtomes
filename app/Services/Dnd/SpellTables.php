<?php

declare(strict_types=1);

namespace App\Services\Dnd;

/**
 * The spellcasting tables of the rulebooks. Lists are per class level, index 0 = level 1.
 *
 * The web app has the same "how many spells" numbers in src/lib/spellcasting.ts, where the class
 * form uses them to preview a level before it's saved. Change both.
 */
class SpellTables
{
    // Spell slots per caster level: the first number is 1st-level slots, the next 2nd-level...
    private const SLOTS = [
        [2], [3], [4, 2], [4, 3], [4, 3, 2], [4, 3, 3], [4, 3, 3, 1], [4, 3, 3, 2], [4, 3, 3, 3, 1], [4, 3, 3, 3, 2],
        [4, 3, 3, 3, 2, 1], [4, 3, 3, 3, 2, 1], [4, 3, 3, 3, 2, 1, 1], [4, 3, 3, 3, 2, 1, 1], [4, 3, 3, 3, 2, 1, 1, 1],
        [4, 3, 3, 3, 2, 1, 1, 1], [4, 3, 3, 3, 2, 1, 1, 1, 1], [4, 3, 3, 3, 3, 1, 1, 1, 1], [4, 3, 3, 3, 3, 2, 1, 1, 1],
        [4, 3, 3, 3, 3, 2, 2, 1, 1],
    ];

    private const BARD_2024 = [4, 5, 6, 7, 9, 10, 11, 12, 14, 15, 16, 16, 17, 17, 18, 18, 19, 20, 21, 22];

    private const HALF_2024 = [2, 3, 4, 5, 6, 6, 7, 7, 9, 9, 10, 10, 11, 11, 12, 12, 14, 14, 15, 15];

    private const WARLOCK = [2, 3, 4, 5, 6, 7, 8, 9, 10, 10, 11, 11, 12, 12, 13, 13, 14, 14, 15, 15];

    // Eldritch Knight and Arcane Trickster.
    private const THIRD = [0, 0, 3, 4, 4, 4, 5, 6, 6, 7, 8, 8, 9, 10, 10, 11, 11, 11, 12, 13];

    // Spells known, or prepared where the book has a fixed number. Cantrips aren't included.
    private const SPELLS = [
        '2014' => [
            'bard' => [4, 5, 6, 7, 8, 9, 10, 11, 12, 14, 15, 15, 16, 18, 19, 19, 20, 22, 22, 22],
            'ranger' => [0, 2, 3, 3, 4, 4, 5, 5, 6, 6, 7, 7, 8, 8, 9, 9, 10, 10, 11, 11],
            'sorcerer' => [2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 12, 13, 13, 14, 14, 15, 15, 15, 15],
            'warlock' => self::WARLOCK,
        ],
        '2024' => [
            'bard' => self::BARD_2024,
            'cleric' => self::BARD_2024,
            'druid' => self::BARD_2024,
            'paladin' => self::HALF_2024,
            'ranger' => self::HALF_2024,
            'sorcerer' => [2, 4, 6, 7, 9, 10, 11, 12, 14, 15, 16, 16, 17, 17, 18, 18, 19, 20, 21, 22],
            'warlock' => self::WARLOCK,
            'wizard' => [4, 5, 6, 7, 9, 10, 11, 12, 14, 15, 16, 16, 17, 18, 19, 21, 22, 23, 24, 25],
        ],
    ];

    // Cantrips: at the start, and the levels that bring one more.
    private const CANTRIPS = [
        'artificer' => [2, 10, 14], 'bard' => [2, 4, 10], 'cleric' => [3, 4, 10], 'druid' => [2, 4, 10],
        'sorcerer' => [4, 4, 10], 'warlock' => [2, 4, 10], 'wizard' => [3, 4, 10],
    ];

    /** @return array<int, int> slot level => number of slots */
    public static function slots(int $casterLevel): array
    {
        $row = self::SLOTS[min($casterLevel, 20) - 1] ?? [];

        return $row ? array_combine(range(1, count($row)), $row) : [];
    }

    // Pact Magic: few slots, all of the same level.
    /** @return array{level: int, total: int} */
    public static function pact(int $level): array
    {
        return [
            'level' => min(5, intdiv($level + 1, 2)),
            'total' => match (true) {
                $level >= 17 => 4, $level >= 11 => 3, $level >= 2 => 2, default => 1
            },
        ];
    }

    // null = not a class from the books (homebrew), so there is no number to hold it to.
    public static function spells(string $ruleset, string $class, string $casterType, int $level): ?int
    {
        $table = $casterType === 'third' ? self::THIRD : self::SPELLS[$ruleset][$class] ?? null;

        return $table[min($level, 20) - 1] ?? null;
    }

    public static function cantrips(string $class, string $casterType, int $level): int
    {
        // Mage Hand of the Arcane Trickster isn't in here: it's a spell the subclass gives.
        if ($casterType === 'third') {
            return $level >= 10 ? 3 : 2;
        }
        if (! isset(self::CANTRIPS[$class])) {
            return 0; // Paladin and Ranger have none
        }
        [$start, $second, $third] = self::CANTRIPS[$class];

        return $start + (int) ($level >= $second) + (int) ($level >= $third);
    }
}
