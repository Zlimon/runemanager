import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { sentryVitePlugin } from '@sentry/vite-plugin';

// With an auth token (the site's .env on the server) the build uploads hidden source maps to Sentry
// and then removes them, so they are never served. Local and CI builds skip this.
const sentry = loadEnv('', process.cwd(), 'SENTRY_');
const uploadSourceMaps = Boolean(sentry.SENTRY_AUTH_TOKEN);

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
        uploadSourceMaps && sentryVitePlugin({
            org: sentry.SENTRY_ORG,
            project: sentry.SENTRY_PROJECT,
            authToken: sentry.SENTRY_AUTH_TOKEN,
            telemetry: false,
        }),
    ],
    server: {
        https: false,
    },
});
