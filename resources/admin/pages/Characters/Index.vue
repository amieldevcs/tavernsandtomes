<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import DataTable from '@/components/DataTable.vue';
import Drawer from '@/components/Drawer.vue';
import Facts from '@/components/Facts.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatDate } from '@/lib/format';
import { routes } from '@/lib/routes';
import type { CharacterRow, Column, Filters, Paginated } from '@/lib/types';

const props = defineProps<{ rows: Paginated<CharacterRow>; filters: Filters; classes: string[] }>();

const columns: Column[] = [
    { key: 'name', label: 'Character', sort: 'character_name' },
    { key: 'class', label: 'Class' },
    { key: 'level', label: 'Level', sort: 'level', numeric: true },
    { key: 'player', label: 'Player' },
    { key: 'campaign', label: 'Campaign' },
    { key: 'created_at', label: 'Created', sort: 'created_at' },
];
const choices = [{ key: 'class', label: 'Class', options: props.classes.map((c) => ({ value: c, label: c })) }];

// "shown" keeps the last one while the drawer slides away, or it would go empty on the way out.
const open = ref(false);
const shown = ref<CharacterRow>();
const show = (row: CharacterRow) => { shown.value = row; open.value = true; };
const classNames = (c: CharacterRow) => c.classes.map((x) => `${x.subclass ? `${x.subclass} ` : ''}${x.name ?? '?'} ${x.level}`).join(' / ');
</script>

<template>
    <PageHeader title="Characters" />
    <DataTable :rows="rows" :columns="columns" :filters="filters" :choices="choices" placeholder="Character or player">
        <template #name="{ row }">
            <button type="button" class="link flex items-center gap-3 text-left font-semibold" @click="show(row)">
                <img v-if="row.picture_url" :src="row.picture_url" alt="" loading="lazy" class="size-9 rounded-full border border-gold/50 object-cover" />
                <span v-else class="grid size-9 flex-none place-items-center rounded-full border border-gold/50 bg-leather font-tavern" aria-hidden="true">{{ row.name.charAt(0) }}</span>
                {{ row.name }}
            </button>
        </template>
        <template #class="{ row }">{{ classNames(row) }}<span class="block text-xs text-stone">{{ row.race }}</span></template>
        <template #player="{ row }"><Link :href="routes.user(row.player.id)" class="link">{{ row.player.name }}</Link></template>
        <template #campaign="{ row }"><Link :href="routes.campaign(row.campaign.id)" class="link">{{ row.campaign.name }}</Link></template>
        <template #created_at="{ row }"><span class="whitespace-nowrap">{{ formatDate(row.created_at) }}</span></template>
    </DataTable>

    <Drawer :open="open" :title="shown?.name ?? ''" @close="open = false">
        <template v-if="shown">
            <img v-if="shown.picture_url" :src="shown.picture_url" alt="" class="mb-5 size-28 rounded-full border-2 border-gold/60 object-cover" />
            <ul class="mb-5 grid grid-cols-6 gap-2 text-center">
                <li v-for="(score, ability) in shown.abilities" :key="ability" class="rounded-lg border border-almond bg-leather/50 py-2">
                    <span class="block text-xs text-stone uppercase">{{ String(ability).slice(0, 3) }}</span><span class="font-semibold text-cream">{{ score }}</span>
                </li>
            </ul>
            <Facts :facts="{
                Class: classNames(shown), Race: shown.race, Alignment: shown.alignment,
                'Hit points': shown.hit_points.max === null ? null : `${shown.hit_points.current} / ${shown.hit_points.max}`,
                Player: shown.player.name, Campaign: shown.campaign.name, 'Inventory rows': shown.items, 'Spells picked': shown.spells,
                'Diary entries': `${shown.notes} (private)`, Created: formatDate(shown.created_at),
            }" />
        </template>
    </Drawer>
</template>
