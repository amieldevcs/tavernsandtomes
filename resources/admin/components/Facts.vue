<script setup lang="ts">
// A short list of "name: value". Values that are missing are left out.
defineProps<{ facts: Record<string, string | number | null | undefined> }>();
</script>

<template>
    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
        <template v-for="(value, name) in facts" :key="name">
            <template v-if="value !== null && value !== undefined && value !== ''">
                <dt class="text-stone">{{ name }}</dt>
                <dd class="text-cream">{{ value }}</dd>
            </template>
        </template>
    </dl>
</template>
