<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Badge from '@/components/Badge.vue';
import Facts from '@/components/Facts.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, label, plural, roleNames } from '@/lib/format';
import { routes } from '@/lib/routes';
import type { CampaignSummary, Membership, Ref } from '@/lib/types';

const props = defineProps<{
    campaign: CampaignSummary & {
        description: string | null; emblem_url: string | null; started_at: string | null; ended_at: string | null;
        // An empty PHP array arrives as [], a filled one as { gp: 12 }.
        coins: Record<string, number> | [];
    };
    members: (Membership & { id: number; name: string })[];
    characters: { id: number; name: string; level: number; race: string | null; class: string | null; player: Ref }[];
    sessions: { id: string; number: number; title: string | null; date: string | null; status: string; events: number; participants: number }[];
    homebrew: { id: number; name: string; category: string; rarity: string | null; is_edit: boolean }[];
    invitations: { id: string; email: string; status: string; created_at: string }[];
    npcs: string[];
    locations: string[];
}>();

const coins = Object.entries(props.campaign.coins).map(([coin, count]) => `${count.toLocaleString('en')} ${coin}`).join(' ') || '0 gp';
</script>

<template>
    <PageHeader :title="campaign.name" :back="{ href: routes.campaigns, label: 'Campaigns' }">
        <StatusBadge :status="campaign.status" />
    </PageHeader>

    <!-- Two columns that fill up on their own, so a long list doesn't leave a gap next to it. -->
    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="grid gap-6 lg:col-span-2">
            <Panel title="About">
                <div class="flex gap-5">
                    <img v-if="campaign.emblem_url" :src="campaign.emblem_url" alt="" class="size-20 rounded-lg object-cover" />
                    <Facts :facts="{
                        Guild: campaign.guild, Rules: campaign.ruleset, 'Made by': campaign.creator?.name, 'Dungeon Master': campaign.dungeon_master?.name,
                        Created: formatDate(campaign.created_at), Started: campaign.started_at && formatDate(campaign.started_at),
                        Ended: campaign.ended_at && formatDate(campaign.ended_at), 'Party gold': coins,
                    }" />
                </div>
                <p v-if="campaign.description" class="mt-4 text-sm leading-relaxed whitespace-pre-line">{{ campaign.description }}</p>
            </Panel>

            <Panel title="Game sessions" :order="1" :count="sessions.length">
                <p v-if="!sessions.length" class="text-sm text-stone">No sessions yet.</p>
                <ul class="max-h-96 divide-y divide-leather overflow-y-auto">
                    <li v-for="s in sessions" :key="s.id" class="flex items-center justify-between gap-3 py-2.5 text-sm">
                        <span>
                            <span class="font-semibold text-cream">{{ s.number }}. {{ s.title ?? 'No title' }}</span>
                            <span class="block text-xs text-stone">{{ formatDate(s.date) }} · {{ plural(s.events, 'log line') }} · {{ plural(s.participants, 'character') }} present</span>
                        </span>
                        <StatusBadge :status="s.status" />
                    </li>
                </ul>
            </Panel>

            <Panel title="Homebrew" :order="2" :count="homebrew.length">
                <p v-if="!homebrew.length" class="text-sm text-stone">Nothing made yet.</p>
                <ul class="max-h-96 divide-y divide-leather overflow-y-auto">
                    <li v-for="i in homebrew" :key="i.id" class="flex items-center justify-between gap-3 py-2 text-sm">
                        <span><span class="font-semibold text-cream">{{ i.name }}</span><span class="block text-xs text-stone">{{ label(i.category) }}{{ i.rarity ? ` · ${label(i.rarity)}` : '' }}</span></span>
                        <Badge :tone="i.is_edit ? 'blue' : 'gold'">{{ i.is_edit ? 'Edited' : 'New' }}</Badge>
                    </li>
                </ul>
            </Panel>

            <Panel title="World" :order="3">
                <h3 class="mb-2 text-xs font-semibold text-stone">NPCs ({{ npcs.length }})</h3>
                <p class="mb-4 text-sm">{{ npcs.join(', ') || 'None yet' }}</p>
                <h3 class="mb-2 text-xs font-semibold text-stone">Locations ({{ locations.length }})</h3>
                <p class="text-sm">{{ locations.join(', ') || 'None yet' }}</p>
            </Panel>
        </div>

        <div class="grid gap-6">
            <Panel title="Members" :order="1" :count="members.length">
                <ul class="divide-y divide-leather">
                    <li v-for="m in members" :key="m.id" class="py-2 text-sm">
                        <Link :href="routes.user(m.id)" prefetch class="link font-semibold">{{ m.name }}</Link>
                        <span class="mt-1 flex flex-wrap gap-1.5"><Badge v-for="role in roleNames(m)" :key="role">{{ role }}</Badge></span>
                    </li>
                </ul>
            </Panel>

            <Panel title="Characters" :order="2" :count="characters.length">
                <p v-if="!characters.length" class="text-sm text-stone">No characters yet.</p>
                <ul class="divide-y divide-leather">
                    <li v-for="c in characters" :key="c.id" class="py-2 text-sm">
                        <span class="font-semibold text-cream">{{ c.name }}</span>
                        <span class="block text-xs text-stone">Level {{ c.level }} {{ c.race }} {{ c.class }}, played by {{ c.player.name }}</span>
                    </li>
                </ul>
            </Panel>

            <Panel title="Invitations" :order="3" :count="invitations.length">
                <p v-if="!invitations.length" class="text-sm text-stone">Nobody was invited.</p>
                <ul class="max-h-96 divide-y divide-leather overflow-y-auto">
                    <li v-for="i in invitations" :key="i.id" class="flex items-center justify-between gap-3 py-2 text-sm">
                        <span class="min-w-0"><span class="block truncate text-cream">{{ i.email }}</span><span class="text-xs text-stone">{{ formatDate(i.created_at) }}</span></span>
                        <StatusBadge :status="i.status" />
                    </li>
                </ul>
            </Panel>
        </div>
    </div>
</template>
