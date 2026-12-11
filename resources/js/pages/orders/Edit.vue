<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CircleAlert, RotateCcw, Save } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import ProductCard from '@/components/orders/ProductCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { ApiError, api } from '@/lib/api';
import { formatDateTime, formatNumber } from '@/lib/format';
import { parseQty } from '@/lib/orderForm';
import { syncState } from '@/lib/sync';
import { edit, index, show, update } from '@/routes/orders';
import type {
    Carat,
    CaratQuantities,
    OrderDetail,
    OrderSettings,
    OrderSummary,
} from '@/types';

/**
 * Ubah PO: hanya qty per kadar (produk, salesman, customer, dan tanggal order tetap).
 * Hanya online karena memakai kunci optimistik (versi = hash isi PO).
 */
const props = defineProps<{
    order: OrderDetail;
    form: {
        version: string;
        qty: CaratQuantities;
    };
    carats: Carat[];
    settings: OrderSettings;
}>();

defineOptions({
    layout: (page: { order: OrderDetail }) => ({
        breadcrumbs: [
            { title: 'Purchase Order', href: index() },
            { title: `PO ${page.order.number}`, href: show(page.order.id) },
            { title: 'Ubah', href: edit(page.order.id) },
        ],
    }),
});

const qty = ref<Record<string, number | null>>(
    Object.fromEntries(
        props.carats.map((carat) => {
            const value = props.form.qty[String(carat.id)] ?? 0;

            return [String(carat.id), value > 0 ? value : null];
        }),
    ),
);
const errors = ref<Record<string, string>>({});
const submitting = ref(false);
const conflict = ref<string | null>(null);

const total = computed(() =>
    Object.values(qty.value).reduce<number>(
        (sum, value) => sum + (value ?? 0),
        0,
    ),
);

const generalErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([key]) => !/^qty\.\d+$/.test(key))
        .map(([, message]) => message),
);

function setQty(caratId: number, raw: string): void {
    qty.value = {
        ...qty.value,
        [String(caratId)]: parseQty(raw, props.settings.max_qty_per_cell),
    };
}

async function submit(): Promise<void> {
    errors.value = {};
    conflict.value = null;

    if (total.value === 0) {
        errors.value = {
            qty: 'Isi minimal satu jumlah order (qty lebih dari 0). Untuk membatalkan PO, hapus PO dari halaman detail.',
        };

        return;
    }

    submitting.value = true;

    try {
        const response = await api<{
            data: OrderSummary & { url: string; version: string };
        }>(update.url(props.order.id), {
            method: 'PUT',
            body: {
                version: props.form.version,
                qty: Object.fromEntries(
                    props.carats.map((carat) => [
                        String(carat.id),
                        qty.value[String(carat.id)] ?? 0,
                    ]),
                ),
            },
            timeout: 30_000,
        });

        toast.success(`PO ${response.data.data.number} berhasil diperbarui.`);
        router.visit(response.data.data.url);
    } catch (error) {
        if (!(error instanceof ApiError)) {
            toast.error('Perubahan gagal disimpan. Coba lagi.');

            return;
        }

        if (error.status === 409) {
            conflict.value = error.message;

            return;
        }

        if (error.status === 422) {
            errors.value =
                Object.keys(error.errors).length > 0
                    ? error.errors
                    : { qty: error.message };

            return;
        }

        toast.error(error.message);
    } finally {
        submitting.value = false;
    }
}

function reload(): void {
    router.visit(edit(props.order.id), { preserveScroll: false });
}
</script>

<template>
    <Head :title="`Ubah PO ${order.number}`" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :title="`Ubah PO ${order.number}`"
            description="Hanya jumlah order per kadar yang bisa diubah. Perubahan disimpan saat online."
        >
            <template #actions>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="show(order.id)">Batal</Link>
                </Button>
            </template>
        </PageHeader>

        <Alert v-if="conflict" variant="destructive">
            <CircleAlert />
            <AlertTitle>PO sudah berubah</AlertTitle>
            <AlertDescription>
                <p>{{ conflict }}</p>
                <Button size="sm" class="mt-3" @click="reload">
                    <RotateCcw />
                    Muat versi terbaru
                </Button>
            </AlertDescription>
        </Alert>

        <Alert v-if="!syncState.online" variant="destructive">
            <CircleAlert />
            <AlertTitle>Perangkat offline</AlertTitle>
            <AlertDescription>
                Perubahan PO yang sudah terkirim membutuhkan koneksi. Tunggu
                sampai online lalu simpan.
            </AlertDescription>
        </Alert>

        <Alert v-if="generalErrors.length > 0" variant="destructive">
            <CircleAlert />
            <AlertTitle>Perubahan belum bisa disimpan</AlertTitle>
            <AlertDescription>
                <ul class="list-inside list-disc space-y-0.5">
                    <li v-for="message in generalErrors" :key="message">
                        {{ message }}
                    </li>
                </ul>
            </AlertDescription>
        </Alert>

        <Card>
            <CardContent class="flex flex-col gap-4">
                <ProductCard
                    compact
                    :label="order.product.label"
                    :product-id="order.product.id"
                    :photo-url="order.product.photo_url"
                    :platform="order.product.platform"
                />
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                    <dt class="text-muted-foreground">ADMIN</dt>
                    <dd class="font-medium">{{ order.salesman_code }}</dd>
                    <dt class="text-muted-foreground">Customer</dt>
                    <dd class="font-medium">{{ order.customer_label }}</dd>
                    <dt class="text-muted-foreground">Tanggal order</dt>
                    <dd>{{ formatDateTime(order.created_at) }}</dd>
                    <dt class="text-muted-foreground">Dibuat oleh</dt>
                    <dd>{{ order.created_by }}</dd>
                </dl>
            </CardContent>
        </Card>

        <form class="space-y-4" novalidate @submit.prevent="submit">
            <fieldset class="space-y-3">
                <legend class="font-semibold">Jumlah order</legend>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <label
                        v-for="carat in carats"
                        :key="carat.id"
                        class="flex flex-col gap-1"
                    >
                        <span
                            class="flex items-center gap-1.5 text-sm font-semibold"
                        >
                            <span
                                class="inline-block size-2.5 rounded-full"
                                :style="{ backgroundColor: carat.color }"
                                aria-hidden="true"
                            />
                            {{ carat.code }}
                        </span>
                        <input
                            :value="qty[String(carat.id)] ?? ''"
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            autocomplete="off"
                            :maxlength="
                                String(settings.max_qty_per_cell).length
                            "
                            placeholder="0"
                            :aria-label="`Jumlah ${carat.code}`"
                            :aria-invalid="
                                errors[`qty.${carat.id}`] ? 'true' : undefined
                            "
                            class="h-11 w-full rounded-md border border-input bg-transparent px-2 text-center text-base tabular-nums shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30"
                            @input="
                                setQty(
                                    carat.id,
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                            @focus="
                                ($event.target as HTMLInputElement).select()
                            "
                        />
                        <InputError :message="errors[`qty.${carat.id}`]" />
                    </label>
                </div>
            </fieldset>

            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3"
            >
                <p class="text-sm">
                    <span class="text-muted-foreground">Total</span>
                    <span class="ml-1 text-lg font-semibold tabular-nums">{{
                        formatNumber(total)
                    }}</span>
                    <span class="ml-1 text-muted-foreground">pcs</span>
                </p>
                <Button type="submit" :disabled="submitting">
                    <Spinner v-if="submitting" />
                    <Save v-else />
                    Simpan perubahan
                </Button>
            </div>
        </form>
    </div>
</template>
