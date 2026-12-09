<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { CircleAlert, CloudOff, FileClock, Save } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import OrderForm from '@/components/orders/OrderForm.vue';
import type { OrderHeaderForm } from '@/components/orders/OrderForm.vue';
import ProductPicker from '@/components/orders/ProductPicker.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { ApiError, api } from '@/lib/api';
import {
    db,
    getDraft,
    getMeta,
    isDatabaseAvailable,
    metaKeys,
    newId,
    saveDraft,
} from '@/lib/db';
import type { Draft, DraftStatus, StoredReference } from '@/lib/db';
import { addMonthsIso, formatRelative, todayIso } from '@/lib/format';
import {
    caratTotals,
    emptyErrors,
    fromPayloadLines,
    gridRows,
    hasContent,
    hasMappedErrors,
    mapServerErrors,
    rekeyLineErrors,
    toPayloadLines,
} from '@/lib/orderForm';
import type { LineMap, MappedErrors } from '@/lib/orderForm';
import { loadReference, submitDraft, syncState } from '@/lib/sync';
import { create, drafts, index, store } from '@/routes/orders';
import type { CatalogProduct, OrderSummary, ReferenceData } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Purchase Order', href: index() },
            { title: 'Buat PO', href: create() },
        ],
    },
});

const props = defineProps<{
    canChooseSalesman: boolean;
}>();

const page = usePage();
const userId = computed(() => page.props.auth.user.ulid);

const loading = ref(true);
const storageOk = ref(true);
const reference = ref<ReferenceData | null>(null);
const record = ref<Draft | null>(null);
const locked = ref<Draft | null>(null);
const draftId = ref(newId());
const clientKey = ref(newId());
const product = ref<CatalogProduct | null>(null);
const form = ref<OrderHeaderForm>({
    salesman_id: null,
    trans_date: todayIso(),
    require_date: '',
    is_urgent: false,
    note: '',
});
const lines = ref<LineMap>({});
const errors = ref<MappedErrors>(emptyErrors());
const submitting = ref(false);
const pickerOpen = ref(false);
const savedAt = ref<number | null>(null);
const hydrating = ref(true);

const settings = computed(
    () =>
        reference.value?.settings ?? {
            require_date_months: 1,
            max_backdate_days: 30,
            max_qty_per_cell: 9999,
            max_lines: 200,
            stock_code: 'STOK',
        },
);

/** Data JSON murni (IndexedDB tidak bisa menyimpan proxy reaktif Vue). */
function plain<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

function rowDefs() {
    return gridRows(
        reference.value?.customers ?? [],
        form.value.salesman_id,
        settings.value.stock_code,
    );
}

function salesmanCode(): string | null {
    return (
        reference.value?.salesmen.find(
            (item) => item.id === form.value.salesman_id,
        )?.code ?? null
    );
}

function hasAnyContent(): boolean {
    return (
        product.value !== null ||
        form.value.note.trim() !== '' ||
        Object.values(lines.value).some((line) => hasContent(line))
    );
}

function buildPayload(onlyWithQty: boolean): Draft['payload'] {
    return plain({
        client_key: clientKey.value,
        salesman_id: form.value.salesman_id,
        catalog_key: product.value?.key ?? '',
        trans_date: form.value.trans_date,
        require_date: form.value.require_date,
        is_urgent: form.value.is_urgent,
        note: form.value.note.trim(),
        lines: toPayloadLines(lines.value, rowDefs(), { onlyWithQty }),
    });
}

function rememberDraftInUrl(id: string): void {
    const url = new URL(window.location.href);

    if (url.searchParams.get('draft') !== id) {
        url.searchParams.set('draft', id);
        window.history.replaceState(window.history.state, '', url);
    }
}

async function persist(
    options: { status?: DraftStatus; onlyWithQty?: boolean } = {},
): Promise<Draft | null> {
    if (!storageOk.value) {
        return null;
    }

    const now = Date.now();
    const previous = record.value;
    const draft: Draft = {
        id: draftId.value,
        userId: userId.value,
        status: options.status ?? 'draft',
        payload: buildPayload(options.onlyWithQty ?? false),
        product: product.value !== null ? plain(product.value) : null,
        salesmanCode: salesmanCode(),
        totalQty: caratTotals(lines.value, reference.value?.carats ?? []).total,
        createdAt: previous?.createdAt ?? now,
        updatedAt: now,
        queuedAt: previous?.queuedAt ?? null,
        attempts: previous?.attempts ?? 0,
        nextAttemptAt: null,
        lastError: previous?.lastError ?? null,
        fieldErrors: previous?.fieldErrors ?? null,
        result: null,
        editedAfterAttempt: (previous?.attempts ?? 0) > 0,
    };

    await saveDraft(draft);
    record.value = draft;
    savedAt.value = now;
    rememberDraftInUrl(draft.id);

    return draft;
}

function hydrate(draft: Draft): void {
    record.value = draft;
    draftId.value = draft.id;
    clientKey.value = draft.payload.client_key;
    product.value = draft.product;
    form.value = {
        salesman_id: draft.payload.salesman_id ?? null,
        trans_date: draft.payload.trans_date,
        require_date: draft.payload.require_date,
        is_urgent: draft.payload.is_urgent,
        note: draft.payload.note ?? '',
    };
    lines.value = fromPayloadLines(draft.payload.lines);
    savedAt.value = draft.updatedAt;

    if (draft.fieldErrors !== null || draft.lastError !== null) {
        const mapped = mapServerErrors(draft.fieldErrors ?? {});

        if (!hasMappedErrors(mapped) && draft.lastError !== null) {
            mapped.general.push(draft.lastError);
        }

        errors.value = mapped;
    }
}

async function applyReference(
    stored: StoredReference | undefined,
): Promise<void> {
    if (stored === undefined) {
        return;
    }

    reference.value = stored.data;

    if (!props.canChooseSalesman && form.value.salesman_id === null) {
        form.value = {
            ...form.value,
            salesman_id: stored.data.salesmen[0]?.id ?? null,
        };
    }
}

onMounted(async () => {
    storageOk.value = await isDatabaseAvailable();
    await applyReference(
        storageOk.value ? await loadReference(userId.value) : undefined,
    );

    const requested = new URLSearchParams(window.location.search).get('draft');

    if (storageOk.value && requested !== null) {
        const existing = await getDraft(userId.value, requested);

        if (existing !== undefined) {
            if (existing.status === 'draft' || existing.status === 'invalid') {
                hydrate(existing);
            } else {
                locked.value = existing;
            }
        }
    }

    if (form.value.require_date === '') {
        form.value = {
            ...form.value,
            require_date: addMonthsIso(
                form.value.trans_date,
                settings.value.require_date_months,
            ),
        };
    }

    loading.value = false;
    // Perubahan setelah ini dianggap isian pengguna (autosave aktif).
    window.setTimeout(() => {
        hydrating.value = false;
    }, 0);
});

// Referensi diperbarui oleh sinkronisasi latar belakang.
watch(
    () => syncState.referenceAt,
    async () => {
        if (storageOk.value) {
            await applyReference(
                await getMeta<StoredReference>(
                    metaKeys.reference(userId.value),
                ),
            );
        }
    },
);

// Autosave draf ke perangkat.
watchDebounced(
    [form, lines, product],
    () => {
        if (hydrating.value || submitting.value || locked.value !== null) {
            return;
        }

        if (record.value !== null || hasAnyContent()) {
            void persist();
        }
    },
    { debounce: 600, deep: true },
);

function selectProduct(selected: CatalogProduct): void {
    product.value = selected;
    const fields = { ...errors.value.fields };
    delete fields.catalog_key;
    errors.value = { ...errors.value, fields };
}

async function saveNow(): Promise<void> {
    if (await persist()) {
        toast.success('Draf disimpan di perangkat ini.');
    }
}

async function reloadRecord(): Promise<Draft | undefined> {
    const fresh = await db.drafts.get(draftId.value);

    if (fresh !== undefined) {
        record.value = fresh;
        clientKey.value = fresh.payload.client_key;
    }

    return fresh;
}

function showErrors(raw: Record<string, string>, message: string): void {
    const mapped = mapServerErrors(raw);

    if (!hasMappedErrors(mapped)) {
        mapped.general.push(message);
    }

    errors.value = mapped;
    window.setTimeout(() => {
        document
            .getElementById('order-form-errors')
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, 50);
}

/** Cadangan bila IndexedDB tidak tersedia: kirim langsung (tanpa antrean offline). */
async function submitDirect(): Promise<void> {
    const payload = buildPayload(true);

    try {
        const response = await api<{
            data: OrderSummary & { url: string };
        }>(store.url(), { method: 'POST', body: payload, timeout: 30_000 });
        toast.success(`PO ${response.data.data.number} berhasil dikirim.`);
        router.visit(response.data.data.url);
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            showErrors(
                rekeyLineErrors(error.errors, payload.lines),
                error.message,
            );
        } else {
            toast.error(
                error instanceof ApiError
                    ? error.message
                    : 'PO gagal dikirim. Coba lagi.',
            );
        }
    }
}

async function submit(): Promise<void> {
    submitting.value = true;
    errors.value = emptyErrors();

    try {
        if (!storageOk.value) {
            await submitDirect();

            return;
        }

        const saved = await persist({ onlyWithQty: true });

        if (saved === null) {
            return;
        }

        const outcome = await submitDraft(saved.id);
        await reloadRecord();

        if (outcome.status === 'sent') {
            toast.success(
                outcome.result.replayed
                    ? `PO ${outcome.result.number} sudah tercatat sebelumnya.`
                    : `PO ${outcome.result.number} berhasil dikirim.`,
            );
            router.visit(outcome.result.url);

            return;
        }

        if (outcome.status === 'invalid') {
            showErrors(outcome.errors, outcome.message);

            return;
        }

        toast.info(outcome.message);
        router.visit(drafts());
    } finally {
        submitting.value = false;
    }
}

const savedLabel = computed(() =>
    savedAt.value !== null
        ? `Draf tersimpan di perangkat ${formatRelative(savedAt.value)}`
        : null,
);

const userCanCreate = computed(() => page.props.auth.can.create_orders);
</script>

<template>
    <Head title="Buat PO" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="Buat Purchase Order"
            description="Isi jumlah order per customer dan kadar, seperti formulir order kertas."
        >
            <template #meta>
                <p
                    v-if="savedLabel"
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                    role="status"
                >
                    <Save class="size-3.5" aria-hidden="true" />
                    {{ savedLabel }}
                </p>
            </template>
            <template #actions>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="drafts()">
                        <FileClock />
                        Draf & antrean
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <Alert v-if="!syncState.online">
            <CloudOff />
            <AlertTitle>Mode offline</AlertTitle>
            <AlertDescription>
                PO disimpan di perangkat ini dan dikirim otomatis saat koneksi
                kembali.
            </AlertDescription>
        </Alert>

        <Alert v-if="!storageOk" variant="destructive">
            <CircleAlert />
            <AlertTitle>Penyimpanan perangkat tidak tersedia</AlertTitle>
            <AlertDescription>
                Browser menolak penyimpanan lokal (mode privat/kuota penuh).
                Draf tidak tersimpan otomatis dan PO hanya bisa dikirim saat
                online.
            </AlertDescription>
        </Alert>

        <template v-if="loading">
            <Skeleton class="h-56 w-full" />
            <Skeleton class="h-20 w-full" />
            <Skeleton class="h-72 w-full" />
        </template>

        <Alert v-else-if="!userCanCreate" variant="destructive">
            <CircleAlert />
            <AlertTitle>Akun belum bisa membuat PO</AlertTitle>
            <AlertDescription>
                Akun Anda belum terhubung ke data salesman ERP. Hubungi admin.
            </AlertDescription>
        </Alert>

        <Alert v-else-if="reference === null" variant="destructive">
            <CloudOff />
            <AlertTitle>Data referensi belum ada di perangkat</AlertTitle>
            <AlertDescription>
                Sambungkan perangkat ke internet lalu muat ulang halaman ini
                sekali agar data customer, kadar, dan katalog terunduh. Setelah
                itu PO bisa dibuat offline.
            </AlertDescription>
        </Alert>

        <Alert v-else-if="locked !== null">
            <FileClock />
            <AlertTitle>Draf ini sudah diantrekan / terkirim</AlertTitle>
            <AlertDescription>
                <p>
                    Status saat ini tidak bisa diubah dari sini. Kelola dari
                    halaman Draf & antrean.
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <Button size="sm" as-child>
                        <Link :href="drafts()">Buka draf & antrean</Link>
                    </Button>
                    <Button
                        v-if="locked.result"
                        size="sm"
                        variant="outline"
                        as-child
                    >
                        <Link :href="locked.result.url"
                            >Lihat {{ locked.result.number }}</Link
                        >
                    </Button>
                </div>
            </AlertDescription>
        </Alert>

        <OrderForm
            v-else
            v-model:form="form"
            v-model:lines="lines"
            mode="create"
            :product="product"
            :salesmen="reference.salesmen"
            :can-choose-salesman="canChooseSalesman"
            :customers="reference.customers"
            :carats="reference.carats"
            :sepuh="reference.sepuh"
            :settings="reference.settings"
            :errors="errors"
            :submitting="submitting"
            :offline="!syncState.online"
            @pick-product="pickerOpen = true"
            @submit="submit"
        >
            <template #secondary-actions>
                <Button
                    v-if="storageOk"
                    type="button"
                    variant="outline"
                    class="hidden sm:inline-flex"
                    :disabled="submitting"
                    @click="saveNow"
                >
                    <Save />
                    Simpan draf
                </Button>
            </template>
        </OrderForm>
    </div>

    <ProductPicker v-model:open="pickerOpen" @select="selectProduct" />
</template>
