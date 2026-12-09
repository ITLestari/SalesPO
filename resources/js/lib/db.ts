import { Dexie } from 'dexie';
import type { EntityTable } from 'dexie';
import { normalizeSearch } from '@/lib/format';
import type { CatalogProduct, OrderPayload, ReferenceData } from '@/types';

/**
 * Penyimpanan lokal perangkat (IndexedDB) untuk mode offline.
 *
 * Isi dibatasi seperlunya (minimisasi data, lihat ADR offline):
 * - drafts  : draf & antrean PO milik pengguna (dipisah per ULID pengguna).
 * - catalog : kartu produk aktif (data master, bukan data pribadi).
 * - meta    : kursor sinkron katalog & data referensi per pengguna (dihapus saat logout).
 */

export type DraftStatus =
    | 'draft' // sedang diisi, belum dikirim
    | 'queued' // menunggu dikirim (otomatis saat online)
    | 'sending' // sedang dikirim
    | 'invalid' // ditolak server (validasi/izin) — perlu diperbaiki pengguna
    | 'sent'; // tersimpan di server

export type DraftResult = {
    ulid: string;
    number: string;
    url: string;
    replayed: boolean;
};

export type Draft = {
    id: string;
    userId: string;
    status: DraftStatus;
    payload: OrderPayload & { client_key: string };
    product: CatalogProduct | null;
    salesmanCode: string | null;
    totalQty: number;
    createdAt: number;
    updatedAt: number;
    queuedAt: number | null;
    /** Jumlah percobaan kirim yang hasilnya tidak pasti (jaringan/server). */
    attempts: number;
    nextAttemptAt: number | null;
    lastError: string | null;
    fieldErrors: Record<string, string> | null;
    result: DraftResult | null;
    /** Diubah setelah pernah dicoba kirim (untuk peringatan bila server memutar ulang PO lama). */
    editedAfterAttempt: boolean;
};

export type CatalogRecord = CatalogProduct;

export type MetaRecord = {
    key: string;
    value: unknown;
    updatedAt: number;
};

export type StoredReference = {
    etag: string | null;
    data: ReferenceData;
    fetchedAt: number;
};

class SalesPODatabase extends Dexie {
    drafts!: EntityTable<Draft, 'id'>;
    catalog!: EntityTable<CatalogRecord, 'key'>;
    meta!: EntityTable<MetaRecord, 'key'>;

    constructor() {
        super('salespo');

        this.version(1).stores({
            drafts: 'id, userId, [userId+status], updatedAt',
            catalog: 'key, serial_no, label',
            meta: 'key',
        });
    }
}

export const db = new SalesPODatabase();

let available: boolean | null = null;

/** IndexedDB bisa tidak tersedia (mode privat tertentu, kuota habis). */
export async function isDatabaseAvailable(): Promise<boolean> {
    if (available !== null) {
        return available;
    }

    try {
        if (typeof indexedDB === 'undefined') {
            available = false;
        } else {
            await db.open();
            available = true;
        }
    } catch {
        available = false;
    }

    return available;
}

/**
 * Minta penyimpanan persisten agar draf offline tidak dibuang browser saat ruang
 * disk menipis (tanpa ini data origin berstatus "best-effort").
 */
export async function requestPersistentStorage(): Promise<boolean> {
    const storage = (globalThis.navigator as Partial<Navigator> | undefined)
        ?.storage as Partial<StorageManager> | undefined;

    if (
        typeof storage?.persisted !== 'function' ||
        typeof storage.persist !== 'function'
    ) {
        return false;
    }

    try {
        return (await storage.persisted()) || (await storage.persist());
    } catch {
        return false;
    }
}

export async function getMeta<T>(key: string): Promise<T | undefined> {
    const record = await db.meta.get(key);

    return record?.value as T | undefined;
}

export async function setMeta(key: string, value: unknown): Promise<void> {
    await db.meta.put({ key, value, updatedAt: Date.now() });
}

export const metaKeys = {
    catalogCursor: 'catalog:cursor',
    catalogSyncedAt: 'catalog:syncedAt',
    reference: (userId: string) => `reference:${userId}`,
};

/* ------------------------------------------------------------------ */
/* Pencarian katalog (indeks teks di memori, dibangun sekali per sesi) */
/* ------------------------------------------------------------------ */

type SearchEntry = { key: string; text: string; label: string };

let searchIndex: SearchEntry[] | null = null;

export function invalidateCatalogIndex(): void {
    searchIndex = null;
}

async function loadSearchIndex(): Promise<SearchEntry[]> {
    if (searchIndex === null) {
        const items = await db.catalog.toArray();
        searchIndex = items
            .map((item) => ({
                key: item.key,
                label: item.label,
                text: normalizeSearch(
                    `${item.search_text ?? ''} ${item.label} ${item.description ?? ''}`,
                ),
            }))
            .sort((a, b) =>
                a.label.localeCompare(b.label, 'id', { numeric: true }),
            );
    }

    return searchIndex;
}

/**
 * Cari kartu produk di katalog lokal. Semua kata kunci harus cocok (AND),
 * hasil yang diawali kata kunci pertama ditampilkan lebih dulu.
 */
export async function searchCatalog(
    query: string,
    limit = 30,
): Promise<CatalogRecord[]> {
    const index = await loadSearchIndex();
    const terms = normalizeSearch(query).split(' ').filter(Boolean);

    let keys: string[];

    if (terms.length === 0) {
        keys = index.slice(0, limit).map((entry) => entry.key);
    } else {
        const first = terms[0];
        const starts: string[] = [];
        const contains: string[] = [];

        for (const entry of index) {
            if (!terms.every((term) => entry.text.includes(term))) {
                continue;
            }

            if (
                entry.text.startsWith(first) ||
                entry.text.includes(` ${first}`)
            ) {
                starts.push(entry.key);
            } else {
                contains.push(entry.key);
            }

            if (starts.length >= limit) {
                break;
            }
        }

        keys = [...starts, ...contains].slice(0, limit);
    }

    const records = await db.catalog.bulkGet(keys);

    return records.filter(
        (record): record is CatalogRecord => record !== undefined,
    );
}

export async function getCatalogItem(
    key: string,
): Promise<CatalogRecord | undefined> {
    return db.catalog.get(key);
}

/* ------------------------------------------------------------------ */
/* Draf                                                                */
/* ------------------------------------------------------------------ */

export function newId(): string {
    // Partial: randomUUID hanya ada di secure context / browser modern.
    const cryptoApi = globalThis.crypto as Partial<Crypto> | undefined;

    if (typeof cryptoApi?.randomUUID === 'function') {
        return cryptoApi.randomUUID();
    }

    // Cadangan untuk browser lama: UUID v4 dari getRandomValues.
    const bytes = new Uint8Array(16);

    if (typeof cryptoApi?.getRandomValues === 'function') {
        cryptoApi.getRandomValues(bytes);
    } else {
        for (let i = 0; i < bytes.length; i++) {
            bytes[i] = Math.floor(Math.random() * 256);
        }
    }

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function draftsOf(userId: string) {
    return db.drafts.where('userId').equals(userId);
}

export async function getDraft(
    userId: string,
    id: string,
): Promise<Draft | undefined> {
    const draft = await db.drafts.get(id);

    return draft !== undefined && draft.userId === userId ? draft : undefined;
}

export async function saveDraft(draft: Draft): Promise<void> {
    await db.drafts.put({ ...draft, updatedAt: Date.now() });
}

export async function deleteDraft(userId: string, id: string): Promise<void> {
    const draft = await getDraft(userId, id);

    if (draft !== undefined && draft.status !== 'sending') {
        await db.drafts.delete(id);
    }
}

/** Hapus draf terkirim yang lebih tua dari N hari (riwayat lokal tidak menumpuk). */
export async function pruneSentDrafts(userId: string, days = 7): Promise<void> {
    const threshold = Date.now() - days * 86400 * 1000;

    await db.drafts
        .where('[userId+status]')
        .equals([userId, 'sent'])
        .and((draft) => draft.updatedAt < threshold)
        .delete();
}

/** Bersihkan data milik pengguna saat logout (draf belum terkirim tetap disimpan). */
export async function clearUserData(userId: string): Promise<void> {
    await db.meta.delete(metaKeys.reference(userId));
    await db.drafts.where('[userId+status]').equals([userId, 'sent']).delete();
}
