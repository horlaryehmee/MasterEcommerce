import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath } from 'node:url';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.jsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: [
            // The product photo tool. transformers.js' default web entry pairs with whatever
            // onnxruntime-common npm hoists (a mismatched version breaks every model run);
            // its self-contained build carries the exact runtime it was made for.
            {
                find: /^@huggingface\/transformers$/,
                replacement: fileURLToPath(new URL('./node_modules/@huggingface/transformers/dist/transformers.js', import.meta.url)),
            },
        ],
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
