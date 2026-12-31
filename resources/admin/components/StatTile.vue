<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { animate, motion, useReducedMotion } from 'motion-v';
import { onBeforeUnmount, onMounted, ref, type Component } from 'vue';

const props = defineProps<{ label: string; total: number; week: number; href: string; icon: Component; order: number }>();

// Counts up from 0 when the page opens. Not for people who asked their computer for less motion.
const reduced = useReducedMotion();
const shown = ref(props.total);
let counting: { stop: () => void } | undefined;
onMounted(() => {
    if (reduced.value) return;
    counting = animate(0, props.total, { duration: 0.8, ease: 'easeOut', onUpdate: (value) => (shown.value = Math.round(value)) });
});
onBeforeUnmount(() => counting?.stop());
</script>

<template>
    <motion.div
        :initial="{ opacity: 0, y: 20 }"
        :animate="{ opacity: 1, y: 0 }"
        :while-hover="{ y: -4 }"
        :while-press="{ scale: 0.97 }"
        :transition="{ type: 'spring', stiffness: 300, damping: 24, delay: order * 0.05 }"
    >
        <Link :href="href" prefetch class="panel block p-4 transition-colors hover:border-gold">
            <span class="flex items-center justify-between text-sm text-stone">
                {{ label }} <component :is="icon" class="text-xl text-gold" aria-hidden="true" />
            </span>
            <!-- The counting is only for the eye; a screen reader gets the number itself. -->
            <span class="mt-1 block text-3xl font-semibold text-cream" aria-hidden="true">{{ shown.toLocaleString('en') }}</span>
            <span class="sr-only">{{ total }}</span>
            <span class="mt-1 block text-xs text-stone">{{ week ? `+${week} in the last 7 days` : 'None new in the last 7 days' }}</span>
        </Link>
    </motion.div>
</template>
