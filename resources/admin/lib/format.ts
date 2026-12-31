import type { Membership } from '@/lib/types';

const day = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
const shortDay = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short' });

// "2026-12-30" alone would be read as midnight UTC, which is the day before in some time zones.
const parse = (value: string) => new Date(/^\d{4}-\d\d-\d\d$/.test(value) ? `${value}T00:00:00` : value.replace(' ', 'T'));

export const formatDate = (value: string | null) => (value ? day.format(parse(value)) : '–');
export const formatShortDate = (value: string) => shortDay.format(parse(value));

// very_rare, heavy-armor -> Very rare, Heavy armor
export function label(value: string | null): string {
    if (!value) return '–';
    const text = value.replace(/[_-]/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
}

// "1 item", "2 items"
export const plural = (count: number, word: string) => `${count.toLocaleString('en')} ${word}${count === 1 ? '' : 's'}`;

// 1250 -> "12 gp 5 sp". The same coins as the web app: no platinum or electrum.
export function formatCost(copper: number | null): string {
    if (copper === null) return '–';
    const parts = [
        [Math.floor(copper / 100), 'gp'],
        [Math.floor((copper % 100) / 10), 'sp'],
        [copper % 10, 'cp'],
    ].filter(([count]) => count);
    return parts.map(([count, coin]) => `${count!.toLocaleString('en')} ${coin}`).join(' ') || '0 gp';
}

const roles: Record<string, string> = { dm: 'Dungeon Master', co_dm: 'Co-DM', player: 'Player' };

export function roleNames(member: Membership): string[] {
    return [
        roles[member.role] ?? label(member.role),
        ...(member.is_admin ? ['Admin'] : []),
        ...(member.is_story_writer ? ['Story writer'] : []),
    ];
}
