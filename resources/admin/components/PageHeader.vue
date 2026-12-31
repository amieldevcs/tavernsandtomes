<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import IconBack from '~icons/material-symbols/arrow-back-rounded';

defineProps<{ title: string; text?: string; back?: { href: string; label: string } }>();
</script>

<template>
    <Head :title="title" />
    <header class="mb-6">
        <Link v-if="back" :href="back.href" class="link mb-2 inline-flex items-center gap-1 text-sm">
            <IconBack aria-hidden="true" /> {{ back.label }}
        </Link>
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="font-tavern text-3xl text-shine">{{ title }}</h1>
            <slot />
        </div>
        <p v-if="text" class="mt-1 text-sm text-stone">{{ text }}</p>
    </header>
</template>
