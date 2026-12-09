import path from 'node:path';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

/**
 * Khusus playground. `@` adalah shadcn/ui dan helper milik playground; `@lir-kit` adalah source React asli kit di
 * resources/js, jadi yang diubah di sana langsung terlihat (dengan hot reload).
 */
export default defineConfig({
    plugins: [
        laravel({
            input: ['workbench/resources/css/app.css', 'workbench/resources/js/app.tsx'],
            refresh: true,
            // Playground punya folder public sendiri (lihat WorkbenchServiceProvider dan 'sync' di testbench.yaml).
            publicDirectory: 'workbench/public',
            hotFile: 'workbench/public/hot',
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        // Urutan penting: alias spesifik sebelum '@'. Berkas starter (stubs/starter) adalah yang didapat proyek dari
        // `vendor:publish --tag=lir-kit-starter`, jadi playground menjalankannya apa adanya.
        alias: [
            { find: '@lir-kit', replacement: path.resolve(__dirname, 'resources/js') },
            { find: '@/lir-kit', replacement: path.resolve(__dirname, 'resources/js') },
            { find: '@/config', replacement: path.resolve(__dirname, 'stubs/starter/js/config') },
            { find: '@/layouts', replacement: path.resolve(__dirname, 'stubs/starter/js/layouts') },
            { find: '@', replacement: path.resolve(__dirname, 'workbench/resources/js') },
        ],
    },
    server: {
        watch: { ignored: ['**/vendor/**', '**/tests/**'] },
    },
});
