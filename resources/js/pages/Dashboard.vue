<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    CircleX,
    ClipboardCheck,
    Clock,
    FileClock,
    FilePlus2,
    Sun,
    Zap,
} from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ErpStatusBadge from '@/components/orders/ErpStatusBadge.vue';
import StatusBadge from '@/components/orders/StatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useLiveQuery } from '@/composables/useLiveQuery';
import { db } from '@/lib/db';
import { formatDate, formatNumber, splitProductLabel } from '@/lib/format';
import { syncState } from '@/lib/sync';
import { dashboard } from '@/routes';
import { create, drafts, index, show } from '@/routes/orders';
import type { OrderSummary } from '@/types';

const props = defineProps<{
    stats: {
        active: number;
        posted: number;
        cancelled: number;
        today: number;
        erp_rejected: number;
    };
    pending: OrderSummary[];
    recent: OrderSummary[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const can = computed(() => page.props.auth.can);

const localQueue = useLiveQuery(
    async () => {
        const userId = syncState.userId;

        if (userId === null) {
            return { drafts: 0, queued: 0, invalid: 0 };
        }

        const list = await db.drafts.where('userId').equals(userId).toArray();

        return {
            drafts: list.filter((item) => item.status === 'draft').length,
            queued: list.filter(
                (item) => item.status === 'queued' || item.status === 'sending',
            ).length,
            invalid: list.filter((item) => item.status === 'invalid').length,
        };
    },
    () => syncState.userId,
    { drafts: 0, queued: 0, invalid: 0 },
);

const cards = computed(() => [
    {
        label: 'Aktif',
        hint: 'Menunggu persetujuan MPC',
        value: props.stats.active,
        icon: Clock,
        href: index.url({ query: { status: 'A' } }),
        tone: 'text-blue-700 dark:text-blue-300',
    },
    {
        label: 'Posting',
        hint: 'Disetujui MPC',
        value: props.stats.posted,
        icon: CircleCheck,
        href: index.url({ query: { status: 'P' } }),
        tone: 'text-green-700 dark:text-green-300',
    },
    {
        label: 'Batal',
        hint: 'Dibatalkan',
        value: props.stats.cancelled,
        icon: CircleX,
        href: index.url({ query: { status: 'C' } }),
        tone: 'text-red-700 dark:text-red-300',
    },
    {
        label: 'Masuk hari ini',
        hint: 'PO terkirim hari ini',
        value: props.stats.today,
        icon: Sun,
        href: index.url(),
        tone: 'text-amber-700 dark:text-amber-300',
    },
]);

const greeting = computed(() => {
    const hour = new Date().getHours();

    if (hour < 11) {
        return 'Selamat pagi';
    }

    if (hour < 15) {
        return 'Selamat siang';
    }

    if (hour < 18) {
        return 'Selamat sore';
    }

    return 'Selamat malam';
});
</script>

<template>
    <Head title="Dashboard" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :title="`${greeting}, ${user.name}`"
            :description="`${user.role_label} · ringkasan Purchase Order Anda`"
        >
            <template #actions>
                <Button v-if="can.create_orders" as-child>
                    <Link :href="create()">
                        <FilePlus2 />
                        Buat PO
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <!-- Antrean perangkat -->
        <Link
            v-if="
                (localQueue?.queued ?? 0) > 0 ||
                (localQueue?.invalid ?? 0) > 0 ||
                (localQueue?.drafts ?? 0) > 0
            "
            :href="drafts()"
            class="flex flex-wrap items-center gap-3 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 transition-colors hover:bg-sky-100 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-100"
        >
            <FileClock class="size-5 shrink-0" aria-hidden="true" />
            <span class="flex-1">
                Di perangkat ini:
                <b>{{ localQueue?.drafts ?? 0 }}</b> draf,
                <b>{{ localQueue?.queued ?? 0 }}</b> dalam antrean<template
                    v-if="(localQueue?.invalid ?? 0) > 0"
                    >, <b>{{ localQueue?.invalid }}</b> perlu
                    diperbaiki</template
                >.
            </span>
            <span class="font-medium underline underline-offset-4"
                >Buka draf</span
            >
        </Link>

        <!-- Statistik -->
        <section
            aria-label="Statistik PO"
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
        >
            <Link
                v-for="card in cards"
                :key="card.label"
                :href="card.href"
                class="rounded-xl border p-4 transition-colors hover:bg-muted/40"
            >
                <div class="flex items-center justify-between">
                    <span class="text-sm text-muted-foreground">{{
                        card.label
                    }}</span>
                    <component
                        :is="card.icon"
                        :class="['size-4', card.tone]"
                        aria-hidden="true"
                    />
                </div>
                <p class="mt-2 text-2xl font-semibold tabular-nums">
                    {{ formatNumber(card.value) }}
                </p>
                <p class="text-xs text-muted-foreground">{{ card.hint }}</p>
            </Link>
        </section>

        <Link
            v-if="can.manage_all_orders && stats.erp_rejected > 0"
            :href="index.url({ query: { erp: 'rejected' } })"
            class="flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900 hover:bg-red-100 dark:border-red-900 dark:bg-red-950 dark:text-red-100"
        >
            <CircleAlert class="size-5 shrink-0" aria-hidden="true" />
            <span class="flex-1">
                <b>{{ stats.erp_rejected }}</b> PO posting ditolak ERP dan perlu
                ditindaklanjuti.
            </span>
            <span class="font-medium underline underline-offset-4">Lihat</span>
        </Link>

        <div class="grid gap-6 lg:grid-cols-2">
            <Card v-if="can.approve_orders">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <ClipboardCheck class="size-4" aria-hidden="true" />
                        Menunggu persetujuan
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <EmptyState
                        v-if="pending.length === 0"
                        title="Tidak ada PO menunggu"
                        description="Semua PO aktif sudah diproses."
                        class="py-6"
                    />
                    <ul v-else class="divide-y">
                        <li v-for="order in pending" :key="order.ulid">
                            <Link
                                :href="show(order.ulid)"
                                class="flex items-center justify-between gap-3 py-2.5 hover:underline"
                            >
                                <span class="min-w-0">
                                    <span class="block font-medium">
                                        {{ order.number }}
                                        <Zap
                                            v-if="order.is_urgent"
                                            class="inline size-3.5 text-orange-600"
                                            aria-label="Patas"
                                        />
                                    </span>
                                    <span
                                        class="block truncate text-xs text-muted-foreground"
                                    >
                                        {{ order.salesman_code }} ·
                                        {{
                                            splitProductLabel(
                                                order.product_label,
                                            ).main
                                        }}
                                        {{
                                            splitProductLabel(
                                                order.product_label,
                                            ).size
                                        }}
                                    </span>
                                </span>
                                <span class="text-sm font-semibold tabular-nums"
                                    >{{
                                        formatNumber(order.total_qty)
                                    }}
                                    pcs</span
                                >
                            </Link>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card :class="!can.approve_orders && 'lg:col-span-2'">
                <CardHeader>
                    <CardTitle class="text-base">PO terbaru</CardTitle>
                </CardHeader>
                <CardContent>
                    <EmptyState
                        v-if="recent.length === 0"
                        title="Belum ada PO"
                        description="PO yang dibuat akan tampil di sini."
                        class="py-6"
                    />
                    <ul v-else class="divide-y">
                        <li v-for="order in recent" :key="order.ulid">
                            <Link
                                :href="show(order.ulid)"
                                class="flex items-center justify-between gap-3 py-2.5"
                            >
                                <span class="min-w-0">
                                    <span
                                        class="block font-medium hover:underline"
                                        >{{ order.number }}</span
                                    >
                                    <span
                                        class="block truncate text-xs text-muted-foreground"
                                    >
                                        {{ formatDate(order.trans_date) }} ·
                                        {{ order.salesman_code }} ·
                                        {{ order.product_label }}
                                    </span>
                                </span>
                                <span
                                    class="flex shrink-0 flex-col items-end gap-1"
                                >
                                    <StatusBadge
                                        :status="order.status"
                                        :label="order.status_label"
                                    />
                                    <ErpStatusBadge
                                        :status="order.erp_status"
                                        :label="order.erp_status_label"
                                    />
                                </span>
                            </Link>
                        </li>
                    </ul>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
