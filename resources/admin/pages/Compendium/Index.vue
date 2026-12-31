<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/Badge.vue';
import CompendiumForm from '@/components/CompendiumForm.vue';
import DataTable from '@/components/DataTable.vue';
import Drawer from '@/components/Drawer.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { formatCost, formatDate, label } from '@/lib/format';
import { routes } from '@/lib/routes';
import type { Column, CompendiumRow, CompendiumType, Filters, Paginated } from '@/lib/types';

const props = defineProps<{
    type: CompendiumType;
    rows: Paginated<CompendiumRow>;
    filters: Filters;
    groups: string[];
    deleted: { id: number; name: string; ruleset: string; by: string | null; at: string }[];
}>();

const tabs: CompendiumType[] = ['items', 'spells', 'conditions'];

// Computed, because Vue keeps this page when you go from one tab to the next.
const columns = computed<Column[]>(() => [
    { key: 'name', label: 'Name', sort: { items: 'item_name', spells: 'spell_name', conditions: 'condition_name' }[props.type] },
    { key: 'ruleset', label: 'Rules' },
    ...(props.type === 'items' ? [{ key: 'group', label: 'Category' }, { key: 'cost', label: 'Cost', sort: 'cost_cp', numeric: true }] : []),
    ...(props.type === 'spells' ? [{ key: 'group', label: 'School' }, { key: 'level', label: 'Level', sort: 'level', numeric: true }] : []),
    { key: 'source', label: 'Source' },
]);
const choices = computed(() => [
    { key: 'ruleset', label: 'Rules', options: ['2014', '2024'].map((value) => ({ value, label: value })) },
    ...(props.groups.length ? [{ key: 'group', label: props.type === 'items' ? 'Category' : 'School', options: props.groups.map((value) => ({ value, label: label(value) })) }] : []),
    { key: 'edited', label: 'Changes', options: [{ value: 'yes', label: 'Edited here' }] },
]);

const open = ref(false);
const shown = ref<CompendiumRow>();
const opened = ref(0); // a new number is a new form, so an old error or half-typed text is gone
const show = (row: CompendiumRow) => { shown.value = row; opened.value++; open.value = true; };

const bringBack = (id: number) => router.delete(routes.compendiumDeleted(id), { preserveScroll: true, preserveState: true });
</script>

<template>
    <PageHeader title="Compendium" text="The global rules data that every campaign uses." />

    <nav class="mb-5 flex gap-2" aria-label="Compendium">
        <Link v-for="t in tabs" :key="t" :href="routes.compendium(t)" prefetch class="button" :class="t === type && 'is-main'" :aria-current="t === type ? 'page' : undefined">{{ label(t) }}</Link>
    </nav>

    <DataTable :key="type" :rows="rows" :columns="columns" :filters="filters" :choices="choices" placeholder="Name">
        <template #name="{ row }">
            <button type="button" class="link text-left font-semibold" @click="show(row)">{{ row.name }}</button>
            <Badge v-if="row.is_edited" tone="blue" class="ml-2">Edited</Badge>
        </template>
        <template #group="{ row }">{{ label(row.group) }}</template>
        <template #cost="{ row }"><span class="whitespace-nowrap">{{ formatCost(row.values.cost_cp as number | null) }}</span></template>
        <template #level="{ row }">{{ row.values.level || 'Cantrip' }}</template>
    </DataTable>

    <Panel v-if="deleted.length" title="Deleted" :count="deleted.length" class="mt-6">
        <p class="mb-3 text-sm text-stone">
            These stay away when the rules are downloaded again. After "Bring back", download the {{ type }} on the
            <Link :href="routes.commands" class="link">Commands</Link> page.
        </p>
        <ul class="divide-y divide-leather">
            <li v-for="d in deleted" :key="d.id" class="flex items-center justify-between gap-3 py-2.5 text-sm">
                <span><span class="font-semibold text-cream">{{ d.name }}</span> <span class="text-xs text-stone">{{ d.ruleset }} · {{ formatDate(d.at) }}{{ d.by ? ` by ${d.by}` : '' }}</span></span>
                <button type="button" class="button" @click="bringBack(d.id)">Bring back</button>
            </li>
        </ul>
    </Panel>

    <Drawer :open="open" :title="shown?.name ?? ''" @close="open = false">
        <CompendiumForm v-if="shown" :key="opened" :type="type" :row="shown" @done="open = false" />
    </Drawer>
</template>
