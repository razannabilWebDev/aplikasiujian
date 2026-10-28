import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            // `room.js` entry terpisah supaya logika ruang ujian tidak
            // ikut diunduh oleh dashboard Admin/Guru yang tidak pernah
            // membuka ruang ujian.
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/exam/room.js',
                'resources/js/exam/locked.js',
                'resources/js/questions/form.js',
                'resources/js/questions/index.js',
                'resources/js/questions/import.js',
                'resources/js/exams/form.js',
                'resources/js/users/form.js',
                'resources/js/users/import.js',
            ],
            refresh: true,
            fonts: [
                // DESIGN_SYSTEM.md v1.0.0 — typography: Inter (display/h1/body/label)
                bunny('Inter', {
                    weights: [400, 500, 600, 700],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
