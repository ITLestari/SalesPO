<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CircleAlert, FileDown, Info, Pencil, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import OrderGridView from '@/components/orders/OrderGridView.vue';
import ProductCard from '@/components/orders/ProductCard.vue';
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
import { Spinner } from '@/components/ui/spinner';
import { ApiError, api } from '@/lib/api';
import { formatDateTime, formatNumber } from '@/lib/format';
import { destroy, edit, index, pdf, show } from '@/routes/orders';
import type { Carat, GridRow, OrderDetail } from '@/types';

const props = defineProps<{
    order: OrderDetail;
    grid: {
        carats: Carat[];
        salesman_code: string;
        rows: GridRow[];
        totals: Record<string, number> | number[];
    };
    can: {
        update: boolean;
        delete: boolean;
    };
}>();

defineOptions({
    layout: (page: { order: OrderDetail }) => ({
        breadcrumbs: [
            { title: 'Purchase Order', href: index() },
            { title: `PO ${page.order.number}`, href: show(page.order.id) },
        ],
    }),
});

const deleteOpen = ref(false);
const deleting = ref(false);
const deleteError = ref<string | null>(null);

const groups = computed(() => [
    {
        salesman_code: props.grid.salesman_code,
        rows: props.grid.rows,
        total: props.order.total_qty,
    },
]);

async function deleteOrder(): Promise<void> {
    deleting.value = true;
    deleteError.value = null;

    try {
        const response = await api<{ message: string; url: string }>(
            destroy.url(props.order.id),
            {
                method: 'DELETE',
                body: { version: props.order.version },
            },
        );

        deleteOpen.value = false;
        toast.success(response.data.message);
        router.visit(response.data.url);
    } catch (error) {
        deleteError.value =
            error instanceof ApiError
                ? error.message
                : 'PO gagal dihapus. Coba lagi.';
    } finally {
        deleting.value = false;
    }
}

function reload(): void {
    deleteOpen.value = false;
    router.reload();
}
</script>

<template>
    <Head :title="`PO ${order.number}`" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-6">
        <PageHeader :title="`PO ${order.number}`">
            <template #meta>
                <p class="pt-1 text-sm text-muted-foreground">
                    {{ formatDateTime(order.created_at) }} · dibuat oleh
                    {{ order.created_by }}
                </p>
            </template>
            <template #actions>
                <Button variant="outline" size="sm" as-child>
                    <a :href="pdf.url(order.id)" target="_blank" rel="noopener">
                        <FileDown />
                        PDF
                    </a>
                </Button>
                <Button v-if="can.update" variant="outline" size="sm" as-child>
                    <Link :href="edit(order.id)">
                        <Pencil />
                        Ubah
                    </Link>
                </Button>
                <Button
                    v-if="can.delete"
                    variant="outline"
                    size="sm"
                    class="text-red-700 hover:text-red-800 dark:text-red-400"
                    @click="deleteOpen = true"
                >
                    <Trash2 />
                    Hapus
                </Button>
            </template>
        </PageHeader>

        <Alert v-if="!can.update && !can.delete">
            <Info />
            <AlertTitle>PO tidak dapat diubah lagi oleh sales</AlertTitle>
            <AlertDescription>
                Sales hanya dapat mengubah atau menghapus PO pada hari yang sama
                dengan tanggal order. Hubungi MPC bila perlu perubahan.
            </AlertDescription>
        </Alert>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <Card>
                <CardContent>
                    <ProductCard
                        :label="order.product.label"
                        :product-id="order.product.id"
                        :photo-url="order.product.photo_url"
                        :platform="order.product.platform"
                    />
                    <p
                        v-if="!order.product.is_active"
                        class="mt-3 text-center text-xs text-muted-foreground"
                    >
                        Produk ini sudah tidak aktif di katalog.
                    </p>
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
                        <dt class="text-muted-foreground">No. PO</dt>
                        <dd class="font-medium tabular-nums">
                            {{ order.number }}
                        </dd>
                        <dt class="text-muted-foreground">ADMIN</dt>
                        <dd class="font-medium">{{ order.salesman_code }}</dd>
                        <dt class="text-muted-foreground">Customer</dt>
                        <dd class="font-medium">{{ order.customer_label }}</dd>
                        <dt class="text-muted-foreground">Tanggal order</dt>
                        <dd>{{ formatDateTime(order.created_at) }}</dd>
                        <dt class="text-muted-foreground">Dibuat oleh</dt>
                        <dd>{{ order.created_by }}</dd>
                        <dt class="text-muted-foreground">Total</dt>
                        <dd class="font-semibold">
                            {{ formatNumber(order.total_qty) }} pcs
                        </dd>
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
    </div>

    <Dialog v-model:open="deleteOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Hapus PO {{ order.number }}?</DialogTitle>
                <DialogDescription>
                    PO dihapus permanen dari SalesPO dan tidak bisa
                    dikembalikan. Pastikan PO ini belum diproses MPC di ERP.
                </DialogDescription>
            </DialogHeader>
            <p class="text-sm">
                {{ order.product_label }} · {{ order.salesman_code }} ·
                {{ order.customer_label }} ·
                <b>{{ formatNumber(order.total_qty) }} pcs</b>
            </p>
            <Alert v-if="deleteError" variant="destructive">
                <CircleAlert />
                <AlertTitle>PO belum terhapus</AlertTitle>
                <AlertDescription>
                    <p>{{ deleteError }}</p>
                    <Button
                        size="sm"
                        variant="outline"
                        class="mt-3"
                        @click="reload"
                    >
                        Muat ulang data PO
                    </Button>
                </AlertDescription>
            </Alert>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="deleteOpen = false">
                    Kembali
                </Button>
                <Button
                    variant="destructive"
                    :disabled="deleting"
                    @click="deleteOrder"
                >
                    <Spinner v-if="deleting" />
                    <Trash2 v-else />
                    Hapus PO
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
