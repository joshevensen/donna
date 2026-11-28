import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.tsx'],
            refresh: true,
        }),
        react(),
    ],
    build: {
        // One bundle on purpose: a second chunk that fails to load on a patchy phone connection
        // would blank the app. It passed Vite's 500 kB note when the viewer gained GFM tables.
        chunkSizeWarningLimit: 700,
    },
});
