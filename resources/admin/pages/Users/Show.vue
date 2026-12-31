<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Badge from '@/components/Badge.vue';
import Facts from '@/components/Facts.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { formatDate, roleNames } from '@/lib/format';
import { routes } from '@/lib/routes';
import type { Membership, Ref, UserSummary } from '@/lib/types';

defineProps<{
    user: UserSummary;
    campaigns: (Membership & { id: string; name: string })[];
    characters: { id: number; name: string; level: number; race: string | null; class: string | null; campaign: Ref<string> }[];
}>();
</script>

<template>
    <PageHeader :title="user.name" :back="{ href: routes.users, label: 'Users' }">
        <Badge :tone="user.verified ? 'green' : 'orange'">{{ user.verified ? 'Verified' : 'Not verified' }}</Badge>
        <Badge v-if="user.is_dev_user" tone="purple">Dev user</Badge>
    </PageHeader>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <Panel title="Account"><Facts :facts="{ Email: user.email, Joined: formatDate(user.created_at), Id: user.id }" /></Panel>

        <Panel title="Campaigns" :count="campaigns.length" :order="1">
            <p v-if="!campaigns.length" class="text-sm text-stone">Not in a campaign.</p>
            <ul class="divide-y divide-leather">
                <li v-for="c in campaigns" :key="c.id" class="py-2.5 text-sm">
                    <Link :href="routes.campaign(c.id)" prefetch class="link font-semibold">{{ c.name }}</Link>
                    <span class="mt-1 flex flex-wrap gap-1.5"><Badge v-for="role in roleNames(c)" :key="role">{{ role }}</Badge></span>
                </li>
            </ul>
        </Panel>

        <Panel title="Characters" :count="characters.length" :order="2">
            <p v-if="!characters.length" class="text-sm text-stone">No characters yet.</p>
            <ul class="divide-y divide-leather">
                <li v-for="c in characters" :key="c.id" class="py-2.5 text-sm">
                    <span class="font-semibold text-cream">{{ c.name }}</span>
                    <span class="block text-xs text-stone">
                        Level {{ c.level }} {{ c.race }} {{ c.class }} in <Link :href="routes.campaign(c.campaign.id)" class="link">{{ c.campaign.name }}</Link>
                    </span>
                </li>
            </ul>
        </Panel>
    </div>
</template>
