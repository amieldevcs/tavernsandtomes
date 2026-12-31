<script setup lang="ts">
import { AnimatePresence, motion } from 'motion-v';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import IconClose from '~icons/material-symbols/close-rounded';

// Details that slide in from the right, on top of the list.
const props = defineProps<{ open: boolean; title: string }>();
const emit = defineEmits<{ close: [] }>();

const closeButton = ref<HTMLButtonElement>();
let openedFrom: HTMLElement | null = null;

// "inert" switches the page behind it off, so Tab can't wander out of the drawer.
const lockPage = (lock: boolean) => {
    document.getElementById('app')?.toggleAttribute('inert', lock);
    document.body.style.overflow = lock ? 'hidden' : '';
};
const onKey = (e: KeyboardEvent) => e.key === 'Escape' && emit('close');

watch(() => props.open, async (open) => {
    if (open) {
        openedFrom = document.activeElement as HTMLElement | null;
        window.addEventListener('keydown', onKey);
        await nextTick();
        lockPage(true);
        closeButton.value?.focus();
    } else {
        window.removeEventListener('keydown', onKey);
        lockPage(false);
        openedFrom?.focus(); // back to the row it was opened from
    }
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    lockPage(false);
});
</script>

<template>
    <Teleport to="body">
        <AnimatePresence>
            <motion.div
                v-if="open"
                key="shade"
                class="fixed inset-0 z-40 bg-black/60 backdrop-blur-xs"
                :initial="{ opacity: 0 }"
                :animate="{ opacity: 1 }"
                :exit="{ opacity: 0 }"
                @click="emit('close')"
            />
            <motion.aside
                v-if="open"
                key="drawer"
                role="dialog"
                aria-modal="true"
                :aria-label="title"
                class="fixed inset-y-0 right-0 z-50 w-full max-w-md overflow-y-auto border-l border-gold/50 bg-dark-brown p-6 shadow-2xl"
                :initial="{ x: '100%' }"
                :animate="{ x: 0 }"
                :exit="{ x: '100%' }"
                :transition="{ type: 'spring', stiffness: 320, damping: 34 }"
            >
                <div class="mb-5 flex items-start justify-between gap-4">
                    <h2 class="font-tavern text-2xl text-shine">{{ title }}</h2>
                    <button ref="closeButton" type="button" class="rounded p-1 text-xl hover:bg-leather" aria-label="Close" @click="emit('close')"><IconClose /></button>
                </div>
                <slot />
            </motion.aside>
        </AnimatePresence>
    </Teleport>
</template>
