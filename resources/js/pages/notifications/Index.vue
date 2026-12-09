<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Bell, CheckCheck } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { formatRelative } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index, read, readAll } from '@/routes/notifications';
import type { AppNotification, Paginated } from '@/types';

const props = defineProps<{
    items: Paginated<AppNotification>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Notifikasi', href: index() }],
    },
});

const hasUnread = computed(() =>
    props.items.data.some((item) => item.read_at === null),
);

function open(notification: AppNotification): void {
    router.post(read.url(notification.id));
}

function markAll(): void {
    router.post(readAll.url(), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Notifikasi" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="Notifikasi"
            description="Kabar PO baru, persetujuan, pembatalan, dan status ERP."
        >
            <template #actions>
                <Button
                    v-if="hasUnread"
                    variant="outline"
                    size="sm"
                    @click="markAll"
                >
                    <CheckCheck />
                    Tandai semua dibaca
                </Button>
            </template>
        </PageHeader>

        <EmptyState
            v-if="items.data.length === 0"
            :icon="Bell"
            title="Belum ada notifikasi"
        />

        <ul v-else class="divide-y rounded-xl border">
            <li v-for="item in items.data" :key="item.id">
                <button
                    type="button"
                    :class="
                        cn(
                            'flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/40',
                            item.read_at === null &&
                                'bg-sky-50/60 dark:bg-sky-950/30',
                        )
                    "
                    @click="open(item)"
                >
                    <span
                        :class="
                            cn(
                                'mt-1.5 size-2 shrink-0 rounded-full',
                                item.read_at === null
                                    ? 'bg-sky-600'
                                    : 'bg-transparent',
                            )
                        "
                        aria-hidden="true"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-medium">
                            {{ item.data.title }}
                            <span v-if="item.read_at === null" class="sr-only"
                                >(belum dibaca)</span
                            >
                        </span>
                        <span class="block text-sm text-muted-foreground">{{
                            item.data.message
                        }}</span>
                        <span
                            class="mt-0.5 block text-xs text-muted-foreground"
                            >{{ formatRelative(item.created_at) }}</span
                        >
                    </span>
                </button>
            </li>
        </ul>

        <Pagination :paginator="items" label="Halaman notifikasi" />
    </div>
</template>
