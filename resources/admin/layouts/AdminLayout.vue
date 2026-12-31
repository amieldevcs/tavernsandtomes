<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { AnimatePresence, motion, MotionConfig } from 'motion-v';
import { computed, ref, watch, type Component } from 'vue';
import IconSessions from '~icons/material-symbols/auto-stories-rounded';
import IconHomebrew from '~icons/material-symbols/construction-rounded';
import IconDashboard from '~icons/material-symbols/dashboard-rounded';
import IconUsers from '~icons/material-symbols/group-rounded';
import IconLogout from '~icons/material-symbols/logout-rounded';
import IconCampaigns from '~icons/material-symbols/map-rounded';
import IconCompendium from '~icons/material-symbols/menu-book-rounded';
import IconMenu from '~icons/material-symbols/menu-rounded';
import IconCharacters from '~icons/material-symbols/shield-person-rounded';
import IconCommands from '~icons/material-symbols/terminal-rounded';
import logo from '@/assets/logo-color.svg';
import StatusToast from '@/components/StatusToast.vue';
import { routes } from '@/lib/routes';

const links: { label: string; href: string; section?: string; icon: Component }[] = [
    { label: 'Dashboard', href: routes.dashboard, icon: IconDashboard },
    { label: 'Users', href: routes.users, icon: IconUsers },
    { label: 'Campaigns', href: routes.campaigns, icon: IconCampaigns },
    { label: 'Characters', href: routes.characters, icon: IconCharacters },
    { label: 'Game sessions', href: routes.sessions, icon: IconSessions },
    { label: 'Homebrew', href: routes.homebrew, icon: IconHomebrew },
    // Opens on the items; "section" keeps it lit on the spells and conditions too.
    { label: 'Compendium', href: routes.compendium('items'), section: routes.compendium(''), icon: IconCompendium },
    { label: 'Commands', href: routes.commands, icon: IconCommands },
];

const page = usePage<{ auth: { user: { name: string; email: string } | null } }>();
// Without the ?search=... part: typing in a list must not count as opening another page.
const path = computed(() => page.url.split('?')[0]!);
const isActive = ({ href, section }: { href: string; section?: string }) =>
    path.value === href || (href !== routes.dashboard && path.value.startsWith(section ?? `${href}/`));

const menuOpen = ref(false); // phones only
watch(path, () => (menuOpen.value = false));
</script>

<template>
    <!-- reduced-motion="user": people who asked their computer for less motion only get the fades. -->
    <MotionConfig reduced-motion="user">
        <div class="min-h-screen lg:pl-64">
            <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-gold/40 bg-dark-brown/95 px-4 py-3 lg:hidden">
                <button type="button" class="rounded p-1 text-2xl" aria-label="Menu" aria-controls="admin-menu" :aria-expanded="menuOpen" @click="menuOpen = !menuOpen"><IconMenu /></button>
                <span class="font-tavern text-lg text-shine">Taverns &amp; Tomes Admin</span>
            </header>

            <AnimatePresence>
                <motion.div v-if="menuOpen" class="fixed inset-0 z-30 bg-black/60 lg:hidden" :initial="{ opacity: 0 }" :animate="{ opacity: 1 }" :exit="{ opacity: 0 }" @click="menuOpen = false" />
            </AnimatePresence>

            <!-- "invisible" when closed, so Tab skips the links on a phone. -->
            <aside
                id="admin-menu"
                class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-gold/40 bg-dark-brown p-4 transition-[transform,visibility] duration-300 ease-out motion-reduce:transition-none lg:visible lg:translate-x-0"
                :class="menuOpen ? 'visible translate-x-0' : 'invisible -translate-x-full'"
                @keydown.esc="menuOpen = false"
            >
                <Link :href="routes.dashboard" class="mb-6 block px-2">
                    <img :src="logo" alt="Taverns & Tomes" class="mx-auto h-36 object-contain" />
                    <span class="mt-2 block text-center text-xs font-semibold text-stone">Admin panel</span>
                </Link>

                <nav class="flex-1 space-y-1 overflow-y-auto" aria-label="Admin">
                    <!-- prefetch: the page is fetched when the mouse gets there, so a click feels instant. -->
                    <Link
                        v-for="link in links"
                        :key="link.href"
                        :href="link.href"
                        prefetch
                        class="relative flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors hover:text-shine"
                        :class="isActive(link) ? 'text-shine' : 'text-parchment'"
                        :aria-current="isActive(link) ? 'page' : undefined"
                    >
                        <!-- One pill for all links: the same layout-id makes it glide to the active one. -->
                        <motion.span
                            v-if="isActive(link)"
                            layout-id="active-link"
                            class="absolute inset-0 rounded-lg border border-gold/60 bg-leather shadow-[0_0_14px_#ca901144]"
                            :transition="{ type: 'spring', stiffness: 380, damping: 32 }"
                        />
                        <component :is="link.icon" class="relative text-xl text-gold" aria-hidden="true" />
                        <span class="relative">{{ link.label }}</span>
                    </Link>
                </nav>

                <div v-if="page.props.auth.user" class="mt-4 flex items-center gap-2 border-t border-gold/30 pt-4">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-cream">{{ page.props.auth.user.name }}</p>
                        <p class="truncate text-xs text-stone">{{ page.props.auth.user.email }}</p>
                    </div>
                    <button type="button" class="rounded p-2 text-lg hover:bg-leather hover:text-shine" aria-label="Log out" title="Log out" @click="router.post(routes.logout)"><IconLogout /></button>
                </div>
            </aside>

            <!-- A new key is a new element, so every page slides in. -->
            <motion.main
                :key="path"
                class="mx-auto max-w-7xl p-4 sm:p-6 lg:p-8"
                :initial="{ opacity: 0, y: 14 }"
                :animate="{ opacity: 1, y: 0 }"
                :transition="{ duration: 0.28, ease: 'easeOut' }"
            >
                <slot />
            </motion.main>
            <StatusToast />
        </div>
    </MotionConfig>
</template>
