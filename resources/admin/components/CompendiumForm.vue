<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/Badge.vue';
import { compendiumFields } from '@/lib/compendiumFields';
import { routes } from '@/lib/routes';
import type { CompendiumRow, CompendiumType, FieldValue } from '@/lib/types';

// Edit, undo and delete one row of the global compendium.
const props = defineProps<{ type: CompendiumType; row: CompendiumRow }>();
const emit = defineEmits<{ done: [] }>();

// Only fields this row has: a rope has no damage.
const fields = computed(() => compendiumFields[props.type].filter((f) => f.key in props.row.values));
const form = useForm<Record<string, FieldValue>>({ ...props.row.values });
const errors = computed(() => form.errors as Record<string, string | undefined>);

const url = routes.compendiumRow(props.type, props.row.id);
const stay = { preserveScroll: true, preserveState: true } as const;

const save = () => form.patch(url, { ...stay, onSuccess: () => emit('done') });

const busy = ref(false);
const asking = ref(false); // "are you sure?"
const problem = ref('');
const visit = { ...stay, onStart: () => (busy.value = true), onFinish: () => (busy.value = false), onSuccess: () => emit('done') };
const undo = () => router.post(`${url}/reset`, {}, visit);
const remove = () => router.delete(url, {
    ...visit,
    onError: (e) => {
        problem.value = e.delete ?? 'That did not work.';
        asking.value = false;
    },
});

const show = (value: FieldValue | undefined) => (value === null || value === '' ? 'empty' : typeof value === 'boolean' ? (value ? 'yes' : 'no') : value);
const set = (key: string, value: string) => (form[key] = value === '' ? null : value);
</script>

<template>
    <div class="mb-4 flex flex-wrap items-center gap-1.5 text-xs text-stone">
        <Badge>{{ row.ruleset }} rules</Badge>
        <Badge v-if="row.is_edited" tone="blue">Edited{{ row.edited_by ? ` by ${row.edited_by}` : '' }}</Badge>
        <span v-if="row.source">{{ row.source }}</span>
    </div>
    <p class="mb-5 text-sm text-stone">A change counts for every campaign, except one that made its own version.</p>

    <form class="grid grid-cols-2 items-start gap-4" @submit.prevent="save">
        <div v-for="f in fields" :key="f.key" :class="f.half ? '' : 'col-span-2'">
            <label v-if="f.input === 'check'" class="flex items-center gap-2 text-sm">
                <input type="checkbox" class="accent-gold" :checked="!!form[f.key]" @change="form[f.key] = ($event.target as HTMLInputElement).checked" /> {{ f.label }}
            </label>
            <label v-else class="block text-sm">
                <span class="mb-1 block text-stone">{{ f.label }}<span v-if="f.hint" class="text-xs"> ({{ f.hint }})</span></span>
                <select v-if="f.input === 'select'" class="field w-full" :value="form[f.key] ?? ''" :aria-invalid="!!errors[f.key]" @change="set(f.key, ($event.target as HTMLSelectElement).value)">
                    <option v-if="f.empty" value="">{{ f.empty }}</option>
                    <option v-for="o in f.options" :key="o.value" :value="o.value">{{ o.label }}</option>
                </select>
                <textarea v-else-if="f.input === 'long'" class="field w-full" rows="8" :value="String(form[f.key] ?? '')" :aria-invalid="!!errors[f.key]" @input="set(f.key, ($event.target as HTMLTextAreaElement).value)" />
                <input v-else class="field w-full" :type="f.input" :step="f.key === 'weight' ? '0.01' : undefined" :value="form[f.key] ?? ''" :aria-invalid="!!errors[f.key]" @input="set(f.key, ($event.target as HTMLInputElement).value)" />
            </label>
            <p v-if="errors[f.key]" role="alert" class="mt-1 text-xs text-[#ff9d92]">{{ errors[f.key] }}</p>
            <p v-if="f.key in row.original && f.input !== 'long'" class="mt-1 text-xs text-blue">Was: {{ show(row.original[f.key]) }}</p>
            <p v-else-if="f.key in row.original" class="mt-1 text-xs text-blue">This text was changed.</p>
        </div>

        <div class="col-span-2 flex flex-wrap gap-3 border-t border-gold/30 pt-5">
            <button type="submit" class="button is-main" :disabled="form.processing || busy || !form.isDirty">{{ form.processing ? 'Saving…' : 'Save' }}</button>
            <button v-if="row.is_edited" type="button" class="button" :disabled="busy" @click="undo">Undo all changes</button>
            <button v-if="!asking" type="button" class="button is-danger ml-auto" :disabled="busy" @click="asking = true; problem = ''">Delete</button>
        </div>
        <p v-if="problem" role="alert" class="col-span-2 text-sm text-[#ff9d92]">{{ problem }}</p>
        <div v-if="asking" class="col-span-2 rounded-lg border border-[#a8372e] bg-red/10 p-4 text-sm">
            <p class="mb-3">Delete {{ row.name }} ({{ row.ruleset }}) for every campaign?</p>
            <div class="flex gap-3">
                <button type="button" class="button is-danger" :disabled="busy" @click="remove">Yes, delete it</button>
                <button type="button" class="button" :disabled="busy" @click="asking = false">Keep it</button>
            </div>
        </div>
    </form>
</template>
