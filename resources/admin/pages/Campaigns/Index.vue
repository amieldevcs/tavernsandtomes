<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate } from '@/lib/format';
import { routes } from '@/lib/routes';
import type { CampaignSummary, Column, Filters, Paginated } from '@/lib/types';

defineProps<{
    rows: Paginated<CampaignSummary & { members: number; characters: number; sessions: number; homebrew: number }>;
    filters: Filters;
}>();

const columns: Column[] = [
    { key: 'name', label: 'Campaign', sort: 'campaign_name' },
    { key: 'status', label: 'Status' },
    { key: 'creator', label: 'Made by' },
    { key: 'dungeon_master', label: 'Dungeon Master' },
    { key: 'members', label: 'Members', sort: 'members_count', numeric: true },
    { key: 'characters', label: 'Characters', sort: 'characters_count', numeric: true },
    { key: 'sessions', label: 'Sessions', sort: 'game_sessions_count', numeric: true },
    { key: 'homebrew', label: 'Homebrew', sort: 'homebrew_count', numeric: true },
    { key: 'created_at', label: 'Created', sort: 'created_at' },
];
const choices = [{ key: 'status', label: 'Status', options: [
    { value: 'not_started', label: 'Not started' }, { value: 'running', label: 'Running' },
    { value: 'ended', label: 'Ended' }, { value: 'deleted', label: 'Deleted' },
] }];
</script>

<template>
    <PageHeader title="Campaigns" />
    <DataTable :rows="rows" :columns="columns" :filters="filters" :choices="choices" placeholder="Campaign or guild">
        <template #name="{ row }">
            <Link :href="routes.campaign(row.id)" prefetch class="link font-semibold">{{ row.name }}</Link>
            <span class="block text-xs text-stone">{{ row.guild ? `${row.guild} · ` : '' }}{{ row.ruleset }} rules</span>
        </template>
        <template #status="{ row }"><StatusBadge :status="row.status" /></template>
        <template #creator="{ row }"><Link v-if="row.creator" :href="routes.user(row.creator.id)" class="link">{{ row.creator.name }}</Link><template v-else>–</template></template>
        <template #dungeon_master="{ row }"><Link v-if="row.dungeon_master" :href="routes.user(row.dungeon_master.id)" class="link">{{ row.dungeon_master.name }}</Link><template v-else>–</template></template>
        <template #created_at="{ row }"><span class="whitespace-nowrap">{{ formatDate(row.created_at) }}</span></template>
    </DataTable>
</template>
