<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { ClipboardList, FilePlus2, Search, X, Zap } from '@lucide/vue';
import { computed, reactive } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import ErpStatusBadge from '@/components/orders/ErpStatusBadge.vue';
import StatusBadge from '@/components/orders/StatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate, formatNumber, splitProductLabel } from '@/lib/format';
import { create, index, show } from '@/routes/orders';
import type { Option, OrderSummary, Paginated } from '@/types';

type Filters = {
    q: string;
    status: string;
    erp: string;
    from: string;
    to: string;
    salesman: string;
};

const props = defineProps<{
    orders: Paginated<OrderSummary>;
    filters: Filters;
    statuses: Option[];
    salesmen: Option[];
    canCreate: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Purchase Order', href: index() }],
    },
});

const filters = reactive<Filters>({ ...props.filters });

const erpOptions: Option[] = [
    { value: 'queued', label: 'Antre ke ERP' },
    { value: 'delivered', label: 'Diambil ERP' },
    { value: 'accepted', label: 'Diterima ERP' },
    { value: 'rejected', label: 'Ditolak ERP' },
];

const activeFilterCount = computed(
    () =>
        ['status', 'erp', 'from', 'to', 'salesman'].filter(
            (key) => filters[key as keyof Filters] !== '',
        ).length,
);

function apply(): void {
    const query: Record<string, string> = {};

    for (const [key, value] of Object.entries(filters)) {
        if (value !== '') {
            query[key] = value;
        }
    }

    router.get(index.url(), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['orders', 'filters'],
    });
}

function reset(): void {
    Object.assign(filters, {
        q: '',
        status: '',
        erp: '',
        from: '',
        to: '',
        salesman: '',
    });
    apply();
}

watchDebounced(() => filters.q, apply, { debounce: 400 });
</script>

<template>
    <Head title="Purchase Order" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="Purchase Order"
            description="Daftar PO sesuai hak akses Anda. Status A = Aktif, P = Posting, C = Batal."
        >
            <template #actions>
                <Button v-if="canCreate" as-child>
                    <Link :href="create()">
                        <FilePlus2 />
                        Buat PO
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <form
            class="grid gap-3 rounded-xl border p-3 sm:grid-cols-2 lg:grid-cols-6"
            role="search"
            aria-label="Filter PO"
            @submit.prevent="apply"
        >
            <div class="relative sm:col-span-2 lg:col-span-2">
                <Label for="q" class="sr-only">Cari</Label>
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    id="q"
                    v-model="filters.q"
                    type="search"
                    class="pl-8"
                    placeholder="Cari nomor PO / produk…"
                />
            </div>
            <div>
                <Label for="status" class="sr-only">Status</Label>
                <NativeSelect
                    id="status"
                    v-model="filters.status"
                    :options="statuses"
                    placeholder="Semua status"
                    @change="apply"
                />
            </div>
            <div>
                <Label for="erp" class="sr-only">Status ERP</Label>
                <NativeSelect
                    id="erp"
                    v-model="filters.erp"
                    :options="erpOptions"
                    placeholder="Semua status ERP"
                    @change="apply"
                />
            </div>
            <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-2">
                <Label for="from" class="sr-only">Dari tanggal</Label>
                <Input
                    id="from"
                    v-model="filters.from"
                    type="date"
                    aria-label="Dari tanggal"
                    @change="apply"
                />
                <span class="text-muted-foreground" aria-hidden="true">–</span>
                <Label for="to" class="sr-only">Sampai tanggal</Label>
                <Input
                    id="to"
                    v-model="filters.to"
                    type="date"
                    :min="filters.from || undefined"
                    aria-label="Sampai tanggal"
                    @change="apply"
                />
            </div>
            <div v-if="salesmen.length > 0" class="sm:col-span-1 lg:col-span-2">
                <Label for="salesman" class="sr-only">Salesman</Label>
                <NativeSelect
                    id="salesman"
                    v-model="filters.salesman"
                    :options="salesmen"
                    placeholder="Semua salesman"
                    @change="apply"
                />
            </div>
            <div
                v-if="activeFilterCount > 0 || filters.q"
                class="flex items-center sm:col-span-1"
            >
                <Button type="button" variant="ghost" size="sm" @click="reset">
                    <X />
                    Reset filter
                </Button>
            </div>
        </form>

        <EmptyState
            v-if="orders.data.length === 0"
            :icon="ClipboardList"
            title="Belum ada PO"
            :description="
                activeFilterCount > 0 || filters.q
                    ? 'Tidak ada PO yang cocok dengan filter.'
                    : 'PO yang Anda buat akan tampil di sini.'
            "
        >
            <Button v-if="canCreate" as-child>
                <Link :href="create()">
                    <FilePlus2 />
                    Buat PO
                </Link>
            </Button>
        </EmptyState>

        <template v-else>
            <!-- Desktop -->
            <div class="hidden overflow-x-auto rounded-xl border md:block">
                <table class="w-full text-sm">
                    <thead class="bg-muted/60 text-left text-xs uppercase">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">No. PO</th>
                            <th scope="col" class="px-4 py-2.5">Tanggal</th>
                            <th scope="col" class="px-4 py-2.5">Admin</th>
                            <th scope="col" class="px-4 py-2.5">Produk</th>
                            <th scope="col" class="px-4 py-2.5 text-right">
                                Total
                            </th>
                            <th scope="col" class="px-4 py-2.5">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="order in orders.data"
                            :key="order.ulid"
                            class="border-t hover:bg-muted/30"
                        >
                            <td class="px-4 py-2.5 font-medium">
                                <Link
                                    :href="show(order.ulid)"
                                    class="underline-offset-4 hover:underline"
                                >
                                    {{ order.number }}
                                </Link>
                                <Zap
                                    v-if="order.is_urgent"
                                    class="ml-1 inline size-3.5 text-orange-600"
                                    aria-label="Patas"
                                />
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                {{ formatDate(order.trans_date) }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{ order.salesman_code }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{
                                    splitProductLabel(order.product_label).main
                                }}
                                <span class="text-red-600 dark:text-red-400">{{
                                    splitProductLabel(order.product_label).size
                                }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-right tabular-nums">
                                {{ formatNumber(order.total_qty) }}
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="flex flex-wrap gap-1">
                                    <StatusBadge
                                        :status="order.status"
                                        :label="order.status_label"
                                    />
                                    <ErpStatusBadge
                                        :status="order.erp_status"
                                        :label="order.erp_status_label"
                                    />
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Ponsel -->
            <ul class="space-y-2 md:hidden">
                <li v-for="order in orders.data" :key="order.ulid">
                    <Link
                        :href="show(order.ulid)"
                        class="block rounded-xl border p-3 transition-colors hover:bg-muted/30"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-semibold">
                                    {{ order.number }}
                                    <Zap
                                        v-if="order.is_urgent"
                                        class="inline size-3.5 text-orange-600"
                                        aria-label="Patas"
                                    />
                                </p>
                                <p class="truncate text-sm">
                                    {{
                                        splitProductLabel(order.product_label)
                                            .main
                                    }}
                                    <span
                                        class="text-red-600 dark:text-red-400"
                                        >{{
                                            splitProductLabel(
                                                order.product_label,
                                            ).size
                                        }}</span
                                    >
                                </p>
                            </div>
                            <StatusBadge
                                :status="order.status"
                                :label="order.status_label"
                            />
                        </div>
                        <div
                            class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                        >
                            <span>{{ formatDate(order.trans_date) }}</span>
                            <span>{{ order.salesman_code }}</span>
                            <span class="font-medium text-foreground"
                                >{{ formatNumber(order.total_qty) }} pcs</span
                            >
                            <ErpStatusBadge
                                :status="order.erp_status"
                                :label="order.erp_status_label"
                            />
                        </div>
                    </Link>
                </li>
            </ul>

            <Pagination :paginator="orders" label="Halaman daftar PO" />
        </template>
    </div>
</template>
