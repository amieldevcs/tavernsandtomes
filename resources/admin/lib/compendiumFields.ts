import { label } from '@/lib/format';
import type { CompendiumType } from '@/lib/types';

// The form of each sort of row. What is allowed in a field is checked by Laravel: GlobalCompendium::rules().
export interface Field {
    key: string;
    label: string;
    input: 'text' | 'long' | 'number' | 'check' | 'select';
    options?: { value: string; label: string }[];
    // The empty choice of a dropdown. Left out: something must be chosen.
    empty?: string;
    hint?: string;
    half?: boolean; // two next to each other
}

const options = (values: string[]) => values.map((value) => ({ value, label: label(value) }));

const abilities = [
    { value: 'str', label: 'Strength' }, { value: 'dex', label: 'Dexterity' }, { value: 'con', label: 'Constitution' },
    { value: 'int', label: 'Intelligence' }, { value: 'wis', label: 'Wisdom' }, { value: 'cha', label: 'Charisma' },
];
const schools = ['Abjuration', 'Conjuration', 'Divination', 'Enchantment', 'Evocation', 'Illusion', 'Necromancy', 'Transmutation'];

export const compendiumFields: Record<CompendiumType, Field[]> = {
    items: [
        { key: 'item_name', label: 'Name', input: 'text' },
        { key: 'rarity', label: 'Rarity', input: 'select', empty: 'None', options: options(['common', 'uncommon', 'rare', 'very_rare', 'legendary', 'artifact', 'varies', 'unique']) },
        { key: 'cost_cp', label: 'Cost in copper', input: 'number', hint: '1 gp = 100', half: true },
        { key: 'weight', label: 'Weight in pounds', input: 'number', half: true },
        { key: 'weapon_damage_dice', label: 'Damage', input: 'text', hint: 'Like 1d8', half: true },
        { key: 'weapon_two_handed_damage_dice', label: 'Damage with two hands', input: 'text', half: true },
        { key: 'weapon_range_normal', label: 'Range in feet', input: 'number', half: true },
        { key: 'weapon_range_long', label: 'Long range in feet', input: 'number', half: true },
        { key: 'armor_base_ac', label: 'Armor Class', input: 'number', half: true },
        { key: 'armor_max_dex_bonus', label: 'Highest Dexterity bonus', input: 'number', hint: 'Empty = no limit', half: true },
        { key: 'armor_strength_required', label: 'Strength needed', input: 'number', half: true },
        { key: 'armor_stealth_disadvantage', label: 'Disadvantage on Stealth', input: 'check' },
        { key: 'is_magical', label: 'Magical', input: 'check' },
        { key: 'requires_attunement', label: 'Requires attunement', input: 'check' },
        { key: 'attunement_by', label: 'Attunement only by', input: 'text', hint: 'Like: a paladin' },
        { key: 'description', label: 'Description', input: 'long' },
    ],
    spells: [
        { key: 'spell_name', label: 'Name', input: 'text' },
        { key: 'level', label: 'Level', input: 'number', hint: '0 = cantrip', half: true },
        { key: 'school', label: 'School', input: 'select', options: options(schools), half: true },
        { key: 'casting_time', label: 'Casting time', input: 'text', half: true },
        { key: 'range', label: 'Range', input: 'text', half: true },
        { key: 'duration', label: 'Duration', input: 'text', half: true },
        { key: 'components', label: 'Components', input: 'text', hint: 'Like V, S, M', half: true },
        { key: 'material', label: 'Material', input: 'text' },
        { key: 'concentration', label: 'Concentration', input: 'check' },
        { key: 'ritual', label: 'Ritual', input: 'check' },
        { key: 'attack_type', label: 'Attack roll', input: 'select', empty: 'None', options: options(['melee', 'ranged']) },
        { key: 'save_ability', label: 'Saving throw', input: 'select', empty: 'None', options: abilities, half: true },
        { key: 'save_success', label: 'When saved', input: 'select', empty: 'No effect', options: [{ value: 'half', label: 'Half damage' }], half: true },
        { key: 'description', label: 'Description', input: 'long' },
        { key: 'higher_level', label: 'At higher levels', input: 'long' },
    ],
    conditions: [
        { key: 'condition_name', label: 'Name', input: 'text' },
        { key: 'description', label: 'Description', input: 'long' },
    ],
};
