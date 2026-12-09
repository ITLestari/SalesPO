<script setup lang="ts">
import { CircleAlert, PackagePlus, Repeat2, Send } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import OrderGridEditor from '@/components/orders/OrderGridEditor.vue';
import ProductCard from '@/components/orders/ProductCard.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    addDaysIso,
    addMonthsIso,
    formatDate,
    formatNumber,
    splitProductLabel,
    todayIso,
} from '@/lib/format';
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
    Sepuh,
} from '@/types';

export type OrderHeaderForm = {
    salesman_id: number | null;
    trans_date: string;
    require_date: string;
    is_urgent: boolean;
    note: string;
};

const form = defineModel<OrderHeaderForm>('form', { required: true });
const lines = defineModel<LineMap>('lines', { required: true });

const props = withDefaults(
    defineProps<{
        mode: 'create' | 'edit';
        product: CatalogProduct | null;
        salesmen: Salesman[];
        canChooseSalesman: boolean;
        customers: Customer[];
        carats: Carat[];
        sepuh: Sepuh[];
        settings: OrderSettings;
        errors: MappedErrors;
        submitting?: boolean;
        offline?: boolean;
        orderNumber?: string | null;
    }>(),
    {
        submitting: false,
        offline: false,
        orderNumber: null,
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
        props.salesmen.find((item) => item.id === form.value.salesman_id) ??
        (props.canChooseSalesman ? null : (props.salesmen[0] ?? null)),
);

const salesmanOptions = computed(() =>
    props.salesmen.map((item) => ({
        value: item.id,
        label: `${item.code} — ${item.name}`,
    })),
);

const rows = computed(() =>
    gridRows(
        props.customers,
        salesman.value?.id ?? null,
        props.settings.stock_code,
    ),
);

const totals = computed(() => caratTotals(lines.value, props.carats));

const filledLines = computed(() =>
    toPayloadLines(lines.value, rows.value, { onlyWithQty: true }),
);

const rowCodes = computed(() => {
    const map: Record<string, string> = {};

    for (const row of rows.value) {
        map[String(row.customerId)] = row.code;
    }

    return map;
});

const sepuhLabels = computed(() => {
    const map: Record<string, string> = {};

    for (const item of props.sepuh) {
        map[String(item.id)] = item.label;
    }

    return map;
});

const minTransDate = computed(() =>
    addDaysIso(todayIso(), -props.settings.max_backdate_days),
);
const maxTransDate = computed(() => addDaysIso(todayIso(), 1));

const fieldError = (key: string): string | undefined =>
    localFields.value[key] ?? props.errors.fields[key];

// Galat tanpa field tampilan sendiri (produk terpilih, kunci dokumen, versi) masuk ringkasan.
const allGeneralErrors = computed(() => {
    const {
        catalog_key: catalog,
        client_key: clientKey,
        version,
    } = props.errors.fields;

    return [
        ...localErrors.value,
        ...props.errors.general,
        ...(catalog && props.product !== null ? [catalog] : []),
        ...(clientKey ? [clientKey] : []),
        ...(version ? [version] : []),
    ];
});

const rowErrorCount = computed(() => Object.keys(props.errors.rows).length);

// Tanggal kebutuhan mengikuti tanggal order (+N bulan) selama belum diubah manual.
watch(
    () => form.value.trans_date,
    (next, previous) => {
        if (!next || !previous) {
            return;
        }

        const months = props.settings.require_date_months;

        if (
            form.value.require_date === '' ||
            form.value.require_date === addMonthsIso(previous, months)
        ) {
            form.value = {
                ...form.value,
                require_date: addMonthsIso(next, months),
            };
        }
    },
);

// Ganti salesman (MPC/Admin): buang baris customer milik salesman lain.
watch(
    () => form.value.salesman_id,
    () => {
        const allowed = new Set(
            rows.value.map((row) => String(row.customerId)),
        );
        const next: LineMap = {};

        for (const [key, line] of Object.entries(lines.value)) {
            if (allowed.has(key)) {
                next[key] = line;
            }
        }

        if (Object.keys(next).length !== Object.keys(lines.value).length) {
            lines.value = next;
        }
    },
);

function validate(): boolean {
    const errors: string[] = [];
    const fields: Record<string, string> = {};

    if (props.product === null) {
        errors.push('Pilih produk terlebih dahulu.');
    }

    if (salesman.value === null) {
        fields.salesman_id = 'Pilih salesman (ADMIN).';
    }

    if (!form.value.trans_date) {
        fields.trans_date = 'Tanggal order wajib diisi.';
    } else if (
        props.mode === 'create' &&
        (form.value.trans_date < minTransDate.value ||
            form.value.trans_date > maxTransDate.value)
    ) {
        fields.trans_date = `Tanggal order harus antara ${formatDate(minTransDate.value)} dan ${formatDate(todayIso())}.`;
    }

    if (!form.value.require_date) {
        fields.require_date = 'Tanggal kebutuhan wajib diisi.';
    } else if (form.value.require_date < form.value.trans_date) {
        fields.require_date =
            'Tanggal kebutuhan tidak boleh sebelum tanggal order.';
    }

    if (filledLines.value.length === 0) {
        errors.push('Isi minimal satu jumlah order (qty lebih dari 0).');
    }

    if (filledLines.value.length > props.settings.max_lines) {
        errors.push(
            `Maksimal ${props.settings.max_lines} baris customer per PO.`,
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
    props.mode === 'edit'
        ? 'Simpan perubahan'
        : props.offline
          ? 'Simpan ke antrean'
          : 'Kirim PO',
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
                        :photo-url="product.photo_url"
                        :description="product.description"
                        :weight-min="product.weight_min"
                        :weight-max="product.weight_max"
                        :is-dc="product.is_dc"
                        :platform-tray="product.platform_tray"
                        :min-order="product.min_order"
                        class="w-full"
                    />
                    <Button
                        v-if="mode === 'create'"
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
                            Satu PO berisi satu kartu produk (model, seri,
                            ukuran).
                        </p>
                    </div>
                    <Button type="button" @click="emit('pickProduct')">
                        <PackagePlus />
                        Pilih produk
                    </Button>
                    <InputError :message="errors.fields.catalog_key" />
                </div>
            </CardContent>
        </Card>

        <!-- Kepala PO -->
        <section
            aria-labelledby="order-header-title"
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
        >
            <h2 id="order-header-title" class="sr-only">Data PO</h2>

            <div class="grid gap-2 sm:col-span-2 lg:col-span-1">
                <Label for="salesman_id">Salesman (ADMIN)</Label>
                <NativeSelect
                    v-if="canChooseSalesman"
                    id="salesman_id"
                    :model-value="form.salesman_id ?? ''"
                    :options="salesmanOptions"
                    placeholder="— Pilih salesman —"
                    :aria-invalid="
                        fieldError('salesman_id') ? 'true' : undefined
                    "
                    @update:model-value="
                        form = {
                            ...form,
                            salesman_id:
                                $event === '' ||
                                $event === null ||
                                $event === undefined
                                    ? null
                                    : Number($event),
                        }
                    "
                />
                <p
                    v-else
                    id="salesman_id"
                    class="flex h-9 items-center rounded-md border bg-muted/40 px-3 text-sm font-medium"
                >
                    {{
                        salesman
                            ? `${salesman.code} — ${salesman.name}`
                            : 'Akun belum terhubung ke salesman ERP'
                    }}
                </p>
                <InputError :message="fieldError('salesman_id')" />
            </div>

            <div class="grid gap-2">
                <Label for="trans_date">Tanggal order</Label>
                <Input
                    id="trans_date"
                    type="date"
                    :model-value="form.trans_date"
                    :min="mode === 'create' ? minTransDate : undefined"
                    :max="maxTransDate"
                    required
                    :aria-invalid="
                        fieldError('trans_date') ? 'true' : undefined
                    "
                    @update:model-value="
                        form = { ...form, trans_date: String($event) }
                    "
                />
                <InputError :message="fieldError('trans_date')" />
            </div>

            <div class="grid gap-2">
                <Label for="require_date">Tanggal kebutuhan</Label>
                <Input
                    id="require_date"
                    type="date"
                    :model-value="form.require_date"
                    :min="form.trans_date"
                    required
                    :aria-invalid="
                        fieldError('require_date') ? 'true' : undefined
                    "
                    @update:model-value="
                        form = { ...form, require_date: String($event) }
                    "
                />
                <InputError :message="fieldError('require_date')" />
            </div>

            <div class="flex items-end pb-2">
                <Label
                    for="is_urgent"
                    class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2"
                >
                    <Checkbox
                        id="is_urgent"
                        :model-value="form.is_urgent"
                        @update:model-value="
                            form = { ...form, is_urgent: $event === true }
                        "
                    />
                    <span> Patas (mendesak) </span>
                </Label>
            </div>

            <div class="grid gap-2 sm:col-span-2 lg:col-span-4">
                <Label for="note">Catatan PO</Label>
                <Input
                    id="note"
                    :model-value="form.note"
                    maxlength="255"
                    placeholder="Opsional — catatan untuk MPC"
                    :aria-invalid="fieldError('note') ? 'true' : undefined"
                    @update:model-value="
                        form = { ...form, note: String($event) }
                    "
                />
                <InputError :message="fieldError('note')" />
            </div>
        </section>

        <!-- Grid customer × kadar -->
        <section aria-labelledby="order-grid-title" class="space-y-3">
            <div class="flex items-baseline justify-between gap-2">
                <h2 id="order-grid-title" class="font-semibold">
                    Jumlah order
                </h2>
                <p class="text-xs text-muted-foreground">
                    Kosongkan sel yang tidak dipesan. Kadar bercoret belum
                    tersedia.
                </p>
            </div>
            <OrderGridEditor
                v-model:lines="lines"
                :rows="rows"
                :carats="carats"
                :available-carat-ids="product?.carat_ids ?? []"
                :sepuh="sepuh"
                :max-qty="settings.max_qty_per_cell"
                :errors="errors.rows"
                :disabled="product === null"
            />
            <p v-if="product === null" class="text-sm text-muted-foreground">
                Pilih produk dulu agar kolom kadar yang tersedia bisa diisi.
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
                <DialogTitle>
                    {{
                        mode === 'edit'
                            ? `Simpan perubahan ${orderNumber ?? 'PO'}?`
                            : 'Kirim PO ini?'
                    }}
                </DialogTitle>
                <DialogDescription>
                    Periksa ringkasan berikut.
                    <template v-if="mode === 'create' && offline">
                        Perangkat sedang offline — PO disimpan di antrean dan
                        dikirim otomatis saat online.
                    </template>
                    <template v-else-if="mode === 'create'">
                        Setelah terkirim, PO berstatus Aktif dan menunggu
                        persetujuan MPC.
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
                <dt class="text-muted-foreground">Tanggal</dt>
                <dd>
                    {{ formatDate(form.trans_date) }} → butuh
                    {{ formatDate(form.require_date) }}
                </dd>
                <template v-if="form.is_urgent">
                    <dt class="text-muted-foreground">Patas</dt>
                    <dd
                        class="font-medium text-orange-700 dark:text-orange-400"
                    >
                        Ya, mendesak
                    </dd>
                </template>
                <template v-if="form.note.trim()">
                    <dt class="text-muted-foreground">Catatan</dt>
                    <dd>{{ form.note }}</dd>
                </template>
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
                                <span
                                    v-if="line.sepuh_id"
                                    class="block text-xs text-muted-foreground"
                                    >Sepuh:
                                    {{
                                        sepuhLabels[String(line.sepuh_id)]
                                    }}</span
                                >
                                <span
                                    v-if="line.note"
                                    class="block text-xs text-muted-foreground"
                                    >{{ line.note }}</span
                                >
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
