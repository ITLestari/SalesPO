<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CircleAlert, RotateCcw } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import OrderForm from '@/components/orders/OrderForm.vue';
import type { OrderHeaderForm } from '@/components/orders/OrderForm.vue';
import StatusBadge from '@/components/orders/StatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { ApiError, api } from '@/lib/api';
import {
    emptyErrors,
    fromPayloadLines,
    gridRows,
    hasMappedErrors,
    mapServerErrors,
    toPayloadLines,
} from '@/lib/orderForm';
import type { MappedErrors } from '@/lib/orderForm';
import { syncState } from '@/lib/sync';
import { edit, index, show, update } from '@/routes/orders';
import type {
    CatalogProduct,
    OrderDetail,
    OrderLine,
    OrderSummary,
    ReferenceData,
} from '@/types';

/**
 * Ubah PO (status Aktif) — hanya online karena memakai kunci optimistik (versi).
 */
const props = defineProps<{
    order: OrderDetail;
    form: {
        version: number;
        trans_date: string;
        require_date: string;
        is_urgent: boolean;
        note: string;
        lines: OrderLine[];
    };
    product: CatalogProduct;
    reference: ReferenceData;
}>();

defineOptions({
    layout: (page: { order: OrderDetail }) => ({
        breadcrumbs: [
            { title: 'Purchase Order', href: index() },
            { title: page.order.number, href: show(page.order.ulid) },
            { title: 'Ubah', href: edit(page.order.ulid) },
        ],
    }),
});

const header = ref<OrderHeaderForm>({
    salesman_id: props.order.salesman_id,
    trans_date: props.form.trans_date,
    require_date: props.form.require_date,
    is_urgent: props.form.is_urgent,
    note: props.form.note ?? '',
});
const lines = ref(fromPayloadLines(props.form.lines));
const errors = ref<MappedErrors>(emptyErrors());
const submitting = ref(false);
const conflict = ref<string | null>(null);

async function submit(): Promise<void> {
    submitting.value = true;
    errors.value = emptyErrors();
    conflict.value = null;

    const payloadLines = toPayloadLines(
        lines.value,
        gridRows(
            props.reference.customers,
            props.order.salesman_id,
            props.reference.settings.stock_code,
        ),
        { onlyWithQty: true },
    );

    try {
        const response = await api<{
            data: OrderSummary & { url: string; version: number };
        }>(update.url(props.order.ulid), {
            method: 'PUT',
            body: {
                version: props.form.version,
                trans_date: header.value.trans_date,
                require_date: header.value.require_date,
                is_urgent: header.value.is_urgent,
                note: header.value.note.trim(),
                lines: payloadLines,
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
            const mapped = mapServerErrors(error.errors, payloadLines);

            if (!hasMappedErrors(mapped)) {
                mapped.general.push(error.message);
            }

            errors.value = mapped;

            return;
        }

        toast.error(error.message);
    } finally {
        submitting.value = false;
    }
}

function reload(): void {
    router.visit(edit(props.order.ulid), { preserveScroll: false });
}
</script>

<template>
    <Head :title="`Ubah ${order.number}`" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :title="`Ubah ${order.number}`"
            description="Perubahan hanya bisa disimpan saat online selama PO masih berstatus Aktif."
        >
            <template #meta>
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <StatusBadge :status="order.status" />
                    <span class="text-xs text-muted-foreground"
                        >Versi {{ form.version }}</span
                    >
                </div>
            </template>
            <template #actions>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="show(order.ulid)">Batal</Link>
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

        <OrderForm
            v-model:form="header"
            v-model:lines="lines"
            mode="edit"
            :product="product"
            :salesmen="reference.salesmen"
            :can-choose-salesman="false"
            :customers="reference.customers"
            :carats="reference.carats"
            :sepuh="reference.sepuh"
            :settings="reference.settings"
            :errors="errors"
            :submitting="submitting"
            :order-number="order.number"
            @submit="submit"
        />
    </div>
</template>
