<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    CircleAlert,
    CloudOff,
    Database,
    FilePen,
    FilePlus2,
    Inbox,
    LoaderCircle,
    RefreshCw,
    Send,
    Trash2,
    Undo2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useLiveQuery } from '@/composables/useLiveQuery';
import { db, deleteDraft } from '@/lib/db';
import type { Draft } from '@/lib/db';
import {
    formatDate,
    formatDateTime,
    formatNumber,
    formatRelative,
    splitProductLabel,
} from '@/lib/format';
import { draftStatusLabels } from '@/lib/labels';
import { resetCatalog, syncNow, syncState, unqueueDraft } from '@/lib/sync';
import { cn } from '@/lib/utils';
import { create, drafts as draftsRoute, index } from '@/routes/orders';

/**
 * Draf & antrean PO di perangkat ini (IndexedDB). Halaman ini tersedia offline.
 */
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Purchase Order', href: index() },
            { title: 'Draf & antrean', href: draftsRoute() },
        ],
    },
});

const page = usePage();
const userId = computed(() => page.props.auth.user.ulid);
const canCreate = computed(() => page.props.auth.can.create_orders);

const items = useLiveQuery(
    async () => {
        const list = await db.drafts
            .where('userId')
            .equals(userId.value)
            .toArray();

        return list.sort((a, b) => b.updatedAt - a.updatedAt);
    },
    () => userId.value,
    [] as Draft[],
);

const pending = computed(() =>
    (items.value ?? []).filter((item) => item.status !== 'sent'),
);
const sent = computed(() =>
    (items.value ?? []).filter((item) => item.status === 'sent'),
);

const syncing = ref(false);
const resetting = ref(false);
const toDelete = ref<Draft | null>(null);

const statusClass: Record<Draft['status'], string> = {
    draft: 'border-neutral-300 bg-neutral-50 text-neutral-700 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-300',
    queued: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200',
    sending:
        'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200',
    invalid:
        'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200',
    sent: 'border-green-200 bg-green-50 text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-200',
};

function editUrl(draft: Draft): string {
    return create.url({ query: { draft: draft.id } });
}

function canEdit(draft: Draft): boolean {
    return draft.status === 'draft' || draft.status === 'invalid';
}

function canUnqueue(draft: Draft): boolean {
    return draft.status === 'queued' && draft.attempts === 0;
}

async function syncAll(): Promise<void> {
    syncing.value = true;

    try {
        await syncNow({ force: true, retryNow: true });

        if (syncState.lastError) {
            toast.error(syncState.lastError);
        } else {
            toast.success('Sinkronisasi selesai.');
        }
    } finally {
        syncing.value = false;
    }
}

async function reloadCatalog(): Promise<void> {
    resetting.value = true;

    try {
        await resetCatalog();
        toast.success(
            `Katalog diunduh ulang: ${formatNumber(syncState.catalogCount)} produk.`,
        );
    } catch {
        toast.error('Katalog gagal diunduh. Periksa koneksi lalu coba lagi.');
    } finally {
        resetting.value = false;
    }
}

async function unqueue(draft: Draft): Promise<void> {
    if (await unqueueDraft(draft.id)) {
        toast.info('PO dikembalikan ke draf dan bisa diubah lagi.');
    } else {
        toast.error(
            'PO ini sedang/pernah dicoba dikirim sehingga tidak bisa ditarik. Tunggu sampai terkirim.',
        );
    }
}

async function sendNow(): Promise<void> {
    await syncAll();
}

async function confirmDelete(): Promise<void> {
    if (toDelete.value !== null) {
        await deleteDraft(userId.value, toDelete.value.id);
        toast.success('Draf dihapus dari perangkat.');
    }

    toDelete.value = null;
}

function productLabel(draft: Draft) {
    return draft.product !== null
        ? splitProductLabel(draft.product.label)
        : { main: 'Produk belum dipilih', size: '' };
}
</script>

<template>
    <Head title="Draf & antrean PO" />

    <div class="mx-auto flex w-full max-w-4xl flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="Draf & antrean PO"
            description="Tersimpan di perangkat ini. PO dalam antrean dikirim otomatis saat online."
        >
            <template #actions>
                <Button
                    variant="outline"
                    :disabled="syncing || !syncState.online"
                    @click="syncAll"
                >
                    <RefreshCw :class="syncing && 'animate-spin'" />
                    Sinkronkan
                </Button>
                <Button v-if="canCreate" as-child>
                    <Link :href="create()">
                        <FilePlus2 />
                        Buat PO
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <Alert v-if="!syncState.online">
            <CloudOff />
            <AlertTitle>Perangkat offline</AlertTitle>
            <AlertDescription>
                PO dalam antrean akan dikirim otomatis saat koneksi kembali.
            </AlertDescription>
        </Alert>

        <Alert v-if="syncState.authRequired" variant="destructive">
            <CircleAlert />
            <AlertTitle>Sesi berakhir</AlertTitle>
            <AlertDescription>
                <p>Masuk kembali agar antrean PO dapat terkirim.</p>
                <Button size="sm" class="mt-2" as-child>
                    <a href="/login">Masuk</a>
                </Button>
            </AlertDescription>
        </Alert>

        <!-- Status data perangkat -->
        <section
            aria-labelledby="device-data-title"
            class="grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-3"
        >
            <h2 id="device-data-title" class="sr-only">Data di perangkat</h2>
            <div>
                <p class="text-muted-foreground">Sinkron terakhir</p>
                <p class="font-medium">
                    {{
                        syncState.lastSyncAt
                            ? formatRelative(syncState.lastSyncAt)
                            : 'Belum pernah'
                    }}
                </p>
            </div>
            <div>
                <p class="text-muted-foreground">Katalog produk</p>
                <p class="font-medium">
                    {{ formatNumber(syncState.catalogCount ?? 0) }} produk
                    <span
                        v-if="syncState.catalogSyncedAt"
                        class="block text-xs font-normal text-muted-foreground"
                        >diperbarui
                        {{ formatRelative(syncState.catalogSyncedAt) }}</span
                    >
                </p>
            </div>
            <div class="flex items-start justify-between gap-2 sm:block">
                <div>
                    <p class="text-muted-foreground">Data customer & kadar</p>
                    <p class="font-medium">
                        {{
                            syncState.referenceAt
                                ? formatRelative(syncState.referenceAt)
                                : 'Belum diunduh'
                        }}
                    </p>
                </div>
                <Button
                    variant="ghost"
                    size="sm"
                    class="mt-1 -ml-2"
                    :disabled="resetting || !syncState.online"
                    @click="reloadCatalog"
                >
                    <Database />
                    Unduh ulang katalog
                </Button>
            </div>
            <p
                v-if="syncState.lastError"
                class="text-xs text-red-600 sm:col-span-3 dark:text-red-400"
                role="alert"
            >
                {{ syncState.lastError }}
            </p>
        </section>

        <!-- Draf & antrean -->
        <section aria-labelledby="pending-title" class="space-y-3">
            <h2 id="pending-title" class="font-semibold">
                Belum terkirim ({{ pending.length }})
            </h2>

            <EmptyState
                v-if="pending.length === 0"
                :icon="Inbox"
                title="Tidak ada draf atau antrean"
                description="Semua PO di perangkat ini sudah terkirim."
            />

            <ul v-else class="space-y-2">
                <li
                    v-for="draft in pending"
                    :key="draft.id"
                    class="rounded-xl border p-3"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <p class="font-medium">
                                {{ productLabel(draft).main }}
                                <span class="text-red-600 dark:text-red-400">{{
                                    productLabel(draft).size
                                }}</span>
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ draft.salesmanCode ?? '-' }} ·
                                {{ formatDate(draft.payload.trans_date) }} ·
                                {{ formatNumber(draft.totalQty) }} pcs · diubah
                                {{ formatRelative(draft.updatedAt) }}
                            </p>
                        </div>
                        <span
                            :class="
                                cn(
                                    'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium',
                                    statusClass[draft.status],
                                )
                            "
                        >
                            <LoaderCircle
                                v-if="draft.status === 'sending'"
                                class="size-3.5 animate-spin"
                                aria-hidden="true"
                            />
                            {{ draftStatusLabels[draft.status] }}
                        </span>
                    </div>

                    <p
                        v-if="draft.lastError && draft.status !== 'draft'"
                        :class="
                            cn(
                                'mt-2 text-xs',
                                draft.status === 'invalid'
                                    ? 'text-red-600 dark:text-red-400'
                                    : 'text-muted-foreground',
                            )
                        "
                    >
                        {{ draft.lastError }}
                        <template
                            v-if="
                                draft.status === 'queued' && draft.nextAttemptAt
                            "
                        >
                            · dicoba lagi
                            {{ formatRelative(draft.nextAttemptAt) }}
                        </template>
                    </p>
                    <p
                        v-if="draft.status === 'queued' && draft.attempts > 0"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        Pengiriman sebelumnya belum terkonfirmasi; PO tidak akan
                        tercatat ganda.
                    </p>

                    <div class="mt-3 flex flex-wrap gap-2">
                        <Button v-if="canEdit(draft)" size="sm" as-child>
                            <Link :href="editUrl(draft)">
                                <FilePen />
                                {{
                                    draft.status === 'invalid'
                                        ? 'Perbaiki'
                                        : 'Lanjutkan'
                                }}
                            </Link>
                        </Button>
                        <Button
                            v-if="draft.status === 'queued'"
                            size="sm"
                            :disabled="syncing || !syncState.online"
                            @click="sendNow"
                        >
                            <Send />
                            Kirim sekarang
                        </Button>
                        <Button
                            v-if="canUnqueue(draft)"
                            size="sm"
                            variant="outline"
                            @click="unqueue(draft)"
                        >
                            <Undo2 />
                            Kembalikan ke draf
                        </Button>
                        <Button
                            v-if="canEdit(draft)"
                            size="sm"
                            variant="ghost"
                            class="text-red-700 hover:text-red-800 dark:text-red-400"
                            @click="toDelete = draft"
                        >
                            <Trash2 />
                            Hapus
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <!-- Riwayat terkirim -->
        <section
            v-if="sent.length > 0"
            aria-labelledby="sent-title"
            class="space-y-3"
        >
            <h2 id="sent-title" class="font-semibold">
                Terkirim dari perangkat ini ({{ sent.length }})
            </h2>
            <ul class="divide-y rounded-xl border">
                <li
                    v-for="draft in sent"
                    :key="draft.id"
                    class="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5"
                >
                    <div class="min-w-0 text-sm">
                        <p class="font-medium">
                            {{ draft.result?.number }}
                            <span class="font-normal text-muted-foreground"
                                >· {{ productLabel(draft).main }}
                                {{ productLabel(draft).size }}</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Terkirim {{ formatDateTime(draft.updatedAt) }}
                        </p>
                    </div>
                    <Button
                        v-if="draft.result"
                        size="sm"
                        variant="outline"
                        as-child
                    >
                        <Link :href="draft.result.url">Lihat PO</Link>
                    </Button>
                </li>
            </ul>
            <p class="text-xs text-muted-foreground">
                Riwayat terkirim di perangkat dihapus otomatis setelah 7 hari
                atau saat logout.
            </p>
        </section>
    </div>

    <Dialog
        :open="toDelete !== null"
        @update:open="(value: boolean) => !value && (toDelete = null)"
    >
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Hapus draf ini?</DialogTitle>
                <DialogDescription>
                    Draf hanya ada di perangkat ini dan tidak bisa dikembalikan
                    setelah dihapus.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="toDelete = null">
                    Batal
                </Button>
                <Button variant="destructive" @click="confirmDelete">
                    <Trash2 />
                    Hapus draf
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
