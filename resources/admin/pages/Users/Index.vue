<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Badge from '@/components/Badge.vue';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import { formatDate } from '@/lib/format';
import { routes } from '@/lib/routes';
import type { Column, Filters, Paginated, UserSummary } from '@/lib/types';

defineProps<{ rows: Paginated<UserSummary & { campaigns: number; characters: number }>; filters: Filters }>();

const columns: Column[] = [
    { key: 'name', label: 'Name', sort: 'name' },
    { key: 'email', label: 'Email', sort: 'email' },
    { key: 'status', label: 'Status' },
    { key: 'campaigns', label: 'Campaigns', sort: 'campaigns_count', numeric: true },
    { key: 'characters', label: 'Characters', sort: 'characters_count', numeric: true },
    { key: 'created_at', label: 'Joined', sort: 'created_at' },
];
const choices = [{ key: 'status', label: 'Status', options: [
    { value: 'verified', label: 'Verified' }, { value: 'unverified', label: 'Not verified' }, { value: 'dev', label: 'Dev users' },
] }];
</script>

<template>
    <PageHeader title="Users" text="Everybody with an account in the web app." />
    <DataTable :rows="rows" :columns="columns" :filters="filters" :choices="choices" placeholder="Name or email">
        <template #name="{ row }"><Link :href="routes.user(row.id)" prefetch class="link font-semibold">{{ row.name }}</Link></template>
        <template #status="{ row }">
            <span class="flex gap-1.5">
                <Badge :tone="row.verified ? 'green' : 'orange'">{{ row.verified ? 'Verified' : 'Not verified' }}</Badge>
                <Badge v-if="row.is_dev_user" tone="purple">Dev user</Badge>
            </span>
        </template>
        <template #created_at="{ row }"><span class="whitespace-nowrap">{{ formatDate(row.created_at) }}</span></template>
    </DataTable>
</template>
