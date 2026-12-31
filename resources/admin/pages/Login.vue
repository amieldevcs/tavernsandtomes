<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { animate, motion, MotionConfig } from 'motion-v';
import { ref } from 'vue';
import logo from '@/assets/logo-color.svg';
import { routes } from '@/lib/routes';

defineProps<{ signedInAs: string | null }>();

const form = useForm({ email: '', password: '', remember: false });
const card = ref<HTMLFormElement>();

function submit() {
    form.post(routes.login, {
        onError: () => {
            // Shake "no", like a lock that doesn't open.
            if (card.value && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                animate(card.value, { x: [0, -10, 10, -6, 6, 0] }, { duration: 0.4 });
            }
        },
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Log in" />
    <MotionConfig reduced-motion="user">
        <main class="grid min-h-screen place-items-center p-4">
            <motion.div
                class="w-full max-w-sm"
                :initial="{ opacity: 0, y: 24, scale: 0.97 }"
                :animate="{ opacity: 1, y: 0, scale: 1 }"
                :transition="{ type: 'spring', stiffness: 200, damping: 22 }"
            >
                <form ref="card" class="panel space-y-4 p-8 shadow-2xl" @submit.prevent="submit">
                    <img :src="logo" alt="Taverns & Tomes" class="mx-auto h-36 object-contain" />
                    <h1 class="text-center font-tavern text-2xl text-shine">Admin panel</h1>

                    <p v-if="signedInAs" class="rounded border border-almond bg-leather/50 p-3 text-sm">
                        You're signed in as {{ signedInAs }}, but that account can't open the admin panel. Log in with a dev account.
                    </p>

                    <label class="block text-sm">
                        <span class="mb-1 block text-stone">Email</span>
                        <input v-model="form.email" type="email" autocomplete="username" required autofocus class="field w-full" :aria-invalid="!!form.errors.email" aria-describedby="login-error" />
                    </label>
                    <label class="block text-sm">
                        <span class="mb-1 block text-stone">Password</span>
                        <input v-model="form.password" type="password" autocomplete="current-password" required class="field w-full" />
                    </label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.remember" type="checkbox" class="accent-gold" /> Remember me</label>

                    <p id="login-error" role="alert" class="text-sm text-[#ff9d92] empty:hidden">{{ form.errors.email ?? form.errors.password }}</p>

                    <motion.button
                        type="submit"
                        class="w-full rounded-lg bg-gold px-4 py-2.5 font-semibold text-ink transition-colors hover:bg-yellow disabled:opacity-60"
                        :while-press="{ scale: 0.97 }"
                        :disabled="form.processing"
                    >
                        {{ form.processing ? 'Logging in…' : 'Log in' }}
                    </motion.button>
                </form>
            </motion.div>
        </main>
    </MotionConfig>
</template>
