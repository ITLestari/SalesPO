/// <reference lib="webworker" />

/**
 * Service worker SalesPO (dibangun vite-plugin-pwa mode injectManifest → public/sw.js, scope "/").
 *
 * - Aset build (JS/CSS/font) di-precache → aplikasi bisa dibuka offline.
 * - Halaman offline (allowlist): /dashboard, /orders/create, /orders/drafts → NetworkFirst.
 *   Halaman lain tidak di-cache (minimisasi data); saat offline tampil /offline.html.
 * - Foto produk → CacheFirst (URL ber-versi ?v=), kedaluwarsa 30 hari.
 * - Respons redirect / non-200 / non-HTML tidak pernah disimpan.
 * - Request API/Inertia (fetch ber-header X-Inertia) tidak disentuh: selalu ke jaringan.
 * - Pesan dari halaman: SKIP_WAITING, WARM_PAGES, CLEAR_USER_CACHES.
 */

import { CacheableResponsePlugin } from 'workbox-cacheable-response';
import { clientsClaim } from 'workbox-core';
import type { WorkboxPlugin } from 'workbox-core';
import { ExpirationPlugin } from 'workbox-expiration';
import {
    cleanupOutdatedCaches,
    matchPrecache,
    precacheAndRoute,
} from 'workbox-precaching';
import { registerRoute, setCatchHandler } from 'workbox-routing';
import { CacheFirst, NetworkFirst, NetworkOnly } from 'workbox-strategies';

declare let self: ServiceWorkerGlobalScope;

const PAGES_CACHE = 'salespo-pages-v1';
const PHOTOS_CACHE = 'salespo-photos-v1';
const OFFLINE_URL = '/offline.html';
const OFFLINE_PAGES = ['/dashboard', '/orders/create', '/orders/drafts'];

precacheAndRoute(self.__WB_MANIFEST);
cleanupOutdatedCaches();
clientsClaim();

function isHtml(response: Response): boolean {
    return (response.headers.get('Content-Type') ?? '').includes('text/html');
}

function pageKey(url: string): string {
    const parsed = new URL(url);

    return parsed.origin + parsed.pathname;
}

/** Hanya simpan halaman HTML 200 yang bukan hasil redirect (mis. ke /login). */
const htmlOnly: WorkboxPlugin = {
    cacheWillUpdate: async ({ response }) =>
        response.status === 200 && !response.redirected && isHtml(response)
            ? response
            : null,
};

/** Kunci cache tanpa query string (?draft=… tetap memakai halaman yang sama). */
const stripSearch: WorkboxPlugin = {
    cacheKeyWillBeUsed: async ({ request }) => pageKey(request.url),
};

const pageStrategy = new NetworkFirst({
    cacheName: PAGES_CACHE,
    networkTimeoutSeconds: 6,
    plugins: [
        new CacheableResponsePlugin({ statuses: [200] }),
        htmlOnly,
        stripSearch,
    ],
});

registerRoute(
    ({ request, url }) =>
        request.mode === 'navigate' &&
        url.origin === self.location.origin &&
        OFFLINE_PAGES.includes(url.pathname),
    pageStrategy,
);

registerRoute(({ request }) => request.mode === 'navigate', new NetworkOnly());

registerRoute(
    ({ request, url }) =>
        request.destination === 'image' &&
        url.origin === self.location.origin &&
        url.pathname.startsWith('/product-photos/'),
    new CacheFirst({
        cacheName: PHOTOS_CACHE,
        plugins: [
            new CacheableResponsePlugin({ statuses: [200] }),
            new ExpirationPlugin({
                maxEntries: 600,
                maxAgeSeconds: 60 * 60 * 24 * 30,
                purgeOnQuotaError: true,
            }),
        ],
    }),
);

setCatchHandler(async ({ request }) => {
    if (request.mode === 'navigate') {
        return (await matchPrecache(OFFLINE_URL)) ?? Response.error();
    }

    return Response.error();
});

/** Unduh halaman allowlist ke cache agar bisa dibuka offline walau belum pernah dikunjungi. */
async function warmPages(): Promise<void> {
    const cache = await caches.open(PAGES_CACHE);

    await Promise.all(
        OFFLINE_PAGES.map(async (path) => {
            try {
                const url = new URL(path, self.location.origin).href;
                const response = await fetch(url, {
                    credentials: 'same-origin',
                    headers: { Accept: 'text/html' },
                });

                if (
                    response.status === 200 &&
                    !response.redirected &&
                    isHtml(response)
                ) {
                    await cache.put(pageKey(url), response);
                }
            } catch {
                // Offline / gagal: biarkan, dicoba lagi saat aplikasi dibuka berikutnya.
            }
        }),
    );
}

async function clearUserCaches(): Promise<void> {
    await Promise.all([
        caches.delete(PAGES_CACHE),
        caches.delete(PHOTOS_CACHE),
    ]);
}

self.addEventListener('message', (event: ExtendableMessageEvent) => {
    if (event.origin !== '' && event.origin !== self.location.origin) {
        return;
    }

    const type = (event.data as { type?: string } | null)?.type;

    switch (type) {
        case 'SKIP_WAITING':
            void self.skipWaiting();
            break;
        case 'WARM_PAGES':
            event.waitUntil(warmPages());
            break;
        case 'CLEAR_USER_CACHES':
            event.waitUntil(clearUserCaches());
            break;
    }
});

// Versi baru aktif → halaman lama (merujuk aset lama) dibuang; aplikasi memanaskan ulang.
self.addEventListener('activate', (event) => {
    event.waitUntil(caches.delete(PAGES_CACHE));
});
