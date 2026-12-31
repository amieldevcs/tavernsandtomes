<script setup lang="ts">
import Badge from '@/components/Badge.vue';
import { label } from '@/lib/format';

// Campaigns, sessions and invitations: what each status looks like.
const tones = {
    running: 'green', in_progress: 'green', accepted: 'green',
    not_started: 'orange', pending: 'orange',
    ended: 'plain', done: 'plain', expired: 'plain', revoked: 'plain',
    deleted: 'red', declined: 'red',
} as const;

defineProps<{ status: string }>();
</script>

<template>
    <Badge :tone="tones[status as keyof typeof tones] ?? 'plain'">{{ label(status) }}</Badge>
</template>
