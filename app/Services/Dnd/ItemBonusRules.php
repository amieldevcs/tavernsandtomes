<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Enums\ItemBonusTarget;
use Illuminate\Validation\Rule;

/**
 * What a list of item bonuses (dnd_items.bonuses) may look like. One place for both ways in: our
 * items.csv and the homebrew form, because the character sheet will calculate with either.
 */
class ItemBonusRules
{
    // add: +value (never above `max`). set: becomes value. at_least: becomes value unless it's
    // already higher ("your Strength is 19, no effect if it's 19 or higher").
    private const TYPES = ['add', 'set', 'at_least'];

    // Every one listed has to be true for the bonus to count.
    private const CONDITIONS = ['no_armor', 'no_shield', 'good_alignment', 'evil_alignment', 'cleric_or_paladin'];

    /** @return array<string, array<int, mixed>> the rules for each bonus in the list; the list itself is up to the caller */
    public static function each(): array
    {
        return [
            'bonuses.*' => ['array:target,type,value,max,when,weapons'],
            'bonuses.*.target' => ['required', Rule::in(ItemBonusTarget::allowed())],
            'bonuses.*.type' => ['required', Rule::in(self::TYPES)],
            // Far beyond anything in the books; it only stops a slip of the keyboard.
            'bonuses.*.value' => ['required', 'integer', 'between:-1000,1000'],
            'bonuses.*.max' => ['sometimes', 'integer'],
            'bonuses.*.when' => ['sometimes', 'list'],
            'bonuses.*.when.*' => [Rule::in(self::CONDITIONS)],
            // Slugs of the weapons it counts for (Bracers of Archery).
            'bonuses.*.weapons' => ['sometimes', 'list'],
            'bonuses.*.weapons.*' => ['alpha_dash'],
        ];
    }
}
