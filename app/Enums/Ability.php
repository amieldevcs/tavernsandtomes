<?php

declare(strict_types=1);

namespace App\Enums;

// The six D&D ability scores. The value is the short key the API and web app use
// (in saving_throw_proficiencies, and in Skill::ability()).
enum Ability: string
{
    case Strength = 'str';
    case Dexterity = 'dex';
    case Constitution = 'con';
    case Intelligence = 'int';
    case Wisdom = 'wis';
    case Charisma = 'cha';

    // The characters table column that holds this score.
    public function column(): string
    {
        return strtolower($this->name);
    }
}
