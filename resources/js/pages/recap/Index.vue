<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { FileDown, LayoutList, Search } from '@lucide/vue';
import { nextTick, reactive } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import OrderGridView from '@/components/orders/OrderGridView.vue';
import ProductCard from '@/components/orders/ProductCard.vue';
import StatusBadge from '@/components/orders/StatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatNumber, splitProductLabel } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show } from '@/routes/orders';
import { index, pdf } from '@/routes/recap';
import type { Carat, GridRow, Option, OrderStatus, Paginated } from '@/types';

type Filters = {
    q: string;
    from: string;
    to: string;
    status: string;
    product: string;
};

type Sheet = {
    key: string;
    label: string;
    photo_url: string | null;
    weight_min: number | null;
    weight_max: number | null;
    is_dc: boolean;
    platform_tray: number | null;
    min_order: number | null;
    carats: Carat[];
    groups: Array<{
        salesman_id: number;
        salesman_code: string;
        orders: string[];
        rows: GridRow[];
        total: number;
    }>;
    totals: Record<string, number> | number[];
    total: number;
    orders: Array<{
        ulid: string;
        number: string;
        salesman_code: string;
        status: OrderStatus;
        status_label: string;
    }>;
};

const props = defineProps<{
    filters: Filters;
    products: Paginated<{
        key: string;
        label: string;
        orders_count: number;
        total_qty: number;
    }>;
    selected: Sheet | null;
    statuses: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Rekap Produk', href: index() }],
    },
});

const filters = reactive<Filters>({ ...props.filters });

function query(extra: Partial<Filters> = {}): Record<string, string> {
    const result: Record<string, string> = {};

    for (const [key, value] of Object.entries({ ...filters, ...extra })) {
        if (value !== '') {
            result[key] = value;
        }
    }

    return result;
}

function apply(): void {
    filters.product = '';
    router.get(index.url(), query(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function select(key: string): void {
    filters.product = key;
    router.get(index.url(), query(), {
        preserveState: true,
        preserveScroll: true,
        only: ['selected', 'filters'],
        onSuccess: () => {
            void nextTick(() => {
                if (window.matchMedia('(max-width: 1023px)').matches) {
                    document
                        .getElementById('recap-sheet')
                        ?.scrollIntoView({ behavior: 'smooth' });
                }
            });
        },
    });
}

watchDebounced(() => filters.q, apply, { debounce: 400 });
</script>

<template>
    <Head title="Rekap Produk" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="Rekap per produk"
            description="Gabungan PO semua salesman per kartu produk — seperti lembar formulir order untuk MPC."
        />

        <form
            class="grid gap-3 rounded-xl border p-3 sm:grid-cols-2 lg:grid-cols-5"
            role="search"
            aria-label="Filter rekap"
            @submit.prevent="apply"
        >
            <div class="relative sm:col-span-2">
                <Label for="recap-q" class="sr-only">Cari produk</Label>
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    id="recap-q"
                    v-model="filters.q"
                    type="search"
                    class="pl-8"
                    placeholder="Cari produk, mis. GRKT 10417"
                />
            </div>
            <div class="flex items-center gap-2 sm:col-span-2">
                <Input
                    v-model="filters.from"
                    type="date"
                    aria-label="Dari tanggal"
                    @change="apply"
                />
                <span class="text-muted-foreground" aria-hidden="true">–</span>
                <Input
                    v-model="filters.to"
                    type="date"
                    :min="filters.from || undefined"
                    aria-label="Sampai tanggal"
                    @change="apply"
                />
            </div>
            <NativeSelect
                v-model="filters.status"
                :options="statuses"
                aria-label="Status PO"
                @change="apply"
            />
        </form>

        <div class="grid gap-6 lg:grid-cols-[340px_minmax(0,1fr)]">
            <section aria-labelledby="product-list-title" class="space-y-3">
                <h2 id="product-list-title" class="text-sm font-semibold">
                    Produk ({{ formatNumber(products.total) }})
                </h2>
                <EmptyState
                    v-if="products.data.length === 0"
                    :icon="LayoutList"
                    title="Tidak ada PO"
                    description="Tidak ada PO Aktif/Posting pada periode ini."
                />
                <ul v-else class="divide-y rounded-xl border">
                    <li v-for="product in products.data" :key="product.key">
                        <button
                            type="button"
                            :class="
                                cn(
                                    'flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left transition-colors hover:bg-muted/40',
                                    filters.product === product.key &&
                                        'bg-muted font-medium',
                                )
                            "
                            :aria-pressed="filters.product === product.key"
                            @click="select(product.key)"
                        >
                            <span class="min-w-0">
                                <span class="block truncate text-sm">
                                    {{ splitProductLabel(product.label).main }}
                                    <span
                                        class="text-red-600 dark:text-red-400"
                                        >{{
                                            splitProductLabel(product.label)
                                                .size
                                        }}</span
                                    >
                                </span>
                                <span class="text-xs text-muted-foreground"
                                    >{{ product.orders_count }} PO</span
                                >
                            </span>
                            <span class="text-sm font-semibold tabular-nums">{{
                                formatNumber(product.total_qty)
                            }}</span>
                        </button>
                    </li>
                </ul>
                <Pagination :paginator="products" label="Halaman produk" />
            </section>

            <section
                id="recap-sheet"
                aria-label="Lembar rekap"
                class="space-y-4"
            >
                <EmptyState
                    v-if="selected === null"
                    :icon="LayoutList"
                    title="Pilih produk"
                    description="Pilih produk di daftar untuk melihat lembar rekap ADMIN × CUSTOMER × kadar."
                />
                <template v-else>
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <p class="text-sm text-muted-foreground">
                            Periode {{ formatDate(filters.from) }} –
                            {{ formatDate(filters.to) }}
                        </p>
                        <Button variant="outline" size="sm" as-child>
                            <a
                                :href="pdf.url({ query: query() })"
                                target="_blank"
                                rel="noopener"
                            >
                                <FileDown />
                                Cetak PDF
                            </a>
                        </Button>
                    </div>

                    <Card>
                        <CardContent>
                            <ProductCard
                                :label="selected.label"
                                :photo-url="selected.photo_url"
                                :weight-min="selected.weight_min"
                                :weight-max="selected.weight_max"
                                :is-dc="selected.is_dc"
                                :platform-tray="selected.platform_tray"
                                :min-order="selected.min_order"
                            />
                        </CardContent>
                    </Card>

                    <OrderGridView
                        :carats="selected.carats"
                        :groups="selected.groups"
                        :totals="selected.totals"
                        :total="selected.total"
                    />

                    <div class="space-y-2">
                        <h3 class="text-sm font-semibold">
                            PO dalam rekap ({{ selected.orders.length }})
                        </h3>
                        <ul class="flex flex-wrap gap-2">
                            <li
                                v-for="order in selected.orders"
                                :key="order.ulid"
                            >
                                <Link
                                    :href="show(order.ulid)"
                                    class="inline-flex items-center gap-2 rounded-lg border px-2.5 py-1.5 text-xs hover:bg-muted/40"
                                >
                                    <span class="font-medium">{{
                                        order.number
                                    }}</span>
                                    <span class="text-muted-foreground">{{
                                        order.salesman_code
                                    }}</span>
                                    <StatusBadge
                                        :status="order.status"
                                        :label="order.status_label"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </div>
                </template>
            </section>
        </div>
    </div>
</template>
