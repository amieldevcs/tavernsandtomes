import './app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h, type DefineComponent } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';

// Every page is its own file, downloaded when it is first opened.
const pages = import.meta.glob<{ default: DefineComponent }>('./pages/**/*.vue');

createInertiaApp({
    title: (title) => (title ? `${title} · T&T Admin` : 'T&T Admin'),
    resolve: async (name) => {
        const load = pages[`./pages/${name}.vue`];
        if (!load) throw new Error(`There is no admin page called ${name}`);
        const page = (await load()).default;
        // A layout set here stays on screen between pages, so the sidebar can animate from one link
        // to the next instead of being drawn again.
        if (name !== 'Login') page.layout = AdminLayout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress: { color: '#CA9011' },
});
