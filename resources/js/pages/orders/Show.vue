<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Ban,
    CircleAlert,
    CircleCheck,
    FileDown,
    History,
    Pencil,
    RotateCw,
    Zap,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import ErpStatusBadge from '@/components/orders/ErpStatusBadge.vue';
import OrderGridView from '@/components/orders/OrderGridView.vue';
import ProductCard from '@/components/orders/ProductCard.vue';
import StatusBadge from '@/components/orders/StatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { formatDate, formatDateTime, formatNumber } from '@/lib/format';
import { auditEventLabel } from '@/lib/labels';
import { requeue } from '@/routes/admin/orders';
import { approve, cancel, edit, index, pdf, show } from '@/routes/orders';
import type { Carat, GridRow, HistoryEntry, OrderDetail } from '@/types';

const props = defineProps<{
    order: OrderDetail;
    grid: {
        carats: Carat[];
        rows: GridRow[];
        totals: Record<string, number> | number[];
    };
    history: HistoryEntry[];
    can: {
        update: boolean;
        cancel: boolean;
        approve: boolean;
        requeue: boolean;
    };
}>();

defineOptions({
    layout: (page: { order: OrderDetail }) => ({
        breadcrumbs: [
            { title: 'Purchase Order', href: index() },
            { title: page.order.number, href: show(page.order.ulid) },
        ],
    }),
});

const approveOpen = ref(false);
const cancelOpen = ref(false);
const approving = ref(false);
const requeueing = ref(false);

const cancelForm = useForm({
    reason: '',
    version: props.order.version,
});

const groups = computed(() => [
    {
        salesman_code: props.order.salesman_code,
        rows: props.grid.rows,
        total: props.order.total_qty,
    },
]);

function approveOrder(): void {
    approving.value = true;
    router.post(
        approve.url(props.order.ulid),
        { version: props.order.version },
        {
            preserveScroll: true,
            onFinish: () => {
                approving.value = false;
                approveOpen.value = false;
            },
        },
    );
}

function cancelOrder(): void {
    cancelForm.version = props.order.version;
    cancelForm.post(cancel.url(props.order.ulid), {
        preserveScroll: true,
        onSuccess: () => {
            cancelOpen.value = false;
            cancelForm.reset();
        },
    });
}

function requeueOrder(): void {
    requeueing.value = true;
    router.post(
        requeue.url(props.order.ulid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                requeueing.value = false;
            },
        },
    );
}

function describeChange(entry: HistoryEntry): string | null {
    if (entry.event === 'purchase_order.cancelled') {
        const reason = entry.new?.reason;

        return typeof reason === 'string' ? `Alasan: ${reason}` : null;
    }

    if (
        entry.event === 'purchase_order.erp_accepted' ||
        entry.event === 'purchase_order.erp_rejected'
    ) {
        const reference = entry.new?.erp_reference;
        const message = entry.new?.erp_message;

        return (
            [
                typeof reference === 'string' ? `Ref ERP: ${reference}` : null,
                typeof message === 'string' ? message : null,
            ]
                .filter(Boolean)
                .join(' · ') || null
        );
    }

    if (entry.event === 'purchase_order.updated') {
        const before = entry.old?.total_qty;
        const after = entry.new?.total_qty;

        return typeof before === 'number' &&
            typeof after === 'number' &&
            before !== after
            ? `Total ${formatNumber(before)} → ${formatNumber(after)} pcs`
            : null;
    }

    return null;
}
</script>

<template>
    <Head :title="order.number" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader :title="order.number">
            <template #meta>
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <StatusBadge
                        :status="order.status"
                        :label="order.status_label"
                    />
                    <ErpStatusBadge
                        :status="order.erp_status"
                        :label="order.erp_status_label"
                    />
                    <span
                        v-if="order.is_urgent"
                        class="inline-flex items-center gap-1 rounded-full border border-orange-300 bg-orange-50 px-2 py-0.5 text-xs font-semibold text-orange-800 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-200"
                    >
                        <Zap class="size-3.5" aria-hidden="true" />
                        Patas
                    </span>
                </div>
            </template>
            <template #actions>
                <Button variant="outline" size="sm" as-child>
                    <a
                        :href="pdf.url(order.ulid)"
                        target="_blank"
                        rel="noopener"
                    >
                        <FileDown />
                        PDF
                    </a>
                </Button>
                <Button v-if="can.update" variant="outline" size="sm" as-child>
                    <Link :href="edit(order.ulid)">
                        <Pencil />
                        Ubah
                    </Link>
                </Button>
                <Button
                    v-if="can.cancel"
                    variant="outline"
                    size="sm"
                    class="text-red-700 hover:text-red-800 dark:text-red-400"
                    @click="cancelOpen = true"
                >
                    <Ban />
                    Batalkan
                </Button>
                <Button
                    v-if="can.approve"
                    size="sm"
                    @click="approveOpen = true"
                >
                    <CircleCheck />
                    Setujui (Posting)
                </Button>
                <Button
                    v-if="can.requeue"
                    size="sm"
                    variant="secondary"
                    :disabled="requeueing"
                    @click="requeueOrder"
                >
                    <Spinner v-if="requeueing" />
                    <RotateCw v-else />
                    Kirim ulang ke ERP
                </Button>
            </template>
        </PageHeader>

        <Alert v-if="order.status === 'C'" variant="destructive">
            <Ban />
            <AlertTitle>PO dibatalkan</AlertTitle>
            <AlertDescription>
                <p>
                    Oleh {{ order.cancelled_by ?? '-' }} pada
                    {{ formatDateTime(order.cancelled_at) }}.
                </p>
                <p v-if="order.cancel_reason">
                    Alasan: {{ order.cancel_reason }}
                </p>
            </AlertDescription>
        </Alert>

        <Alert v-if="order.erp_status === 'rejected'" variant="destructive">
            <CircleAlert />
            <AlertTitle>Ditolak ERP</AlertTitle>
            <AlertDescription>
                <p>
                    {{ order.erp_message ?? 'ERP tidak menyertakan alasan.' }}
                </p>
                <p v-if="can.requeue">
                    Perbaiki data master di ERP bila perlu, lalu kirim ulang.
                </p>
            </AlertDescription>
        </Alert>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <Card>
                <CardContent>
                    <ProductCard
                        :label="order.product.label"
                        :photo-url="order.product.photo_url"
                        :weight-min="order.product.weight_min"
                        :weight-max="order.product.weight_max"
                        :is-dc="order.product.is_dc"
                        :platform-tray="order.product.platform_tray"
                        :min-order="order.product.min_order"
                    />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Data PO</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm"
                    >
                        <dt class="text-muted-foreground">ADMIN</dt>
                        <dd class="font-medium">{{ order.salesman_code }}</dd>
                        <dt class="text-muted-foreground">Tanggal</dt>
                        <dd>{{ formatDate(order.trans_date) }}</dd>
                        <dt class="text-muted-foreground">Kebutuhan</dt>
                        <dd>{{ formatDate(order.require_date) }}</dd>
                        <dt class="text-muted-foreground">Total</dt>
                        <dd class="font-semibold">
                            {{ formatNumber(order.total_qty) }} pcs
                        </dd>
                        <template v-if="order.note">
                            <dt class="text-muted-foreground">Catatan</dt>
                            <dd>{{ order.note }}</dd>
                        </template>
                        <dt class="text-muted-foreground">Dibuat</dt>
                        <dd>
                            {{ order.created_by }}
                            <span class="block text-xs text-muted-foreground">{{
                                formatDateTime(order.submitted_at)
                            }}</span>
                        </dd>
                        <template v-if="order.approved_by">
                            <dt class="text-muted-foreground">Disetujui</dt>
                            <dd>
                                {{ order.approved_by }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        formatDateTime(order.approved_at)
                                    }}</span
                                >
                            </dd>
                        </template>
                        <template v-if="order.erp_reference">
                            <dt class="text-muted-foreground">Ref ERP</dt>
                            <dd class="font-mono text-xs">
                                {{ order.erp_reference }}
                            </dd>
                        </template>
                    </dl>
                </CardContent>
            </Card>
        </div>

        <section aria-labelledby="grid-title" class="space-y-3">
            <h2 id="grid-title" class="font-semibold">Rincian order</h2>
            <OrderGridView
                :carats="grid.carats"
                :groups="groups"
                :totals="grid.totals"
                :total="order.total_qty"
            />
        </section>

        <section aria-labelledby="history-title" class="space-y-3">
            <h2
                id="history-title"
                class="flex items-center gap-2 font-semibold"
            >
                <History class="size-4" aria-hidden="true" />
                Riwayat
            </h2>
            <ol class="space-y-3 border-l pl-4">
                <li v-for="entry in history" :key="entry.id" class="relative">
                    <span
                        class="absolute top-1.5 -left-[21px] size-2.5 rounded-full border-2 border-background bg-muted-foreground"
                        aria-hidden="true"
                    />
                    <p class="text-sm font-medium">
                        {{ auditEventLabel(entry.event) }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ entry.user }} · {{ formatDateTime(entry.at) }}
                    </p>
                    <p
                        v-if="describeChange(entry)"
                        class="mt-0.5 text-xs text-muted-foreground"
                    >
                        {{ describeChange(entry) }}
                    </p>
                </li>
                <li
                    v-if="history.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Belum ada riwayat.
                </li>
            </ol>
        </section>
    </div>

    <Dialog v-model:open="approveOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Setujui {{ order.number }}?</DialogTitle>
                <DialogDescription>
                    Status berubah menjadi Posting dan PO masuk antrean ke ERP.
                    PO yang sudah Posting tidak bisa diubah atau dibatalkan dari
                    SalesPO.
                </DialogDescription>
            </DialogHeader>
            <p class="text-sm">
                {{ order.product_label }} · {{ order.salesman_code }} ·
                <b>{{ formatNumber(order.total_qty) }} pcs</b>
            </p>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="approveOpen = false">
                    Kembali
                </Button>
                <Button :disabled="approving" @click="approveOrder">
                    <Spinner v-if="approving" />
                    <CircleCheck v-else />
                    Setujui
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="cancelOpen">
        <DialogContent>
            <form class="grid gap-4" @submit.prevent="cancelOrder">
                <DialogHeader>
                    <DialogTitle>Batalkan {{ order.number }}?</DialogTitle>
                    <DialogDescription>
                        PO berstatus Batal tidak diproses lebih lanjut dan tidak
                        dikirim ke ERP.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Label for="cancel-reason">Alasan pembatalan</Label>
                    <Input
                        id="cancel-reason"
                        v-model="cancelForm.reason"
                        v-focus
                        required
                        minlength="3"
                        maxlength="100"
                        placeholder="Mis. customer membatalkan pesanan"
                        :aria-invalid="
                            cancelForm.errors.reason ? 'true' : undefined
                        "
                    />
                    <InputError :message="cancelForm.errors.reason" />
                </div>
                <DialogFooter class="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="cancelOpen = false"
                    >
                        Kembali
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="cancelForm.processing"
                    >
                        <Spinner v-if="cancelForm.processing" />
                        <Ban v-else />
                        Batalkan PO
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
