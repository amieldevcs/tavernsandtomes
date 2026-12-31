<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import Badge from '@/components/Badge.vue';
import DataTable from '@/components/DataTable.vue';
import Drawer from '@/components/Drawer.vue';
import Facts from '@/components/Facts.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatCost, formatDate, label } from '@/lib/format';
import { routes } from '@/lib/routes';
import type { Column, Filters, HomebrewRow, Paginated } from '@/lib/types';

defineProps<{ rows: Paginated<HomebrewRow>; filters: Filters }>();

const columns: Column[] = [
    { key: 'name', label: 'Item', sort: 'item_name' },
    { key: 'type', label: 'Type' },
    { key: 'category', label: 'Category' },
    { key: 'campaign', label: 'Campaign' },
    { key: 'cost', label: 'Cost', sort: 'cost_cp', numeric: true },
    { key: 'owned', label: 'In inventories', sort: 'owned_count', numeric: true },
    { key: 'created_at', label: 'Created', sort: 'created_at' },
];
const choices = [
    { key: 'type', label: 'Type', options: [{ value: 'new', label: 'New items' }, { value: 'edit', label: 'Edited rules items' }] },
    { key: 'kind', label: 'Kind', options: ['weapon', 'armor', 'accessory', 'other'].map((k) => ({ value: k, label: label(k) })) },
];

const open = ref(false);
const shown = ref<HomebrewRow>();
const show = (row: HomebrewRow) => { shown.value = row; open.value = true; };
</script>

<template>
    <PageHeader title="Homebrew" text="Items the campaigns made, and rules items they changed for themselves." />
    <DataTable :rows="rows" :columns="columns" :filters="filters" :choices="choices" placeholder="Item or campaign">
        <template #name="{ row }">
            <button type="button" class="link text-left font-semibold" @click="show(row)">{{ row.name }}</button>
            <span v-if="row.original" class="block text-xs text-stone">changed from {{ row.original }}</span>
        </template>
        <template #type="{ row }"><Badge :tone="row.original ? 'blue' : 'gold'">{{ row.original ? 'Edited' : 'New' }}</Badge></template>
        <template #category="{ row }">{{ label(row.category) }}<span v-if="row.rarity" class="block text-xs text-stone">{{ label(row.rarity) }}</span></template>
        <template #campaign="{ row }"><Link :href="routes.campaign(row.campaign.id)" class="link">{{ row.campaign.name }}</Link></template>
        <template #cost="{ row }"><span class="whitespace-nowrap">{{ formatCost(row.cost_cp) }}</span></template>
        <template #created_at="{ row }"><span class="whitespace-nowrap">{{ formatDate(row.created_at) }}</span></template>
    </DataTable>

    <Drawer :open="open" :title="shown?.name ?? ''" @close="open = false">
        <template v-if="shown">
            <img v-if="shown.picture_url" :src="shown.picture_url" alt="" class="mb-5 max-h-56 rounded-lg border border-gold/40 object-contain" />
            <div class="mb-4 flex flex-wrap gap-1.5">
                <Badge :tone="shown.original ? 'blue' : 'gold'">{{ shown.original ? 'Edited' : 'New' }}</Badge>
                <Badge v-if="shown.is_magical" tone="purple">Magical</Badge>
                <Badge v-if="shown.requires_attunement">Attunement{{ shown.attunement_by ? `: ${shown.attunement_by}` : '' }}</Badge>
            </div>
            <Facts :facts="{
                'Changed from': shown.original, Campaign: shown.campaign.name, Rules: shown.ruleset, Category: label(shown.category),
                Rarity: shown.rarity && label(shown.rarity), Damage: shown.weapon?.damage, Properties: shown.weapon?.properties.join(', '),
                'Armor Class': shown.armor_class, Cost: formatCost(shown.cost_cp), Weight: shown.weight && `${Number(shown.weight)} lb`,
                'In inventories': shown.owned, Created: formatDate(shown.created_at),
            }" />
            <p v-if="shown.description" class="mt-5 text-sm leading-relaxed whitespace-pre-line">{{ shown.description }}</p>
        </template>
    </Drawer>
</template>
