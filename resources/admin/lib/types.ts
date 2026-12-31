// What the admin controllers send. Keep in step with app/Http/Controllers/Admin.

export interface Ref<Id = number> {
    id: Id;
    name: string | null;
}

// A page of Laravel's paginate().
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
}

export interface Filters {
    search: string;
    sort: string;
    direction: string;
    [key: string]: string;
}

export interface Column {
    key: string;
    label: string;
    // The column to sort on. Left out: can't be sorted.
    sort?: string;
    numeric?: boolean;
}

export interface UserSummary {
    id: number;
    name: string;
    email: string;
    verified: boolean;
    is_dev_user: boolean;
    created_at: string;
}

export type CampaignStatus = 'not_started' | 'running' | 'ended' | 'deleted';

export interface CampaignSummary {
    id: string;
    name: string;
    guild: string | null;
    ruleset: string;
    status: CampaignStatus;
    creator: Ref | null;
    dungeon_master: Ref | null;
    created_at: string;
}

export interface Membership {
    role: string;
    is_admin: boolean;
    is_story_writer: boolean;
    joined_at: string | null;
}

export interface CharacterRow {
    id: number;
    name: string;
    picture_url: string | null;
    level: number;
    race: string | null;
    classes: { name: string | null; subclass: string | null; level: number }[];
    alignment: string;
    abilities: Record<string, number>;
    hit_points: { current: number | null; max: number | null };
    items: number;
    spells: number;
    notes: number;
    player: Ref;
    campaign: Ref<string>;
    created_at: string;
}

export interface SessionRow {
    id: string;
    number: number;
    title: string | null;
    date: string | null;
    status: 'in_progress' | 'done';
    location: string | null;
    summary: string | null;
    events: number;
    participants: number;
    npcs: number;
    locations: number;
    campaign: Ref<string>;
}

export interface HomebrewRow {
    id: number;
    name: string;
    original: string | null;
    kind: string;
    category: string;
    rarity: string | null;
    is_magical: boolean;
    requires_attunement: boolean;
    attunement_by: string | null;
    description: string | null;
    picture_url: string | null;
    cost_cp: number | null;
    weight: string | null;
    ruleset: string;
    weapon: { damage: string; properties: string[] } | null;
    armor_class: number | null;
    owned: number;
    campaign: Ref<string>;
    created_at: string;
}

export type CompendiumType = 'items' | 'spells' | 'conditions';
export type FieldValue = string | number | boolean | null;

export interface CompendiumRow {
    id: number;
    name: string;
    ruleset: string;
    group: string | null;
    source: string | null;
    values: Record<string, FieldValue>;
    // What the rules say, only for the fields that were changed.
    original: Record<string, FieldValue>;
    is_edited: boolean;
    edited_by: string | null;
}
