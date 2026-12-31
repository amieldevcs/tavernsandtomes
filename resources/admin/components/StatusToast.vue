<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { AnimatePresence, motion } from 'motion-v';
import { onBeforeUnmount, ref } from 'vue';

// "Longsword is saved." after a change. Laravel sends it once, with the next page.
const page = usePage<{ status: string | null }>();
const shown = ref<{ id: number; text: string }>();
let timer: ReturnType<typeof setTimeout> | undefined;
let id = 0;

// On every answer, not with a watch: saving twice gives the same text, and should show twice.
const stop = router.on('success', () => {
    if (!page.props.status) return;
    shown.value = { id: ++id, text: page.props.status };
    clearTimeout(timer);
    timer = setTimeout(() => (shown.value = undefined), 4000);
});
onBeforeUnmount(() => {
    stop();
    clearTimeout(timer);
});
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 bottom-6 z-60 flex justify-center px-4" role="status">
        <AnimatePresence>
            <motion.p
                v-if="shown"
                :key="shown.id"
                class="rounded-lg border border-gold bg-leather px-4 py-2.5 text-sm font-semibold text-shine shadow-2xl"
                :initial="{ opacity: 0, y: 24, scale: 0.95 }"
                :animate="{ opacity: 1, y: 0, scale: 1 }"
                :exit="{ opacity: 0, y: 12 }"
                :transition="{ type: 'spring', stiffness: 400, damping: 28 }"
            >
                {{ shown.text }}
            </motion.p>
        </AnimatePresence>
    </div>
</template>
