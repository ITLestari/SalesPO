<script setup lang="ts">
import { CircleAlert, Info, PackagePlus, Repeat2, Send } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import OrderGridEditor from '@/components/orders/OrderGridEditor.vue';
import ProductCard from '@/components/orders/ProductCard.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber, splitProductLabel } from '@/lib/format';
import {
    caratTotals,
    gridRows,
    hasMappedErrors,
    lineTotal,
    toPayloadLines,
} from '@/lib/orderForm';
import type { LineMap, MappedErrors } from '@/lib/orderForm';
import type {
    Carat,
    CatalogProduct,
    Customer,
    OrderSettings,
    Salesman,
} from '@/types';

/**
 * Form Buat PO seperti formulir kertas: kartu produk, salesman (ADMIN), grid customer × kadar.
 * Tanggal order (CreateDate) dan pembuat (CreateBy) diisi server saat PO tersimpan.
 */
const salesmanId = defineModel<number | null>('salesmanId', {
    required: true,
});
const lines = defineModel<LineMap>('lines', { required: true });

const props = withDefaults(
    defineProps<{
        product: CatalogProduct | null;
        salesmen: Salesman[];
        canChooseSalesman: boolean;
        customers: Customer[];
        carats: Carat[];
        settings: OrderSettings;
        errors: MappedErrors;
        submitting?: boolean;
        offline?: boolean;
    }>(),
    {
        submitting: false,
        offline: false,
    },
);

const emit = defineEmits<{
    pickProduct: [];
    submit: [];
}>();

const confirmOpen = ref(false);
const localErrors = ref<string[]>([]);
const localFields = ref<Record<string, string>>({});

const salesman = computed(
    () =>
        props.salesmen.find((item) => item.id === salesmanId.value) ??
        (props.canChooseSalesman ? null : (props.salesmen[0] ?? null)),
);

const salesmanOptions = computed(() =>
    props.salesmen.map((item) => ({ value: item.id, label: item.code })),
);

const rows = computed(() =>
    gridRows(
        props.customers,
        salesman.value?.id ?? null,
        props.settings.stock_code,
    ),
);

const totals = computed(() => caratTotals(lines.value, props.carats));

const filledLines = computed(() => toPayloadLines(lines.value, rows.value));

const rowCodes = computed(() => {
    const map: Record<string, string> = {};

    for (const row of rows.value) {
        map[String(row.customerId)] = row.code;
    }

    return map;
});

const fieldError = (key: string): string | undefined =>
    localFields.value[key] ?? props.errors.fields[key];

// Galat tanpa field tampilan sendiri (produk terpilih, kunci kiriman) masuk ringkasan.
const allGeneralErrors = computed(() => {
    const { product_id: product, client_key: clientKey } = props.errors.fields;

    return [
        ...localErrors.value,
        ...props.errors.general,
        ...(product && props.product !== null ? [product] : []),
        ...(clientKey ? [clientKey] : []),
    ];
});

const rowErrorCount = computed(() => Object.keys(props.errors.rows).length);

// Ganti salesman (MPC/Admin): buang baris customer milik salesman lain.
watch(salesmanId, () => {
    const allowed = new Set(rows.value.map((row) => String(row.customerId)));
    const next: LineMap = {};

    for (const [key, line] of Object.entries(lines.value)) {
        if (allowed.has(key)) {
            next[key] = line;
        }
    }

    if (Object.keys(next).length !== Object.keys(lines.value).length) {
        lines.value = next;
    }
});

function validate(): boolean {
    const errors: string[] = [];
    const fields: Record<string, string> = {};

    if (props.product === null) {
        errors.push('Pilih produk terlebih dahulu.');
    }

    if (salesman.value === null) {
        fields.salesman_id = 'Pilih salesman (ADMIN).';
    }

    if (filledLines.value.length === 0) {
        errors.push('Isi minimal satu jumlah order (qty lebih dari 0).');
    }

    if (filledLines.value.length > props.settings.max_lines) {
        errors.push(
            `Maksimal ${props.settings.max_lines} baris customer per kiriman.`,
        );
    }

    localErrors.value = errors;
    localFields.value = fields;

    return errors.length === 0 && Object.keys(fields).length === 0;
}

function requestSubmit(): void {
    if (validate()) {
        confirmOpen.value = true;
    } else {
        document
            .getElementById('order-form-errors')
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

function confirmSubmit(): void {
    confirmOpen.value = false;
    emit('submit');
}

watch(
    () => props.errors,
    (errors) => {
        if (hasMappedErrors(errors)) {
            localErrors.value = [];
        }
    },
);

const productParts = computed(() =>
    props.product ? splitProductLabel(props.product.label) : null,
);

const submitLabel = computed(() =>
    props.offline ? 'Simpan ke antrean' : 'Kirim PO',
);
</script>

<template>
    <form
        class="space-y-6 pb-28 md:pb-6"
        novalidate
        @submit.prevent="requestSubmit"
    >
        <div
            v-if="allGeneralErrors.length > 0 || rowErrorCount > 0"
            id="order-form-errors"
            tabindex="-1"
        >
            <Alert variant="destructive">
                <CircleAlert />
                <AlertTitle>PO belum bisa disimpan</AlertTitle>
                <AlertDescription>
                    <ul class="list-inside list-disc space-y-0.5">
                        <li v-for="message in allGeneralErrors" :key="message">
                            {{ message }}
                        </li>
                        <li v-if="rowErrorCount > 0">
                            Ada {{ rowErrorCount }} baris customer yang perlu
                            diperbaiki (ditandai merah).
                        </li>
                    </ul>
                </AlertDescription>
            </Alert>
        </div>

        <!-- Kartu produk seperti kepala formulir kertas -->
        <Card>
            <CardContent class="flex flex-col items-center gap-4">
                <template v-if="product">
                    <ProductCard
                        :label="product.label"
                        :product-id="product.id"
                        :photo-url="product.photo_url"
                        :platform="product.platform"
                        class="w-full"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="emit('pickProduct')"
                    >
                        <Repeat2 />
                        Ganti produk
                    </Button>
                </template>
                <div
                    v-else
                    class="flex w-full flex-col items-center gap-3 py-6 text-center"
                >
                    <PackagePlus
                        class="size-10 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-medium">Belum ada produk dipilih</p>
                        <p class="text-sm text-muted-foreground">
                            Satu formulir berisi satu produk.
                        </p>
                    </div>
                    <Button type="button" @click="emit('pickProduct')">
                        <PackagePlus />
                        Pilih produk
                    </Button>
                    <InputError :message="errors.fields.product_id" />
                </div>
            </CardContent>
        </Card>

        <!-- Kepala PO -->
        <section
            aria-labelledby="order-header-title"
            class="grid gap-4 sm:grid-cols-2"
        >
            <h2 id="order-header-title" class="sr-only">Data PO</h2>

            <div class="grid gap-2">
                <Label for="salesman_id">Salesman (ADMIN)</Label>
                <NativeSelect
                    v-if="canChooseSalesman"
                    id="salesman_id"
                    :model-value="salesmanId ?? ''"
                    :options="salesmanOptions"
                    placeholder="— Pilih salesman —"
                    :aria-invalid="
                        fieldError('salesman_id') ? 'true' : undefined
                    "
                    @update:model-value="
                        salesmanId =
                            $event === '' ||
                            $event === null ||
                            $event === undefined
                                ? null
                                : Number($event)
                    "
                />
                <p
                    v-else
                    id="salesman_id"
                    class="flex h-9 items-center rounded-md border bg-muted/40 px-3 text-sm font-medium"
                >
                    {{
                        salesman
                            ? salesman.code
                            : 'Akun ini belum berperan Sales'
                    }}
                </p>
                <InputError :message="fieldError('salesman_id')" />
            </div>

            <p
                class="flex items-start gap-2 self-end text-sm text-muted-foreground"
            >
                <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <span>
                    Tanggal order dicatat otomatis saat PO diterima server.
                    Setiap baris customer disimpan sebagai satu nomor PO.
                </span>
            </p>
        </section>

        <!-- Grid customer × kadar -->
        <section aria-labelledby="order-grid-title" class="space-y-3">
            <div class="flex items-baseline justify-between gap-2">
                <h2 id="order-grid-title" class="font-semibold">
                    Jumlah order
                </h2>
                <p class="text-xs text-muted-foreground">
                    Kosongkan sel yang tidak dipesan.
                </p>
            </div>
            <OrderGridEditor
                v-model:lines="lines"
                :rows="rows"
                :carats="carats"
                :max-qty="settings.max_qty_per_cell"
                :errors="errors.rows"
                :disabled="product === null"
            />
            <p v-if="product === null" class="text-sm text-muted-foreground">
                Pilih produk dulu agar jumlah order bisa diisi.
            </p>
        </section>

        <!-- Bilah aksi: lekat di bawah pada ponsel -->
        <div
            class="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 px-4 py-3 shadow-[0_-4px_12px_rgba(0,0,0,0.06)] backdrop-blur md:static md:rounded-lg md:border md:shadow-none"
        >
            <div
                class="mx-auto flex max-w-6xl items-center justify-between gap-3"
            >
                <div class="text-sm">
                    <span class="text-muted-foreground">Total</span>
                    <span class="ml-1 text-lg font-semibold tabular-nums">{{
                        formatNumber(totals.total)
                    }}</span>
                    <span class="ml-1 text-muted-foreground">pcs</span>
                    <span class="hidden text-muted-foreground sm:inline">
                        · {{ filledLines.length }} customer</span
                    >
                </div>
                <div class="flex items-center gap-2">
                    <slot name="secondary-actions" />
                    <Button type="submit" :disabled="submitting">
                        <Spinner v-if="submitting" />
                        <Send v-else />
                        {{ submitLabel }}
                    </Button>
                </div>
            </div>
        </div>
    </form>

    <!-- Konfirmasi sebelum kirim -->
    <Dialog v-model:open="confirmOpen">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>Kirim PO ini?</DialogTitle>
                <DialogDescription>
                    Periksa ringkasan berikut. Setiap baris customer menjadi
                    satu PO ({{ filledLines.length }} PO).
                    <template v-if="offline">
                        Perangkat sedang offline — PO disimpan di antrean dan
                        dikirim otomatis saat online.
                    </template>
                </DialogDescription>
            </DialogHeader>

            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                <dt class="text-muted-foreground">Produk</dt>
                <dd class="font-medium">
                    <template v-if="productParts">
                        {{ productParts.main }}
                        <span class="text-red-600 dark:text-red-400">{{
                            productParts.size
                        }}</span>
                    </template>
                </dd>
                <dt class="text-muted-foreground">ADMIN</dt>
                <dd class="font-medium">{{ salesman?.code ?? '-' }}</dd>
            </dl>

            <div class="overflow-x-auto rounded-md border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/60 text-xs uppercase">
                        <tr>
                            <th scope="col" class="px-2 py-1.5 text-left">
                                Customer
                            </th>
                            <th scope="col" class="px-2 py-1.5 text-left">
                                Rincian
                            </th>
                            <th scope="col" class="px-2 py-1.5 text-right">
                                Total
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="line in filledLines"
                            :key="line.customer_id"
                            class="border-t align-top"
                        >
                            <th scope="row" class="px-2 py-1.5 text-left">
                                {{ rowCodes[String(line.customer_id)] }}
                            </th>
                            <td class="px-2 py-1.5">
                                <span
                                    v-for="carat in carats.filter(
                                        (item) =>
                                            (line.qty[String(item.id)] ?? 0) >
                                            0,
                                    )"
                                    :key="carat.id"
                                    class="mr-2 inline-block whitespace-nowrap"
                                >
                                    {{ carat.code }}:
                                    <b class="tabular-nums">{{
                                        line.qty[String(carat.id)]
                                    }}</b>
                                </span>
                            </td>
                            <td
                                class="px-2 py-1.5 text-right font-semibold tabular-nums"
                            >
                                {{ lineTotal(line) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t bg-muted/40 font-semibold">
                            <th
                                scope="row"
                                colspan="2"
                                class="px-2 py-1.5 text-left"
                            >
                                Total
                            </th>
                            <td class="px-2 py-1.5 text-right tabular-nums">
                                {{ formatNumber(totals.total) }} pcs
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <DialogFooter class="gap-2">
                <Button variant="outline" @click="confirmOpen = false">
                    Periksa lagi
                </Button>
                <Button :disabled="submitting" @click="confirmSubmit">
                    <Send />
                    {{ submitLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
