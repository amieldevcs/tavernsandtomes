<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import IconSessions from '~icons/material-symbols/auto-stories-rounded';
import IconHomebrew from '~icons/material-symbols/construction-rounded';
import IconUsers from '~icons/material-symbols/group-rounded';
import IconCampaigns from '~icons/material-symbols/map-rounded';
import IconCharacters from '~icons/material-symbols/shield-person-rounded';
import Badge from '@/components/Badge.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatTile from '@/components/StatTile.vue';
import WeekChart from '@/components/WeekChart.vue';
import { formatDate, plural } from '@/lib/format';
import { routes } from '@/lib/routes';

type Total = { total: number; week: number };
type Week = { week: string; count: number };

defineProps<{
    totals: Record<'users' | 'campaigns' | 'characters' | 'sessions' | 'homebrew', Total>;
    signups: Week[];
    sessions: Week[];
    recentCampaigns: { id: string; name: string; creator: string | null; members: number; created_at: string }[];
    recentUsers: { id: number; name: string; verified: boolean; created_at: string }[];
    rules: { ruleset: string; races: number; classes: number; spells: number; items: number }[];
}>();

const tiles = [
    { key: 'users', label: 'Users', href: routes.users, icon: IconUsers },
    { key: 'campaigns', label: 'Campaigns', href: routes.campaigns, icon: IconCampaigns },
    { key: 'characters', label: 'Characters', href: routes.characters, icon: IconCharacters },
    { key: 'sessions', label: 'Game sessions', href: routes.sessions, icon: IconSessions },
    { key: 'homebrew', label: 'Homebrew items', href: routes.homebrew, icon: IconHomebrew },
] as const;
</script>

<template>
    <PageHeader title="Dashboard" />

    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
        <StatTile v-for="(t, i) in tiles" :key="t.key" :label="t.label" :href="t.href" :icon="t.icon" :order="i" v-bind="totals[t.key]" />
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <Panel :order="3"><WeekChart title="New users per week" unit="New users" :weeks="signups" /></Panel>
        <Panel :order="4"><WeekChart title="Sessions played per week" unit="Sessions" :weeks="sessions" /></Panel>

        <Panel title="Newest campaigns" :order="5">
            <p v-if="!recentCampaigns.length" class="text-sm text-stone">No campaigns yet.</p>
            <ul class="divide-y divide-leather">
                <li v-for="c in recentCampaigns" :key="c.id" class="flex items-center justify-between gap-3 py-2.5 text-sm">
                    <span class="min-w-0">
                        <Link :href="routes.campaign(c.id)" prefetch class="link block truncate font-semibold">{{ c.name }}</Link>
                        <span class="text-xs text-stone">by {{ c.creator ?? 'a deleted user' }} · {{ plural(c.members, 'member') }}</span>
                    </span>
                    <span class="text-xs whitespace-nowrap text-stone">{{ formatDate(c.created_at) }}</span>
                </li>
            </ul>
        </Panel>

        <Panel title="Newest users" :order="6">
            <ul class="divide-y divide-leather">
                <li v-for="u in recentUsers" :key="u.id" class="flex items-center justify-between gap-3 py-2.5 text-sm">
                    <span class="flex min-w-0 items-center gap-2">
                        <Link :href="routes.user(u.id)" prefetch class="link truncate font-semibold">{{ u.name }}</Link>
                        <Badge v-if="!u.verified" tone="orange">Not verified</Badge>
                    </span>
                    <span class="text-xs whitespace-nowrap text-stone">{{ formatDate(u.created_at) }}</span>
                </li>
            </ul>
        </Panel>

        <Panel title="Rules data" :order="7" class="lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-xs text-stone">
                        <tr>
                            <th scope="col" class="py-1 text-left">Edition</th>
                            <th v-for="h in ['Races', 'Classes', 'Spells', 'Items']" :key="h" scope="col" class="py-1 pl-4 text-right">{{ h }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rules" :key="r.ruleset" class="border-t border-leather">
                            <th scope="row" class="py-2 text-left font-semibold text-cream">{{ r.ruleset }}</th>
                            <td v-for="n in [r.races, r.classes, r.spells, r.items]" class="py-2 pl-4 text-right tabular-nums">{{ n.toLocaleString('en') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Panel>
    </div>
</template>
