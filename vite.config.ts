import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { VitePWA } from 'vite-plugin-pwa';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
        // Service worker: sumber resources/sw/sw.ts → public/sw.js (scope "/").
        // Manifest statis di public/manifest.webmanifest; registrasi manual (resources/js/lib/pwa.ts).
        VitePWA({
            strategies: 'injectManifest',
            srcDir: 'resources/sw',
            filename: 'sw.ts',
            outDir: 'public',
            base: '/',
            scope: '/',
            buildBase: '/',
            registerType: 'prompt',
            injectRegister: false,
            manifest: false,
            includeManifestIcons: false,
            injectManifest: {
                // globDirectory = outDir (public); URL precache menjadi /build/assets/…
                globPatterns: [
                    'build/assets/**/*.{js,css,woff2}',
                    'offline.html',
                    'manifest.webmanifest',
                    'favicon.svg',
                    'icons/*.png',
                ],
                dontCacheBustURLsMatching: /^build\/assets\//,
                maximumFileSizeToCacheInBytes: 3 * 1024 * 1024,
            },
            devOptions: {
                enabled: false,
            },
        }),
    ]),
    server: {
        // Nama host (bukan alamat IP) agar public/hot berisi http://localhost:5173. Tanpa ini,
        // Vite di Windows menulis http://[::1]:5173, dan alamat IPv6 tidak sah di CSP, sehingga
        // CSS, font, dan HMR diblokir browser.
        host: 'localhost',
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            // Dokumen sumber dari user & catatan riset mentah: jangan diformat ulang.
            'Doc/**',
            'research_notes/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
