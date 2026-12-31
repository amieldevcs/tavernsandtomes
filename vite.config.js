import { fileURLToPath, URL } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import Icons from 'unplugin-icons/vite';
import { defineConfig } from 'vite';

// Builds the admin panel (/dev_admin). The app for the players is its own repo.
export default defineConfig({
    plugins: [
        laravel({ input: 'resources/admin/app.ts', refresh: true }),
        // Asset paths in templates are left to Laravel, which knows the right address.
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
        Icons({ compiler: 'vue3' }),
    ],
    resolve: {
        alias: { '@': fileURLToPath(new URL('./resources/admin', import.meta.url)) },
    },
});
