<script setup lang="ts" generic="T extends { id: string | number }">
import { motion } from 'motion-v';
import IconDown from '~icons/material-symbols/arrow-downward-rounded';
import IconUp from '~icons/material-symbols/arrow-upward-rounded';
import IconNext from '~icons/material-symbols/chevron-right-rounded';
import IconPrevious from '~icons/material-symbols/chevron-left-rounded';
import IconSearch from '~icons/material-symbols/search-rounded';
import type { Column, Filters, Paginated } from '@/lib/types';
import { useListing } from '@/lib/useListing';

/**
 * A list with search, sorting and pages. A page says which columns there are, and fills them with
 * <template #name="{ row }">.
 */
const props = defineProps<{
    rows: Paginated<T>;
    columns: Column[];
    filters: Filters;
    placeholder: string;
    // Extra dropdowns next to the search box. The key is the name in the URL.
    choices?: { key: string; label: string; options: { value: string; label: string }[] }[];
}>();

const { filters: now, loading, load, search, sort } = useListing(() => props.filters);
</script>

<template>
    <div class="mb-4 flex flex-wrap gap-3">
        <label class="relative min-w-56 flex-1 sm:max-w-sm">
            <span class="sr-only">Search</span>
            <IconSearch class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-stone" aria-hidden="true" />
            <input type="search" class="field w-full pl-9!" :placeholder="placeholder" maxlength="100" :value="now.search" @input="search(($event.target as HTMLInputElement).value)" />
        </label>
        <select
            v-for="choice in choices"
            :key="choice.key"
            class="field"
            :aria-label="choice.label"
            :value="now[choice.key]"
            @change="load({ [choice.key]: ($event.target as HTMLSelectElement).value })"
        >
            <option value="">{{ choice.label }}: all</option>
            <option v-for="o in choice.options" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
    </div>

    <div class="panel overflow-hidden">
        <!-- The old rows stay, a little faded, until the new ones are here: no jumping. -->
        <div class="overflow-x-auto transition-opacity" :class="loading && 'opacity-50'" :aria-busy="loading">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-gold/30 bg-leather/40 text-xs text-stone">
                    <tr>
                        <th
                            v-for="c in columns"
                            :key="c.key"
                            scope="col"
                            class="px-4 py-3 font-semibold whitespace-nowrap"
                            :class="c.numeric && 'text-right'"
                            :aria-sort="c.sort && now.sort === c.sort ? (now.direction === 'asc' ? 'ascending' : 'descending') : undefined"
                        >
                            <button v-if="c.sort" type="button" class="inline-flex items-center gap-1 hover:text-shine" :class="[now.sort === c.sort && 'text-shine', c.numeric && 'flex-row-reverse']" @click="sort(c.sort)">
                                {{ c.label }}
                                <component :is="now.direction === 'asc' ? IconUp : IconDown" :class="now.sort !== c.sort && 'invisible'" aria-hidden="true" />
                            </button>
                            <template v-else>{{ c.label }}</template>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <motion.tr
                        v-for="(row, i) in rows.data"
                        :key="row.id"
                        class="border-b border-leather/70 transition-colors last:border-0 hover:bg-leather/40"
                        :initial="{ opacity: 0, x: -10 }"
                        :animate="{ opacity: 1, x: 0 }"
                        :transition="{ duration: 0.22, delay: i * 0.015 }"
                    >
                        <td v-for="c in columns" :key="c.key" class="px-4 py-3" :class="c.numeric && 'text-right tabular-nums'">
                            <slot :name="c.key" :row="row as T">{{ (row as Record<string, unknown>)[c.key] ?? '–' }}</slot>
                        </td>
                    </motion.tr>
                </tbody>
            </table>
            <p v-if="!rows.data.length" class="px-4 py-14 text-center text-stone">
                {{ now.search || choices?.some((c) => now[c.key]) ? 'Nothing matches this search.' : 'Nothing here yet.' }}
            </p>
        </div>

        <footer class="flex items-center justify-between gap-3 border-t border-gold/30 px-4 py-3 text-xs text-stone" aria-live="polite">
            <span>{{ rows.total ? `${rows.from ?? 0}–${rows.to ?? 0} of ${rows.total.toLocaleString('en')}` : 'No results' }}</span>
            <nav v-if="rows.last_page > 1" class="flex items-center gap-2" aria-label="Pages">
                <button type="button" class="field p-1.5! disabled:opacity-40" aria-label="Previous page" :disabled="rows.current_page <= 1" @click="load({}, rows.current_page - 1)"><IconPrevious /></button>
                {{ rows.current_page }} / {{ rows.last_page }}
                <button type="button" class="field p-1.5! disabled:opacity-40" aria-label="Next page" :disabled="rows.current_page >= rows.last_page" @click="load({}, rows.current_page + 1)"><IconNext /></button>
            </nav>
        </footer>
    </div>
</template>
