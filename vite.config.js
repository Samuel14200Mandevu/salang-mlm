import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/cashier.js',
                'resources/js/charts.js',
            ],
            refresh: true,
        }),
    ],
    build: {
        // Garde @media (max-width: …) : les anciens Chrome/WebView Android ignorent (width<=…).
        target: ['chrome88', 'edge88', 'firefox88', 'safari14'],
        cssTarget: ['chrome88', 'edge88', 'firefox88', 'safari14'],
    },
    server: {
        host: '0.0.0.0',
        port: 5173,
        cors: true,
        hmr: {
            host: process.env.VITE_HMR_HOST || 'localhost',
        },
    },
});
