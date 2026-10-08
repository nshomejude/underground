import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            // Design system: fonts are self-hosted via @fontsource-variable
            // (imported by resources/css/fx/base.css), no external font CDN.
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/fx/base.css',
                'resources/css/fx/shell.css',
                'resources/css/fx/documents.css',
                'resources/css/fx/pages.css',
                'resources/css/fx/home.css',
                'resources/css/fx/portal.css',
                'resources/css/fx/admin.css',
                'resources/css/fx/directory.css',
                'resources/css/fx/card.css',
            // Design system: fonts are self-hosted via @fontsource-variable
            // (imported by resources/css/fx/base.css), no external font CDN.
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/fx/base.css',
                'resources/css/fx/shell.css',
                'resources/css/fx/documents.css',
                'resources/css/fx/pages.css',
                'resources/css/fx/home.css',
                'resources/css/fx/portal.css',
                'resources/css/fx/admin.css',
                'resources/css/fx/directory.css',
                'resources/css/fx/card.css',
                'resources/css/fx/programmes.css',
                'resources/css/fx/adhesion.css',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
