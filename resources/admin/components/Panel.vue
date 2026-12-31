<script setup lang="ts">
import { motion } from 'motion-v';

// A card that slides in. "order" is its place on the page: later cards come a little later.
withDefaults(defineProps<{ title?: string; count?: number; order?: number }>(), { order: 0, title: undefined, count: undefined });
</script>

<template>
    <motion.section
        class="panel p-5"
        :initial="{ opacity: 0, y: 16 }"
        :animate="{ opacity: 1, y: 0 }"
        :transition="{ type: 'spring', stiffness: 260, damping: 28, delay: order * 0.05 }"
    >
        <h2 v-if="title" class="mb-4 font-tavern text-xl text-shine">
            {{ title }} <span v-if="count !== undefined" class="font-sans text-sm text-stone">{{ count }}</span>
        </h2>
        <slot />
    </motion.section>
</template>
