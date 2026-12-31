<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import DataTable from '@/components/DataTable.vue';
import Drawer from '@/components/Drawer.vue';
import Facts from '@/components/Facts.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate } from '@/lib/format';
import { routes } from '@/lib/routes';
import type { Column, Filters, Paginated, SessionRow } from '@/lib/types';

defineProps<{ rows: Paginated<SessionRow>; filters: Filters }>();

const columns: Column[] = [
    { key: 'title', label: 'Session', sort: 'title' },
    { key: 'number', label: 'No.', sort: 'session_number', numeric: true },
    { key: 'campaign', label: 'Campaign' },
    { key: 'status', label: 'Status' },
    { key: 'events', label: 'Log lines', sort: 'events_count', numeric: true },
    { key: 'participants', label: 'Present', sort: 'participants_count', numeric: true },
    { key: 'date', label: 'Date', sort: 'session_date' },
];
const choices = [{ key: 'status', label: 'Status', options: [{ value: 'in_progress', label: 'In progress' }, { value: 'done', label: 'Done' }] }];

const open = ref(false);
const shown = ref<SessionRow>();
const show = (row: SessionRow) => { shown.value = row; open.value = true; };
const title = (s?: SessionRow) => (s ? (s.title ?? `Session ${s.number}`) : '');
</script>

<template>
    <PageHeader title="Game sessions" />
    <DataTable :rows="rows" :columns="columns" :filters="filters" :choices="choices" placeholder="Session or campaign">
        <template #title="{ row }"><button type="button" class="link text-left font-semibold" @click="show(row)">{{ title(row) }}</button></template>
        <template #campaign="{ row }"><Link :href="routes.campaign(row.campaign.id)" class="link">{{ row.campaign.name }}</Link></template>
        <template #status="{ row }"><StatusBadge :status="row.status" /></template>
        <template #date="{ row }"><span class="whitespace-nowrap">{{ formatDate(row.date) }}</span></template>
    </DataTable>

    <Drawer :open="open" :title="title(shown)" @close="open = false">
        <template v-if="shown">
            <Facts :facts="{
                Campaign: shown.campaign.name, 'Session number': shown.number, Date: formatDate(shown.date), Place: shown.location,
                'Log lines': shown.events, 'Characters present': shown.participants, 'NPCs met': shown.npcs, 'Locations visited': shown.locations,
            }" />
            <h3 class="mt-6 mb-2 text-sm font-semibold text-stone">Summary</h3>
            <p class="text-sm leading-relaxed whitespace-pre-line">{{ shown.summary || 'No summary yet.' }}</p>
        </template>
    </Drawer>
</template>
