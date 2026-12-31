<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { motion } from 'motion-v';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import IconFailed from '~icons/material-symbols/error-rounded';
import IconDone from '~icons/material-symbols/check-circle-rounded';
import IconRunning from '~icons/material-symbols/progress-activity';
import IconWaiting from '~icons/material-symbols/schedule-rounded';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { label, plural } from '@/lib/format';
import { routes } from '@/lib/routes';

const props = defineProps<{ datasets: string[]; rulesets: string[]; edits: number }>();

type State = 'waiting' | 'running' | 'done' | 'failed';
interface Step { name: string; body: Record<string, string>; state: State; output: string; seconds: number }

const datasets = ref([...props.datasets]);
const rulesets = ref([...props.rulesets]);
const steps = ref<Step[]>([]);
const running = ref(false);
const stopping = ref(false);
const finished = computed(() => steps.value.filter((s) => s.state === 'done' || s.state === 'failed').length);

const icons = { waiting: IconWaiting, running: IconRunning, done: IconDone, failed: IconFailed };
const colours = { waiting: 'text-stone', running: 'text-gold animate-spin', done: 'text-green', failed: 'text-red' };

const step = (name: string, body: Record<string, string>): Step => ({ name, body, state: 'waiting', output: '', seconds: 0 });

const download = () => run(props.rulesets.filter((r) => rulesets.value.includes(r)).flatMap((ruleset) =>
    // From props, not from the ticks: this order matters, and ticks come in the order of clicking.
    props.datasets.filter((d) => datasets.value.includes(d)).map((dataset) => step(`${label(dataset)} ${ruleset}`, { command: 'sync', dataset, ruleset }))));
const seed = () => run([step('Races, classes and backgrounds', { command: 'seed' })]);

// Laravel's protection against other sites sending requests: it wants its cookie back in a header.
const token = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

async function run(list: Step[]) {
    steps.value = list;
    running.value = true;
    stopping.value = false;
    for (const s of steps.value) {
        if (stopping.value) break;
        s.state = 'running';
        const start = Date.now();
        try {
            const response = await fetch(routes.commands, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token() },
                body: JSON.stringify(s.body),
            });
            if (response.status === 401 || response.status === 419) throw new Error('Your login has expired. Reload the page.');
            const answer = (await response.json()) as { ok?: boolean; output?: string; message?: string };
            s.state = answer.ok ? 'done' : 'failed';
            s.output = answer.output ?? answer.message ?? '';
        } catch (e) {
            s.state = 'failed';
            // No JSON: the server cut it off, and sent its own error page.
            s.output = e instanceof SyntaxError ? 'The server stopped before this was ready. Try this one on its own.' : (e as Error).message;
        }
        s.seconds = Math.round((Date.now() - start) / 1000);
        // Later steps need the earlier ones.
        if (s.state === 'failed') break;
    }
    running.value = false;
    router.flushAll(); // pages fetched ahead of time still have the old data
}

// The steps are sent from this page, so leaving it stops the rest.
const question = 'A command is still running. The steps after it are skipped when you leave. Leave anyway?';
const beforeUnload = (e: BeforeUnloadEvent) => running.value && e.preventDefault();
const stopListening = router.on('before', (e) => (running.value && !e.detail.visit.prefetch ? window.confirm(question) : true));
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => {
    stopping.value = true;
    stopListening();
    window.removeEventListener('beforeunload', beforeUnload);
});
</script>

<template>
    <PageHeader title="Commands" text="Load the global rules data again. It's safe to do this at any time." />

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <Panel title="Download rules data">
            <p class="mb-4 text-sm text-stone">
                Gets the newest items, spells and conditions from dnd5eapi.co. Everything together takes about 5 minutes.
                {{ edits ? `Your ${plural(edits, 'change')} in the compendium will be kept.` : '' }}
            </p>
            <div class="mb-5 grid grid-cols-2 gap-6">
                <fieldset :disabled="running">
                    <legend class="mb-2 text-xs font-semibold text-stone">What</legend>
                    <label v-for="d in props.datasets" :key="d" class="flex items-center gap-2 py-1 text-sm"><input v-model="datasets" type="checkbox" class="accent-gold" :value="d" /> {{ label(d) }}</label>
                </fieldset>
                <fieldset :disabled="running">
                    <legend class="mb-2 text-xs font-semibold text-stone">Rules</legend>
                    <label v-for="r in props.rulesets" :key="r" class="flex items-center gap-2 py-1 text-sm"><input v-model="rulesets" type="checkbox" class="accent-gold" :value="r" /> {{ r }}</label>
                </fieldset>
            </div>
            <button type="button" class="button is-main" :disabled="running || !datasets.length || !rulesets.length" @click="download">Download</button>
        </Panel>

        <Panel title="Reload races and classes" :order="1">
            <p class="mb-5 text-sm text-stone">
                Loads races, classes, subclasses, backgrounds and starting equipment from the files in the app. A release does this too. It takes a few seconds.
            </p>
            <button type="button" class="button" :disabled="running" @click="seed">Reload</button>
        </Panel>

        <Panel v-if="steps.length" title="Progress" class="lg:col-span-2">
            <div class="mb-4 h-2 overflow-hidden rounded-full bg-leather" role="progressbar" aria-label="Progress" :aria-valuenow="finished" :aria-valuemax="steps.length">
                <motion.div class="h-full rounded-full bg-gold" :initial="{ width: '0%' }" :animate="{ width: `${(finished / steps.length) * 100}%` }" :transition="{ type: 'spring', stiffness: 90, damping: 20 }" />
            </div>
            <ul class="divide-y divide-leather" aria-live="polite">
                <li v-for="s in steps" :key="s.name" class="py-2.5 text-sm">
                    <span class="flex items-center gap-3">
                        <component :is="icons[s.state]" class="text-lg" :class="colours[s.state]" aria-hidden="true" />
                        <span class="flex-1 font-semibold text-cream">{{ s.name }}</span>
                        <span class="text-xs text-stone">{{ label(s.state) }}{{ s.seconds ? ` · ${s.seconds} s` : '' }}</span>
                    </span>
                    <pre v-if="s.output" class="mt-2 ml-8 max-h-48 overflow-auto rounded bg-app-base p-3 text-xs whitespace-pre-wrap text-parchment">{{ s.output }}</pre>
                </li>
            </ul>
            <button v-if="running" type="button" class="button mt-4" :disabled="stopping" @click="stopping = true">{{ stopping ? 'Stopping after this one…' : 'Stop after this one' }}</button>
        </Panel>
    </div>
</template>
