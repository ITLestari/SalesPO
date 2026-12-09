import { reactive } from 'vue';
import { Workbox } from 'workbox-window';

/**
 * Registrasi service worker + prompt pembaruan (registerType "prompt").
 *
 * - Versi baru menunggu (waiting) sampai pengguna menekan "Muat ulang" → SKIP_WAITING → reload.
 * - Halaman offline (dashboard, buat PO, draf) dipanaskan setelah login.
 * - Cache halaman & foto dibersihkan saat logout / ganti pengguna (data minimisasi).
 */

export const pwaState = reactive({
    supported: false,
    registered: false,
    needRefresh: false,
});

const PAGES_CACHE = 'salespo-pages-v1';
const PHOTOS_CACHE = 'salespo-photos-v1';
const UPDATE_CHECK_MS = 60 * 60 * 1000;

let workbox: Workbox | null = null;

export function registerServiceWorker(): void {
    if (
        typeof window === 'undefined' ||
        !('serviceWorker' in navigator) ||
        import.meta.env.DEV
    ) {
        return;
    }

    pwaState.supported = true;
    workbox = new Workbox('/sw.js', { scope: '/' });

    workbox.addEventListener('waiting', () => {
        pwaState.needRefresh = true;
    });

    workbox.addEventListener('controlling', (event) => {
        // Hanya muat ulang untuk pembaruan, bukan instalasi pertama.
        if (event.isUpdate) {
            window.location.reload();
        }
    });

    void workbox
        .register()
        .then((registration) => {
            pwaState.registered = registration !== undefined;

            if (registration !== undefined) {
                window.setInterval(() => {
                    if (navigator.onLine) {
                        void registration.update();
                    }
                }, UPDATE_CHECK_MS);
            }
        })
        .catch(() => {
            pwaState.registered = false;
        });
}

/** Terapkan versi baru (dipanggil dari prompt "Versi baru tersedia"). */
export function applyUpdate(): void {
    if (workbox === null) {
        window.location.reload();

        return;
    }

    workbox.messageSkipWaiting();
}

async function postToServiceWorker(message: { type: string }): Promise<void> {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    const registration = await navigator.serviceWorker.getRegistration('/');
    const target = registration?.active ?? navigator.serviceWorker.controller;
    target?.postMessage(message);
}

/**
 * Simpan halaman offline (dashboard, buat PO, draf) ke cache service worker.
 * Navigasi Inertia memakai fetch (bukan navigasi dokumen), jadi halaman harus
 * diunduh eksplisit oleh service worker agar bisa dibuka saat offline.
 */
export function warmOfflinePages(): void {
    if (
        !pwaState.supported ||
        !navigator.onLine ||
        !('serviceWorker' in navigator)
    ) {
        return;
    }

    // `ready` menunggu sampai service worker aktif (instalasi pertama).
    void navigator.serviceWorker.ready.then((registration) => {
        registration.active?.postMessage({ type: 'WARM_PAGES' });
    });
}

/** Hapus cache halaman & foto (berisi data sesi pengguna). */
export async function clearUserCaches(): Promise<void> {
    if (typeof caches !== 'undefined') {
        await Promise.all([
            caches.delete(PAGES_CACHE),
            caches.delete(PHOTOS_CACHE),
        ]).catch(() => undefined);
    }

    await postToServiceWorker({ type: 'CLEAR_USER_CACHES' }).catch(
        () => undefined,
    );
}

const LAST_USER_KEY = 'salespo:lastUser';

/** ULID pengguna terakhir yang login di perangkat ini (pemilik cache halaman), bila ada. */
export function cacheOwner(): string | null {
    try {
        return window.localStorage.getItem(LAST_USER_KEY);
    } catch {
        return null;
    }
}

/** Ganti pengguna di perangkat yang sama → buang cache halaman pengguna sebelumnya. */
export async function ensureCacheOwner(userId: string): Promise<void> {
    let previous: string | null = null;

    try {
        previous = window.localStorage.getItem(LAST_USER_KEY);
        window.localStorage.setItem(LAST_USER_KEY, userId);
    } catch {
        return;
    }

    if (previous !== null && previous !== userId) {
        await clearUserCaches();
    }
}

export function forgetCacheOwner(): void {
    try {
        window.localStorage.removeItem(LAST_USER_KEY);
    } catch {
        // abaikan (mode privat)
    }
}
