<?php

declare(strict_types=1);

namespace App\Enums;

// What an item's bonus changes (dnd_items.bonuses). One ability score or one skill can be a
// target too, under its own name: see Ability ("str") and Skill ("sleight_of_hand").
enum ItemBonusTarget: string
{
    case Ac = 'ac';
    // The armor part of the AC, before DEX: Robe of the Archmagi makes it 15.
    case BaseAc = 'base_ac';
    case SavingThrows = 'saving_throws'; // all six
    case AbilityChecks = 'ability_checks'; // all of them, skills included
    case ProficiencyBonus = 'proficiency_bonus';
    case MaxHpPerLevel = 'max_hp_per_level';
    case Speed = 'speed';
    case SpellAttack = 'spell_attack';
    // Only for the weapon that has the bonus, unless the bonus names its `weapons`.
    case Attack = 'attack';
    case Damage = 'damage';
    // An armor's drawbacks, which Mithral takes away.
    case StrengthRequired = 'strength_required';
    case StealthDisadvantage = 'stealth_disadvantage';

    /** @return list<string> Everything a bonus may name as its target. */
    public static function allowed(): array
    {
        return [
            ...array_column(self::cases(), 'value'),
            ...array_column(Ability::cases(), 'value'),
            ...array_column(Skill::cases(), 'value'),
        ];
    }
}
