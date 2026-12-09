<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    Database,
    Hammer,
    PlugZap,
    RotateCw,
} from '@lucide/vue';
import { ref } from 'vue';
import ErpStatusBadge from '@/components/orders/ErpStatusBadge.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime, formatNumber, formatRelative } from '@/lib/format';
import { cn } from '@/lib/utils';
import { requeue } from '@/routes/admin/orders';
import { index, rebuildCatalog } from '@/routes/admin/sync';
import { show } from '@/routes/orders';
import type { OrderSummary } from '@/types';

defineProps<{
    integration: {
        enabled: boolean;
        key_ids: string[];
        ip_allowlist: number;
    };
    entities: Array<{
        entity: string;
        rows: number;
        last_synced_at: string | null;
        last_batch: {
            batch_id: string;
            received: number;
            changed: number;
            at: string | null;
        } | null;
    }>;
    catalog: {
        total: number;
        active: number;
        last_updated_at: string | null;
    };
    outbox: {
        pending: number;
        delivered: number;
        acked: number;
        oldest_unacked_at: string | null;
    };
    rejected: Array<
        OrderSummary & {
            erp_message: string | null;
            erp_synced_at: string | null;
        }
    >;
    events: Array<{
        event_id: string;
        event_type: string;
        number: string | null;
        status: string;
        attempts: number;
        ack_status: string | null;
        ack_message: string | null;
        created_at: string | null;
        acked_at: string | null;
    }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Integrasi ERP', href: index() }],
    },
});

const rebuilding = ref(false);
const requeueing = ref<string | null>(null);

const eventStatusLabel: Record<string, string> = {
    pending: 'Menunggu diambil',
    delivered: 'Diambil, belum dikonfirmasi',
    acked: 'Dikonfirmasi',
};

function rebuild(): void {
    rebuilding.value = true;
    router.post(
        rebuildCatalog.url(),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                rebuilding.value = false;
            },
        },
    );
}

function requeueOrder(ulid: string): void {
    requeueing.value = ulid;
    router.post(
        requeue.url(ulid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                requeueing.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="Integrasi ERP" />

    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="Integrasi ERP"
            description="Master data dari ERP (push), katalog produk, dan antrean PO posting yang diambil konektor ERP (pull + ack)."
        >
            <template #actions>
                <Button
                    variant="outline"
                    :disabled="rebuilding"
                    @click="rebuild"
                >
                    <Spinner v-if="rebuilding" />
                    <Hammer v-else />
                    Bangun ulang katalog
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 md:grid-cols-3">
            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <PlugZap class="size-4" aria-hidden="true" />
                        API integrasi
                    </CardTitle>
                </CardHeader>
                <CardContent class="space-y-1 text-sm">
                    <p
                        :class="
                            cn(
                                'flex items-center gap-1.5 font-medium',
                                integration.enabled
                                    ? 'text-green-700 dark:text-green-400'
                                    : 'text-red-700 dark:text-red-400',
                            )
                        "
                    >
                        <CircleCheck
                            v-if="integration.enabled"
                            class="size-4"
                            aria-hidden="true"
                        />
                        <CircleAlert v-else class="size-4" aria-hidden="true" />
                        {{ integration.enabled ? 'Aktif' : 'Nonaktif' }}
                    </p>
                    <p class="text-muted-foreground">
                        Key ID:
                        {{
                            integration.key_ids.length > 0
                                ? integration.key_ids.join(', ')
                                : 'belum diatur'
                        }}
                    </p>
                    <p class="text-muted-foreground">
                        Allowlist IP:
                        {{
                            integration.ip_allowlist > 0
                                ? `${integration.ip_allowlist} alamat`
                                : 'tidak dibatasi'
                        }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <Database class="size-4" aria-hidden="true" />
                        Katalog produk
                    </CardTitle>
                </CardHeader>
                <CardContent class="space-y-1 text-sm">
                    <p>
                        <b>{{ formatNumber(catalog.active) }}</b> aktif dari
                        {{ formatNumber(catalog.total) }} kartu
                    </p>
                    <p class="text-muted-foreground">
                        Diperbarui {{ formatRelative(catalog.last_updated_at) }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Antrean PO ke ERP</CardTitle>
                </CardHeader>
                <CardContent class="space-y-1 text-sm">
                    <p>
                        Menunggu <b>{{ outbox.pending }}</b> · Diambil
                        <b>{{ outbox.delivered }}</b> · Selesai
                        <b>{{ outbox.acked }}</b>
                    </p>
                    <p
                        :class="
                            outbox.oldest_unacked_at
                                ? 'text-amber-700 dark:text-amber-400'
                                : 'text-muted-foreground'
                        "
                    >
                        {{
                            outbox.oldest_unacked_at
                                ? `Tertua belum dikonfirmasi: ${formatRelative(outbox.oldest_unacked_at)}`
                                : 'Tidak ada yang tertunda'
                        }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <section aria-labelledby="entities-title" class="space-y-3">
            <h2 id="entities-title" class="font-semibold">
                Master data (mirror ERP)
            </h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full min-w-[640px] text-sm">
                    <thead class="bg-muted/60 text-left text-xs uppercase">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Tabel</th>
                            <th scope="col" class="px-4 py-2.5 text-right">
                                Baris
                            </th>
                            <th scope="col" class="px-4 py-2.5">
                                Sinkron terakhir
                            </th>
                            <th scope="col" class="px-4 py-2.5">
                                Batch terakhir
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="entity in entities"
                            :key="entity.entity"
                            class="border-t"
                        >
                            <td class="px-4 py-2.5 font-mono text-xs">
                                {{ entity.entity }}
                            </td>
                            <td class="px-4 py-2.5 text-right tabular-nums">
                                {{ formatNumber(entity.rows) }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{ formatDateTime(entity.last_synced_at) }}
                            </td>
                            <td
                                class="px-4 py-2.5 text-xs text-muted-foreground"
                            >
                                <template v-if="entity.last_batch">
                                    {{ entity.last_batch.received }} diterima,
                                    {{ entity.last_batch.changed }} berubah ·
                                    {{ formatRelative(entity.last_batch.at) }}
                                </template>
                                <template v-else>-</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section aria-labelledby="rejected-title" class="space-y-3">
            <h2 id="rejected-title" class="font-semibold">Ditolak ERP</h2>
            <p
                v-if="rejected.length === 0"
                class="rounded-xl border border-dashed p-4 text-sm text-muted-foreground"
            >
                Tidak ada PO yang ditolak ERP.
            </p>
            <ul v-else class="divide-y rounded-xl border">
                <li
                    v-for="order in rejected"
                    :key="order.ulid"
                    class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                >
                    <div class="min-w-0 text-sm">
                        <Link
                            :href="show(order.ulid)"
                            class="font-medium hover:underline"
                            >{{ order.number }}</Link
                        >
                        <span class="text-muted-foreground">
                            · {{ order.salesman_code }} ·
                            {{ order.product_label }}</span
                        >
                        <p class="text-xs text-red-700 dark:text-red-400">
                            {{ order.erp_message ?? 'Tanpa alasan' }} ·
                            {{ formatRelative(order.erp_synced_at) }}
                        </p>
                    </div>
                    <Button
                        size="sm"
                        variant="outline"
                        :disabled="requeueing === order.ulid"
                        @click="requeueOrder(order.ulid)"
                    >
                        <Spinner v-if="requeueing === order.ulid" />
                        <RotateCw v-else />
                        Kirim ulang
                    </Button>
                </li>
            </ul>
        </section>

        <section aria-labelledby="events-title" class="space-y-3">
            <h2 id="events-title" class="font-semibold">
                Event outbox terbaru
            </h2>
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full min-w-[720px] text-sm">
                    <thead class="bg-muted/60 text-left text-xs uppercase">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Event</th>
                            <th scope="col" class="px-4 py-2.5">PO</th>
                            <th scope="col" class="px-4 py-2.5">Status</th>
                            <th scope="col" class="px-4 py-2.5 text-right">
                                Diambil
                            </th>
                            <th scope="col" class="px-4 py-2.5">Hasil ERP</th>
                            <th scope="col" class="px-4 py-2.5">Dibuat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="event in events"
                            :key="event.event_id"
                            class="border-t"
                        >
                            <td class="px-4 py-2.5">
                                <span class="block font-mono text-xs">{{
                                    event.event_type
                                }}</span>
                                <span
                                    class="block font-mono text-[11px] text-muted-foreground"
                                    >{{ event.event_id }}</span
                                >
                            </td>
                            <td class="px-4 py-2.5">
                                {{ event.number ?? '-' }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{
                                    eventStatusLabel[event.status] ??
                                    event.status
                                }}
                            </td>
                            <td class="px-4 py-2.5 text-right tabular-nums">
                                {{ event.attempts }}×
                            </td>
                            <td class="px-4 py-2.5">
                                <ErpStatusBadge
                                    v-if="event.ack_status"
                                    :status="
                                        event.ack_status === 'accepted'
                                            ? 'accepted'
                                            : 'rejected'
                                    "
                                />
                                <span
                                    v-if="event.ack_message"
                                    class="block text-xs text-muted-foreground"
                                    >{{ event.ack_message }}</span
                                >
                                <span v-if="!event.ack_status">-</span>
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                {{ formatDateTime(event.created_at) }}
                            </td>
                        </tr>
                        <tr v-if="events.length === 0">
                            <td
                                colspan="6"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                Belum ada event.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
