import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { clearUserData, requestPersistentStorage } from '@/lib/db';
import {
    cacheOwner,
    clearUserCaches,
    ensureCacheOwner,
    forgetCacheOwner,
    warmOfflinePages,
} from '@/lib/pwa';
import { onSyncEvent, startSync, stopSync, syncState } from '@/lib/sync';
import { drafts } from '@/routes/orders';

/**
 * Menghubungkan sesi Inertia dengan sinkronisasi offline:
 * - pengguna login/berganti → mulai sinkron, panaskan halaman offline;
 * - navigasi Inertia gagal karena jaringan → muat penuh (service worker
 *   menyajikan halaman cache atau /offline.html);
 * - notifikasi toast untuk hasil pengiriman antrean di latar belakang.
 */

let currentUser: string | null = null;

function userKey(props: Record<string, unknown>): string | null {
    const auth = props.auth as { user?: { id?: string } | null } | undefined;

    return auth?.user?.id ?? null;
}

export function initializeSession(): void {
    router.on('navigate', (event) => {
        const page = event.detail.page;
        const userId = userKey(page.props);

        // Halaman login tanpa sesi = sesi sebelumnya berakhir tanpa tombol keluar (timeout,
        // akun dinonaktifkan, keluar di tab lain): bersihkan sisa datanya (ASVS V14.3.1).
        if (userId === null && page.component === 'auth/Login') {
            void purgeEndedSession();
        }

        if (userId === currentUser) {
            return;
        }

        currentUser = userId;

        if (userId !== null) {
            void ensureCacheOwner(userId).then(() => warmOfflinePages());
            void requestPersistentStorage();
            startSync(userId);
        } else {
            stopSync();
        }
    });

    initializeOfflineNavigation();
    initializeSyncToasts();
}

function initializeOfflineNavigation(): void {
    let lastVisit: { url: string; fullPage: boolean } | null = null;

    router.on('start', (event) => {
        const visit = event.detail.visit;

        lastVisit =
            visit.method === 'get' && !visit.prefetch
                ? {
                      url: visit.url.href,
                      fullPage:
                          visit.only.length === 0 && visit.except.length === 0,
                  }
                : null;
    });

    router.on('networkError', (event) => {
        event.preventDefault();

        if (lastVisit !== null && lastVisit.fullPage) {
            window.location.assign(lastVisit.url);

            return;
        }

        toast.error(
            'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.',
        );
    });
}

function initializeSyncToasts(): void {
    onSyncEvent((event) => {
        switch (event.type) {
            case 'sent': {
                if (event.interactive) {
                    return;
                }

                const { number, url, replayed } = event.result;
                const message =
                    replayed && event.draft.editedAfterAttempt
                        ? `PO ${number} sudah tercatat sebelumnya; perubahan terakhir di draf tidak ikut tersimpan. Periksa PO tersebut.`
                        : `PO ${number} berhasil terkirim.`;

                toast.success(message, {
                    action: {
                        label: 'Lihat',
                        onClick: () => router.visit(url),
                    },
                });

                return;
            }
            case 'invalid':
                if (!event.interactive) {
                    toast.error(`Draf PO perlu diperbaiki: ${event.message}`, {
                        action: {
                            label: 'Buka draf',
                            onClick: () => router.visit(drafts()),
                        },
                    });
                }

                return;
            case 'auth':
                toast.warning(
                    'Sesi Anda berakhir. Masuk kembali agar antrean PO dapat terkirim.',
                );
        }
    });
}

/** Sisa sesi yang berakhir: cache halaman/foto & referensi dihapus; draf belum terkirim tetap. */
async function purgeEndedSession(): Promise<void> {
    const previous = cacheOwner();

    if (previous === null) {
        return;
    }

    forgetCacheOwner();
    await clearUserCaches();
    await clearUserData(previous).catch(() => undefined);
}

/** Dipanggil sebelum logout: hentikan sinkron & hapus cache/data sesi di perangkat. */
export async function prepareLogout(): Promise<void> {
    const userId = syncState.userId;
    currentUser = null;
    stopSync();
    forgetCacheOwner();
    await clearUserCaches();

    if (userId !== null) {
        await clearUserData(userId).catch(() => undefined);
    }
}
