<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    CalendarDays,
    ClipboardList,
    FileClock,
    FilePlus2,
    LayoutList,
    Sun,
} from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useLiveQuery } from '@/composables/useLiveQuery';
import { db } from '@/lib/db';
import {
    formatDateTime,
    formatNumber,
    splitProductLabel,
    toIsoDate,
    todayIso,
} from '@/lib/format';
import { syncState } from '@/lib/sync';
import { dashboard } from '@/routes';
import { index as notifications } from '@/routes/notifications';
import { create, drafts, index, show } from '@/routes/orders';
import { index as recap } from '@/routes/recap';
import type { OrderSummary } from '@/types';

const props = defineProps<{
    stats: {
        today: number;
        month: number;
        total: number;
    };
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
const unread = computed(() => page.props.notifications?.unread ?? 0);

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

const cards = computed(() => {
    const today = todayIso();
    const now = new Date();
    const monthStart = toIsoDate(
        new Date(now.getFullYear(), now.getMonth(), 1),
    );

    return [
        {
            label: 'Hari ini',
            hint: 'PO tercatat hari ini',
            value: props.stats.today,
            icon: Sun,
            href: index.url({ query: { from: today, to: today } }),
            tone: 'text-amber-700 dark:text-amber-300',
        },
        {
            label: 'Bulan ini',
            hint: 'Sejak awal bulan',
            value: props.stats.month,
            icon: CalendarDays,
            href: index.url({ query: { from: monthStart, to: today } }),
            tone: 'text-blue-700 dark:text-blue-300',
        },
        {
            label: 'Semua PO',
            hint: can.value.manage_all_orders
                ? 'Seluruh PO di SalesPO'
                : 'Seluruh PO Anda',
            value: props.stats.total,
            icon: ClipboardList,
            href: index.url(),
            tone: 'text-green-700 dark:text-green-300',
        },
    ];
});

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
            :description="`${user.role_label ?? 'Pengguna'} · ringkasan Purchase Order`"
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
            class="grid grid-cols-2 gap-3 lg:grid-cols-3"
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

        <!-- Pintasan MPC/Admin -->
        <section
            v-if="can.view_recap"
            aria-label="Pintasan MPC"
            class="grid gap-3 sm:grid-cols-2"
        >
            <Link
                :href="notifications()"
                class="flex items-center gap-3 rounded-xl border p-4 text-sm transition-colors hover:bg-muted/40"
            >
                <Bell class="size-5 shrink-0" aria-hidden="true" />
                <span class="flex-1">
                    <b class="tabular-nums">{{ formatNumber(unread) }}</b> PO
                    baru dari sales sejak terakhir dilihat
                </span>
                <span class="font-medium underline underline-offset-4"
                    >Lihat</span
                >
            </Link>
            <Link
                :href="recap()"
                class="flex items-center gap-3 rounded-xl border p-4 text-sm transition-colors hover:bg-muted/40"
            >
                <LayoutList class="size-5 shrink-0" aria-hidden="true" />
                <span class="flex-1"
                    >Rekap per produk untuk diproses di ERP</span
                >
                <span class="font-medium underline underline-offset-4"
                    >Buka rekap</span
                >
            </Link>
        </section>

        <Card>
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
                    <li v-for="order in recent" :key="order.id">
                        <Link
                            :href="show(order.id)"
                            class="flex items-center justify-between gap-3 py-2.5"
                        >
                            <span class="min-w-0">
                                <span class="block font-medium hover:underline"
                                    >PO {{ order.number }} ·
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
                                    ></span
                                >
                                <span
                                    class="block truncate text-xs text-muted-foreground"
                                >
                                    {{ formatDateTime(order.created_at) }} ·
                                    {{ order.salesman_code }} ·
                                    {{ order.customer_label }}
                                </span>
                            </span>
                            <span
                                class="shrink-0 text-sm font-semibold tabular-nums"
                                >{{ formatNumber(order.total_qty) }} pcs</span
                            >
                        </Link>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
