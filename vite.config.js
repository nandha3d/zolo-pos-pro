import path from 'node:path';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/react.css',
                'resources/css/pos.css',
                'resources/js/app.ts',
                'resources/js/inertia.tsx',
                'resources/js/pos.ts',
                'resources/js/kitchen.ts',
                'resources/js/bar.ts',
                'resources/js/waiter.ts',
                'resources/js/customer-display.ts',
                'resources/js/online-order.ts',
                'resources/js/admin.ts',
                'resources/js/table-designer.ts',
                'resources/js/platform.ts',
                'resources/js/saas-ui.ts',
            ],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': path.resolve(process.cwd(), 'resources/js'),
        },
    },
    build: {
        sourcemap: false,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
