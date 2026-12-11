<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Bell, CheckCheck } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { formatNumber, formatRelative, splitProductLabel } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index, readAll } from '@/routes/notifications';
import type { Carat, NotificationItem, Paginated } from '@/types';

/**
 * "PO baru" untuk MPC/Admin: daftar PO terbaru; yang dibuat pengguna lain sejak
 * terakhir ditandai dilihat diberi penanda "Baru".
 */
const props = defineProps<{
    items: Paginated<NotificationItem>;
    carats: Carat[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'PO baru', href: index() }],
    },
});

const hasNew = computed(() => props.items.data.some((item) => item.is_new));

function detail(item: NotificationItem): string {
    return props.carats
        .filter((carat) => (item.qty[String(carat.id)] ?? 0) > 0)
        .map((carat) => `${carat.code}: ${item.qty[String(carat.id)]}`)
        .join(' · ');
}

function markAll(): void {
    router.post(readAll.url(), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="PO baru" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="PO baru"
            description="PO terbaru dari sales. Tandai sudah dilihat setelah diproses di ERP."
        >
            <template #actions>
                <Button
                    v-if="hasNew"
                    variant="outline"
                    size="sm"
                    @click="markAll"
                >
                    <CheckCheck />
                    Tandai semua sudah dilihat
                </Button>
            </template>
        </PageHeader>

        <EmptyState
            v-if="items.data.length === 0"
            :icon="Bell"
            title="Belum ada PO"
        />

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="item in items.data" :key="item.id">
                <Link
                    :href="item.url"
                    :class="
                        cn(
                            'flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/40',
                            item.is_new && 'bg-sky-50/60 dark:bg-sky-950/30',
                        )
                    "
                >
                    <span
                        :class="
                            cn(
                                'mt-1.5 size-2 shrink-0 rounded-full',
                                item.is_new ? 'bg-sky-600' : 'bg-transparent',
                            )
                        "
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-medium">
                            PO {{ item.number }} ·
                            {{ splitProductLabel(item.product_label).main }}
                            <span class="text-red-600 dark:text-red-400">{{
                                splitProductLabel(item.product_label).size
                            }}</span>
                            <span
                                v-if="item.is_new"
                                class="ml-1 rounded-full bg-sky-600 px-1.5 py-0.5 text-[10px] font-semibold text-white uppercase"
                                >Baru</span
                            >
                        </span>
                        <span class="block text-sm text-muted-foreground"
                            >{{ item.salesman_code }} ·
                            {{ item.customer_label }} ·
                            {{ formatNumber(item.total_qty) }} pcs</span
                        >
                        <span
                            v-if="detail(item)"
                            class="block text-xs text-muted-foreground"
                            >{{ detail(item) }}</span
                        >
                        <span class="mt-0.5 block text-xs text-muted-foreground"
                            >{{ formatRelative(item.created_at) }} · oleh
                            {{ item.created_by }}</span
                        >
                    </span>
                </Link>
            </li>
        </ul>

        <Pagination :paginator="items" label="Halaman PO baru" />
    </div>
</template>
