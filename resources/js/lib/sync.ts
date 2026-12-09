import { reactive } from 'vue';
import { ApiError, api } from '@/lib/api';
import {
    db,
    getMeta,
    invalidateCatalogIndex,
    isDatabaseAvailable,
    metaKeys,
    newId,
    pruneSentDrafts,
    setMeta,
} from '@/lib/db';
import type { Draft, DraftResult, StoredReference } from '@/lib/db';
import { rekeyLineErrors } from '@/lib/orderForm';
import {
    catalog as catalogRoute,
    reference as referenceRoute,
} from '@/routes/data';
import { store as storeOrder } from '@/routes/orders';
import type { CatalogProduct, OrderSummary, ReferenceData } from '@/types';

/**
 * Sinkronisasi perangkat ↔ server:
 * 1. Outbox: kirim PO yang diantre (idempoten lewat client_key) — prioritas utama.
 * 2. Data referensi (salesman, customer, kadar, warna sepuh) dengan ETag.
 * 3. Katalog produk: delta dengan kursor (updated_at, id).
 *
 * Pemicu: aplikasi dibuka, kembali online, tab aktif lagi, interval 60 detik, tombol manual.
 * Web Locks mencegah dua tab mengirim/menyinkron bersamaan.
 */

export const syncState = reactive({
    userId: null as string | null,
    online: typeof navigator === 'undefined' ? true : navigator.onLine,
    running: false,
    authRequired: false,
    lastSyncAt: null as number | null,
    lastError: null as string | null,
    catalogCount: null as number | null,
    catalogSyncedAt: null as number | null,
    referenceAt: null as number | null,
    storageAvailable: true,
});

/** interactive = dipicu tombol "Kirim" di form (form menampilkan hasilnya sendiri). */
export type SyncEvent =
    | { type: 'sent'; draft: Draft; result: DraftResult; interactive: boolean }
    | { type: 'invalid'; draft: Draft; message: string; interactive: boolean }
    | { type: 'auth'; message: string };

type SendOutcome =
    | { status: 'sent'; result: DraftResult }
    | { status: 'invalid'; message: string; errors: Record<string, string> }
    | { status: 'queued'; message: string; stop: boolean };

type CatalogPage = {
    data: CatalogProduct[];
    next_cursor: string | null;
    has_more: boolean;
    full: boolean;
    server_time: string;
};

type StoreResponse = {
    data: OrderSummary & { url: string };
    replayed: boolean;
};

const TICK_MS = 60_000;
const CATALOG_EVERY_MS = 5 * 60_000;
const REFERENCE_EVERY_MS = 15 * 60_000;
const STALE_SENDING_MS = 2 * 60_000;
const MAX_BACKOFF_MS = 30 * 60_000;

const listeners = new Set<(event: SyncEvent) => void>();
let listenersBound = false;
let timer: number | null = null;
let inFlight: Promise<void> | null = null;

export function onSyncEvent(listener: (event: SyncEvent) => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

function emit(event: SyncEvent): void {
    for (const listener of listeners) {
        listener(event);
    }
}

/* ------------------------------------------------------------------ */
/* Kunci antar-tab                                                     */
/* ------------------------------------------------------------------ */

const localLocks = new Map<string, Promise<unknown>>();

async function withLock<T>(
    name: string,
    wait: boolean,
    task: () => Promise<T>,
): Promise<T | undefined> {
    if (typeof navigator !== 'undefined' && navigator.locks?.request) {
        return navigator.locks.request(
            `salespo:${name}`,
            { ifAvailable: !wait },
            async (lock) => (lock ? task() : undefined),
        );
    }

    const previous = localLocks.get(name);

    if (previous !== undefined && !wait) {
        return undefined;
    }

    const run = (previous ?? Promise.resolve())
        .catch(() => undefined)
        .then(task);
    localLocks.set(name, run);

    try {
        return await run;
    } finally {
        if (localLocks.get(name) === run) {
            localLocks.delete(name);
        }
    }
}

/* ------------------------------------------------------------------ */
/* Siklus hidup                                                        */
/* ------------------------------------------------------------------ */

export function startSync(userId: string): void {
    const changed = syncState.userId !== userId;
    syncState.userId = userId;

    if (changed) {
        syncState.authRequired = false;
        syncState.lastError = null;
        void isDatabaseAvailable().then(async (ok) => {
            syncState.storageAvailable = ok;

            if (ok) {
                await pruneSentDrafts(userId);
                await refreshStatus();
            }
        });
    }

    bindListeners();
    void syncNow();
}

export function stopSync(): void {
    syncState.userId = null;
    syncState.authRequired = false;

    if (timer !== null) {
        window.clearInterval(timer);
        timer = null;
    }
}

function bindListeners(): void {
    if (timer === null) {
        timer = window.setInterval(() => void syncNow(), TICK_MS);
    }

    if (listenersBound) {
        return;
    }

    listenersBound = true;

    window.addEventListener('online', () => {
        syncState.online = true;
        void syncNow({ retryNow: true });
    });

    window.addEventListener('offline', () => {
        syncState.online = false;
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            void syncNow();
        }
    });
}

async function refreshStatus(): Promise<void> {
    syncState.catalogCount = await db.catalog.count();
    syncState.catalogSyncedAt =
        (await getMeta<number>(metaKeys.catalogSyncedAt)) ?? null;

    if (syncState.userId !== null) {
        const stored = await getMeta<StoredReference>(
            metaKeys.reference(syncState.userId),
        );
        syncState.referenceAt = stored?.fetchedAt ?? null;
    }
}

/* ------------------------------------------------------------------ */
/* Sinkronisasi penuh                                                  */
/* ------------------------------------------------------------------ */

export type SyncOptions = {
    /** Paksa unduh referensi & katalog walau belum jatuh tempo. */
    force?: boolean;
    /** Abaikan jeda backoff antrean (mis. saat kembali online / tombol manual). */
    retryNow?: boolean;
};

export function syncNow(options: SyncOptions = {}): Promise<void> {
    if (inFlight !== null) {
        return inFlight;
    }

    inFlight = runSync(options).finally(() => {
        inFlight = null;
    });

    return inFlight;
}

async function runSync(options: SyncOptions): Promise<void> {
    const userId = syncState.userId;

    if (userId === null || !(await isDatabaseAvailable())) {
        return;
    }

    if (!navigator.onLine) {
        syncState.online = false;

        return;
    }

    syncState.running = true;

    try {
        await withLock('outbox', false, () =>
            flushOutbox(userId, options.retryNow ?? options.force ?? false),
        );

        await withLock('data', false, async () => {
            const now = Date.now();

            if (
                options.force ||
                syncState.referenceAt === null ||
                now - syncState.referenceAt > REFERENCE_EVERY_MS
            ) {
                await syncReference(userId);
            }

            if (
                options.force ||
                syncState.catalogSyncedAt === null ||
                now - syncState.catalogSyncedAt > CATALOG_EVERY_MS
            ) {
                await syncCatalog();
            }
        });

        syncState.lastSyncAt = Date.now();
        syncState.lastError = null;
        syncState.online = true;
    } catch (error) {
        handleSyncError(error);
    } finally {
        syncState.running = false;
        await refreshStatus().catch(() => undefined);
    }
}

function handleSyncError(error: unknown): void {
    if (error instanceof ApiError) {
        if (error.isAuth) {
            markAuthRequired(error.message);
        } else if (error.isNetwork) {
            syncState.online = navigator.onLine;
        }

        syncState.lastError = error.message;

        return;
    }

    syncState.lastError = 'Sinkronisasi gagal. Coba lagi.';
    console.error(error);
}

function markAuthRequired(message: string): void {
    if (!syncState.authRequired) {
        syncState.authRequired = true;
        emit({ type: 'auth', message });
    }
}

/* ------------------------------------------------------------------ */
/* Data referensi                                                      */
/* ------------------------------------------------------------------ */

export async function syncReference(userId: string): Promise<StoredReference> {
    const key = metaKeys.reference(userId);
    const stored = await getMeta<StoredReference>(key);
    const response = await api<ReferenceData>(referenceRoute.url(), {
        headers:
            stored?.etag !== undefined && stored.etag !== null
                ? { 'If-None-Match': stored.etag }
                : {},
    });

    const next: StoredReference =
        response.status === 304 && stored !== undefined
            ? { ...stored, fetchedAt: Date.now() }
            : {
                  etag: response.headers.get('ETag'),
                  data: response.data,
                  fetchedAt: Date.now(),
              };

    await setMeta(key, next);
    syncState.referenceAt = next.fetchedAt;

    return next;
}

/** Data referensi dari perangkat; unduh bila belum ada dan sedang online. */
export async function loadReference(
    userId: string,
): Promise<StoredReference | undefined> {
    const stored = await getMeta<StoredReference>(metaKeys.reference(userId));

    if (stored !== undefined || !navigator.onLine) {
        return stored;
    }

    try {
        return await syncReference(userId);
    } catch (error) {
        handleSyncError(error);

        return undefined;
    }
}

/* ------------------------------------------------------------------ */
/* Katalog produk                                                      */
/* ------------------------------------------------------------------ */

export async function syncCatalog(): Promise<void> {
    let cursor = (await getMeta<string | null>(metaKeys.catalogCursor)) ?? null;
    let resets = 0;

    for (let page = 0; page < 500; page++) {
        let response;

        try {
            response = await api<CatalogPage>(
                catalogRoute.url(cursor !== null ? { query: { cursor } } : {}),
                { timeout: 60_000 },
            );
        } catch (error) {
            // Kursor tidak valid (mis. format berubah) → unduh ulang dari awal sekali.
            if (
                error instanceof ApiError &&
                error.status === 422 &&
                cursor !== null &&
                resets === 0
            ) {
                resets++;
                cursor = null;
                await setMeta(metaKeys.catalogCursor, null);

                continue;
            }

            throw error;
        }

        const {
            data,
            next_cursor: nextCursor,
            has_more: hasMore,
            full,
        } = response.data;
        const startFresh = full && cursor === null;

        await db.transaction('rw', db.catalog, db.meta, async () => {
            if (startFresh) {
                await db.catalog.clear();
            }

            const active = data.filter((item) => item.is_active);
            const inactive = data
                .filter((item) => !item.is_active)
                .map((item) => item.key);

            if (active.length > 0) {
                await db.catalog.bulkPut(active);
            }

            if (inactive.length > 0) {
                await db.catalog.bulkDelete(inactive);
            }

            await setMeta(metaKeys.catalogCursor, nextCursor);
            await setMeta(metaKeys.catalogSyncedAt, Date.now());
        });

        if (data.length > 0 || startFresh) {
            invalidateCatalogIndex();
        }

        cursor = nextCursor;

        if (!hasMore) {
            break;
        }
    }

    syncState.catalogSyncedAt = Date.now();
    syncState.catalogCount = await db.catalog.count();
}

/** Hapus katalog lokal lalu unduh ulang penuh (tombol "Unduh ulang katalog"). */
export async function resetCatalog(): Promise<void> {
    await withLock('data', true, async () => {
        await db.transaction('rw', db.catalog, db.meta, async () => {
            await db.catalog.clear();
            await setMeta(metaKeys.catalogCursor, null);
        });
        invalidateCatalogIndex();
        await syncCatalog();
    });
    await refreshStatus();
}

/* ------------------------------------------------------------------ */
/* Outbox PO                                                           */
/* ------------------------------------------------------------------ */

async function flushOutbox(userId: string, retryNow: boolean): Promise<void> {
    const now = Date.now();
    const drafts = await db.drafts
        .where('[userId+status]')
        .anyOf([
            [userId, 'queued'],
            [userId, 'sending'],
        ])
        .toArray();

    drafts.sort((a, b) => (a.queuedAt ?? 0) - (b.queuedAt ?? 0));

    for (const draft of drafts) {
        // "sending" yang macet (tab tertutup saat mengirim) dicoba ulang.
        if (
            draft.status === 'sending' &&
            now - draft.updatedAt < STALE_SENDING_MS
        ) {
            continue;
        }

        if (
            !retryNow &&
            draft.nextAttemptAt !== null &&
            draft.nextAttemptAt > now
        ) {
            continue;
        }

        const outcome = await sendDraft(draft);

        if (outcome.status === 'queued' && outcome.stop) {
            break;
        }
    }
}

function backoff(attempts: number, retryAfter: number | null): number {
    if (retryAfter !== null) {
        return retryAfter * 1000;
    }

    return Math.min(MAX_BACKOFF_MS, 15_000 * 2 ** Math.min(attempts - 1, 8));
}

async function sendDraft(
    draft: Draft,
    interactive = false,
): Promise<SendOutcome> {
    await db.drafts.update(draft.id, {
        status: 'sending',
        updatedAt: Date.now(),
    });

    try {
        const response = await api<StoreResponse>(storeOrder.url(), {
            method: 'POST',
            body: draft.payload,
            timeout: 30_000,
        });

        const result: DraftResult = {
            ulid: response.data.data.ulid,
            number: response.data.data.number,
            url: response.data.data.url,
            replayed: response.data.replayed,
        };

        await db.drafts.update(draft.id, {
            status: 'sent',
            result,
            lastError: null,
            fieldErrors: null,
            nextAttemptAt: null,
            updatedAt: Date.now(),
        });

        syncState.authRequired = false;
        emit({ type: 'sent', draft, result, interactive });

        return { status: 'sent', result };
    } catch (error) {
        const apiError =
            error instanceof ApiError
                ? error
                : new ApiError(0, 'Pengiriman gagal. Akan dicoba lagi.');

        if (apiError.isAuth) {
            await db.drafts.update(draft.id, {
                status: 'queued',
                lastError: apiError.message,
                updatedAt: Date.now(),
            });
            markAuthRequired(apiError.message);

            return { status: 'queued', message: apiError.message, stop: true };
        }

        if (apiError.isTransient) {
            const attempts = draft.attempts + 1;

            await db.drafts.update(draft.id, {
                status: 'queued',
                attempts,
                nextAttemptAt:
                    Date.now() + backoff(attempts, apiError.retryAfter),
                lastError: apiError.message,
                updatedAt: Date.now(),
            });

            return {
                status: 'queued',
                message: apiError.message,
                stop: apiError.isNetwork || apiError.status === 429,
            };
        }

        // 4xx lain (validasi, izin, konflik kunci) → PO pasti belum dibuat; perlu tindakan pengguna.
        const message =
            apiError.status === 409
                ? 'Kunci dokumen bentrok dengan PO lain. Draf diberi kunci baru — periksa lalu kirim ulang.'
                : apiError.message;

        await db.drafts.update(draft.id, {
            status: 'invalid',
            lastError: message,
            fieldErrors: rekeyLineErrors(apiError.errors, draft.payload.lines),
            nextAttemptAt: null,
            updatedAt: Date.now(),
            ...(apiError.status === 409
                ? { payload: { ...draft.payload, client_key: newId() } }
                : {}),
        });

        emit({ type: 'invalid', draft, message, interactive });

        return {
            status: 'invalid',
            message,
            errors: rekeyLineErrors(apiError.errors, draft.payload.lines),
        };
    }
}

/**
 * Antrekan satu draf lalu langsung coba kirim (dipakai tombol "Kirim PO").
 * Hasil dikembalikan agar form bisa menampilkan galat/arah berikutnya.
 */
export async function submitDraft(id: string): Promise<SendOutcome> {
    const draft = await db.drafts.get(id);

    if (draft === undefined) {
        return {
            status: 'invalid',
            message: 'Draf tidak ditemukan di perangkat ini.',
            errors: {},
        };
    }

    const queued: Draft = {
        ...draft,
        status: 'queued',
        queuedAt: draft.queuedAt ?? Date.now(),
        nextAttemptAt: null,
        lastError: null,
        fieldErrors: null,
        updatedAt: Date.now(),
    };

    await db.drafts.put(queued);

    if (!navigator.onLine) {
        return {
            status: 'queued',
            message:
                'Perangkat sedang offline. PO disimpan di antrean dan dikirim otomatis saat online.',
            stop: true,
        };
    }

    const outcome = await withLock('outbox', true, async () => {
        const current = await db.drafts.get(id);

        if (current === undefined) {
            return undefined;
        }

        // Tab lain mungkin sudah mengirimnya selagi menunggu kunci.
        if (current.status === 'sent' && current.result !== null) {
            return { status: 'sent', result: current.result } as SendOutcome;
        }

        return sendDraft(current, true);
    });

    return (
        outcome ?? {
            status: 'queued',
            message: 'PO disimpan di antrean dan akan dikirim otomatis.',
            stop: false,
        }
    );
}

/** Kembalikan draf yang ditolak/antre ke status draf agar bisa diubah. */
export async function unqueueDraft(id: string): Promise<boolean> {
    return withLock('outbox', true, async () => {
        const draft = await db.drafts.get(id);

        // Draf yang pernah dicoba kirim dengan hasil tak pasti tidak boleh diubah
        // (server mungkin sudah menyimpannya; tunggu sampai terkonfirmasi).
        if (
            draft === undefined ||
            draft.status === 'sending' ||
            draft.status === 'sent' ||
            (draft.status === 'queued' && draft.attempts > 0)
        ) {
            return false;
        }

        await db.drafts.update(id, {
            status: 'draft',
            queuedAt: null,
            nextAttemptAt: null,
            updatedAt: Date.now(),
        });

        return true;
    }).then((value) => value ?? false);
}
