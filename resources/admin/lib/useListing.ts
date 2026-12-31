import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, ref, watch } from 'vue';
import type { Filters } from '@/lib/types';

/**
 * Search, filters, sorting and pages of a list. Everything goes into the URL, and Laravel answers with
 * the new rows; the page itself stays, so the search box keeps its focus.
 */
export function useListing(current: () => Filters) {
    const filters = reactive<Filters>({ ...current() });
    const loading = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;

    function load(changes: Record<string, string> = {}, page = 1) {
        clearTimeout(timer);
        timer = undefined;
        Object.assign(filters, changes);

        const query: Record<string, string | number> = {};
        for (const [key, value] of Object.entries(filters)) if (value) query[key] = value;
        if (page > 1) query.page = page;

        router.get(window.location.pathname, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        });
    }

    // Wait until somebody stops typing, instead of asking the server for every letter.
    function search(text: string) {
        filters.search = text;
        clearTimeout(timer);
        timer = setTimeout(load, 300);
    }

    // Starts with what you usually look for: A to Z for names, the most or newest for the rest. The same
    // column again turns the order around.
    function sort(column: string) {
        const first = /name|email|title/.test(column) ? 'asc' : 'desc';
        const turned = filters.direction === 'asc' ? 'desc' : 'asc';
        load({ sort: column, direction: filters.sort === column ? turned : first });
    }

    // Back and forward change the URL without us. Not while typing: an older answer would undo letters.
    watch(current, (now) => timer === undefined && Object.assign(filters, now));
    onBeforeUnmount(() => clearTimeout(timer));

    return { filters, loading, load, search, sort };
}
