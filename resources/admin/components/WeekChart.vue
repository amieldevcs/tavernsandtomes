<script setup lang="ts">
import { motion } from 'motion-v';
import { computed, ref } from 'vue';
import { formatDate, formatShortDate } from '@/lib/format';

// Columns per week. One series, so one colour and no legend: the title says what it is.
const props = defineProps<{ title: string; unit: string; weeks: { week: string; count: number }[] }>();

const asTable = ref(false);
const active = ref<number | null>(null);

// Round steps on the axis. Never below 1: there is no half user.
const ticks = computed(() => {
    const highest = Math.max(1, ...props.weeks.map((w) => w.count));
    const rough = highest / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = Math.max(1, [1, 2, 5, 10].map((n) => n * power).find((n) => n >= rough)!);
    return Array.from({ length: Math.ceil(highest / step) + 1 }, (_, i) => i * step);
});
const top = computed(() => ticks.value[ticks.value.length - 1]!);
const percent = (count: number) => (count / top.value) * 100;
</script>

<template>
    <div class="mb-4 flex items-center justify-between gap-3">
        <h2 class="font-tavern text-xl text-shine">{{ title }}</h2>
        <button type="button" class="link text-xs" :aria-pressed="asTable" @click="asTable = !asTable">
            {{ asTable ? 'Show chart' : 'Show table' }}
        </button>
    </div>

    <div v-if="asTable" class="h-52 overflow-y-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-stone"><tr><th class="py-1">Week of</th><th class="py-1 text-right">{{ unit }}</th></tr></thead>
            <tbody>
                <tr v-for="w in weeks" :key="w.week" class="border-t border-leather">
                    <td class="py-1">{{ formatDate(w.week) }}</td><td class="py-1 text-right tabular-nums">{{ w.count }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div v-else class="flex h-52 gap-2 text-xs text-stone">
        <div class="relative mb-6 w-6 text-right tabular-nums" aria-hidden="true">
            <span v-for="t in ticks" :key="t" class="absolute right-0 translate-y-1/2" :style="{ bottom: `${percent(t)}%` }">{{ t }}</span>
        </div>
        <div class="relative mb-6 flex-1">
            <div v-for="t in ticks" :key="t" class="absolute inset-x-0 h-px bg-leather" :style="{ bottom: `${percent(t)}%` }" />
            <ul class="absolute inset-0 flex">
                <!-- The whole slot reacts to the mouse, so a low column is as easy to hit as a high one. -->
                <li
                    v-for="(w, i) in weeks"
                    :key="w.week"
                    class="relative flex flex-1 items-end justify-center outline-offset-0"
                    tabindex="0"
                    :aria-label="`Week of ${formatDate(w.week)}: ${w.count}`"
                    @pointerenter="active = i"
                    @pointerleave="active = null"
                    @focus="active = i"
                    @blur="active = null"
                >
                    <motion.div
                        class="w-3/5 max-w-6 rounded-t transition-colors"
                        :class="active === i ? 'bg-yellow' : 'bg-gold'"
                        :initial="{ height: '0%' }"
                        :animate="{ height: `${percent(w.count)}%` }"
                        :transition="{ type: 'spring', stiffness: 120, damping: 18, delay: i * 0.03 }"
                    />
                    <!-- Every third week, or they run into each other on a phone. -->
                    <span v-if="(weeks.length - 1 - i) % 3 === 0" class="absolute top-full mt-1.5 whitespace-nowrap" aria-hidden="true">{{ formatShortDate(w.week) }}</span>
                    <div
                        v-if="active === i"
                        class="pointer-events-none absolute z-10 rounded border border-gold/60 bg-ink px-2 py-1 whitespace-nowrap shadow-lg"
                        :class="i < 2 ? 'left-0' : i > weeks.length - 3 ? 'right-0' : ''"
                        :style="{ bottom: `min(calc(${percent(w.count)}% + 6px), 75%)` }"
                    >
                        <strong class="text-sm text-cream">{{ w.count }}</strong> · week of {{ formatShortDate(w.week) }}
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>
