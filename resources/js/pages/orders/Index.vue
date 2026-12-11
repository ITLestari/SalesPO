<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { ClipboardList, FilePlus2, Pencil, Search, X } from '@lucide/vue';
import { computed, reactive } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime, formatNumber, splitProductLabel } from '@/lib/format';
import { create, edit, index, show } from '@/routes/orders';
import type { Carat, Option, OrderListItem, Paginated } from '@/types';

type Filters = {
    q: string;
    from: string;
    to: string;
    salesman: string;
};

const props = defineProps<{
    orders: Paginated<OrderListItem>;
    filters: Filters;
    carats: Carat[];
    salesmen: Option[];
    canCreate: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Purchase Order', href: index() }],
    },
});

const filters = reactive<Filters>({ ...props.filters });

const activeFilterCount = computed(
    () =>
        (['from', 'to', 'salesman'] as const).filter(
            (key) => filters[key] !== '',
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
    Object.assign(filters, { q: '', from: '', to: '', salesman: '' });
    apply();
}

function qty(order: OrderListItem, caratId: number): string {
    const value = order.qty[String(caratId)] ?? 0;

    return value > 0 ? formatNumber(value) : '';
}

watchDebounced(() => filters.q, apply, { debounce: 400 });
</script>

<template>
    <Head title="Purchase Order" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="Purchase Order"
            description="Daftar PO sesuai hak akses Anda. Satu PO = satu produk untuk satu customer."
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
                    placeholder="Cari no. PO / produk / customer…"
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
            <div v-if="salesmen.length > 0">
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
                class="flex items-center"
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
                            <th scope="col" class="px-4 py-2.5">Customer</th>
                            <th scope="col" class="px-4 py-2.5">Produk</th>
                            <th
                                v-for="carat in carats"
                                :key="carat.id"
                                scope="col"
                                class="border-b-4 px-2 py-2.5 text-center"
                                :style="{ borderBottomColor: carat.color }"
                            >
                                {{ carat.code }}
                            </th>
                            <th scope="col" class="px-4 py-2.5 text-right">
                                Total
                            </th>
                            <th scope="col" class="px-2 py-2.5">
                                <span class="sr-only">Aksi</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="order in orders.data"
                            :key="order.id"
                            class="border-t hover:bg-muted/30"
                        >
                            <td class="px-4 py-2.5 font-medium tabular-nums">
                                <Link
                                    :href="show(order.id)"
                                    class="underline-offset-4 hover:underline"
                                >
                                    {{ order.number }}
                                </Link>
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                {{ formatDateTime(order.created_at) }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{ order.salesman_code }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{ order.customer_label }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{
                                    splitProductLabel(order.product_label).main
                                }}
                                <span class="text-red-600 dark:text-red-400">{{
                                    splitProductLabel(order.product_label).size
                                }}</span>
                            </td>
                            <td
                                v-for="carat in carats"
                                :key="carat.id"
                                class="px-2 py-2.5 text-center tabular-nums"
                            >
                                {{ qty(order, carat.id) }}
                            </td>
                            <td
                                class="px-4 py-2.5 text-right font-semibold tabular-nums"
                            >
                                {{ formatNumber(order.total_qty) }}
                            </td>
                            <td class="px-2 py-2.5 text-right">
                                <Button
                                    v-if="order.can_update"
                                    variant="ghost"
                                    size="icon"
                                    as-child
                                >
                                    <Link
                                        :href="edit(order.id)"
                                        :aria-label="`Ubah PO ${order.number}`"
                                    >
                                        <Pencil />
                                    </Link>
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Ponsel -->
            <ul class="space-y-2 md:hidden">
                <li v-for="order in orders.data" :key="order.id">
                    <Link
                        :href="show(order.id)"
                        class="block rounded-xl border p-3 transition-colors hover:bg-muted/30"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-semibold tabular-nums">
                                    PO {{ order.number }}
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
                                <p
                                    class="truncate text-sm text-muted-foreground"
                                >
                                    {{ order.customer_label }}
                                </p>
                            </div>
                            <span
                                class="shrink-0 font-semibold whitespace-nowrap tabular-nums"
                                >{{ formatNumber(order.total_qty) }} pcs</span
                            >
                        </div>
                        <div
                            class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                        >
                            <span>{{ formatDateTime(order.created_at) }}</span>
                            <span>{{ order.salesman_code }}</span>
                            <template v-for="carat in carats" :key="carat.id">
                                <span v-if="qty(order, carat.id) !== ''"
                                    >{{ carat.code }}:
                                    <b class="text-foreground">{{
                                        qty(order, carat.id)
                                    }}</b></span
                                >
                            </template>
                        </div>
                    </Link>
                </li>
            </ul>

            <Pagination :paginator="orders" label="Halaman daftar PO" />
        </template>
    </div>
</template>
