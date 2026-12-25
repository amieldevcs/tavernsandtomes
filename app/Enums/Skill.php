<?php

declare(strict_types=1);

namespace App\Enums;

// The 18 skills of the 5e rules. Values are the keys stored in characters.skill_proficiencies.
enum Skill: string
{
    case Acrobatics = 'acrobatics';
    case AnimalHandling = 'animal_handling';
    case Arcana = 'arcana';
    case Athletics = 'athletics';
    case Deception = 'deception';
    case History = 'history';
    case Insight = 'insight';
    case Intimidation = 'intimidation';
    case Investigation = 'investigation';
    case Medicine = 'medicine';
    case Nature = 'nature';
    case Perception = 'perception';
    case Performance = 'performance';
    case Persuasion = 'persuasion';
    case Religion = 'religion';
    case SleightOfHand = 'sleight_of_hand';
    case Stealth = 'stealth';
    case Survival = 'survival';

    // Which ability a skill check adds (e.g. Stealth uses DEX). Not needed to store a
    // character, but it lets the API compute skill bonuses later without the web app's help.
    public function ability(): Ability
    {
        return match ($this) {
            self::Athletics => Ability::Strength,
            self::Acrobatics, self::SleightOfHand, self::Stealth => Ability::Dexterity,
            self::Arcana, self::History, self::Investigation, self::Nature, self::Religion => Ability::Intelligence,
            self::AnimalHandling, self::Insight, self::Medicine, self::Perception, self::Survival => Ability::Wisdom,
            self::Deception, self::Intimidation, self::Performance, self::Persuasion => Ability::Charisma,
        };
    }
}
