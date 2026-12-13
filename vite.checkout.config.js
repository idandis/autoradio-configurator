import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { resolve } from 'node:path';

export default defineConfig({
    publicDir: false,
    resolve: { alias: { '@': resolve('resources/js') } },
    plugins: [
        tailwindcss(),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
    ],
    build: {
        outDir: 'resources/offer-checkout',
        emptyOutDir: false,
        cssCodeSplit: false,
        rollupOptions: {
            input: 'resources/js/offer-checkout.js',
            output: { entryFileNames: 'checkout.js', assetFileNames: 'checkout.[ext]', codeSplitting: false },
        },
    },
});
