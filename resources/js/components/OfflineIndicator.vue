<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CloudOff, LoaderCircle, RefreshCw, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useLiveQuery } from '@/composables/useLiveQuery';
import { db } from '@/lib/db';
import { syncNow, syncState } from '@/lib/sync';
import { cn } from '@/lib/utils';
import { drafts } from '@/routes/orders';

/**
 * Indikator koneksi & antrean di header: offline, mengirim, jumlah PO antre,
 * draf yang perlu diperbaiki, atau sesi perlu login ulang.
 */
const counts = useLiveQuery(
    async () => {
        const userId = syncState.userId;

        if (userId === null) {
            return { queued: 0, invalid: 0 };
        }

        const [queued, invalid] = await Promise.all([
            db.drafts
                .where('[userId+status]')
                .anyOf([
                    [userId, 'queued'],
                    [userId, 'sending'],
                ])
                .count(),
            db.drafts
                .where('[userId+status]')
                .equals([userId, 'invalid'])
                .count(),
        ]);

        return { queued, invalid };
    },
    () => syncState.userId,
    { queued: 0, invalid: 0 },
);

const state = computed(() => {
    const queued = counts.value?.queued ?? 0;
    const invalid = counts.value?.invalid ?? 0;

    if (syncState.authRequired) {
        return {
            tone: 'warning',
            retry: false,
            icon: TriangleAlert,
            text: 'Login ulang',
            detail: 'Sesi berakhir. Masuk kembali agar antrean PO terkirim.',
        };
    }

    if (!syncState.online) {
        return {
            tone: 'offline',
            retry: false,
            icon: CloudOff,
            text: queued > 0 ? `Offline · ${queued} antre` : 'Offline',
            detail: 'Tidak ada koneksi. PO baru disimpan di perangkat dan dikirim otomatis saat online.',
        };
    }

    if (syncState.running && queued > 0) {
        return {
            tone: 'sync',
            retry: false,
            icon: LoaderCircle,
            text: `Mengirim ${queued}`,
            detail: 'Mengirim antrean PO ke server…',
        };
    }

    if (invalid > 0) {
        return {
            tone: 'warning',
            retry: false,
            icon: TriangleAlert,
            text: `${invalid} perlu diperbaiki`,
            detail: 'Ada draf PO yang ditolak server. Buka Draf untuk memperbaiki.',
        };
    }

    if (queued > 0) {
        return {
            tone: 'sync',
            retry: true,
            icon: RefreshCw,
            text: `${queued} antre`,
            detail: 'PO menunggu dikirim. Tekan untuk mencoba sekarang.',
        };
    }

    return null;
});

const toneClass: Record<string, string> = {
    offline:
        'border-neutral-300 bg-neutral-100 text-neutral-800 dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-100',
    sync: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200',
    warning:
        'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100',
};

function retry(): void {
    void syncNow({ retryNow: true });
}
</script>

<template>
    <TooltipProvider v-if="state" :delay-duration="200">
        <Tooltip>
            <TooltipTrigger as-child>
                <Link
                    v-if="!state.retry"
                    :href="drafts()"
                    :class="
                        cn(
                            'inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-xs font-medium whitespace-nowrap',
                            toneClass[state.tone],
                        )
                    "
                    role="status"
                >
                    <component
                        :is="state.icon"
                        :class="
                            cn(
                                'size-3.5',
                                state.icon === LoaderCircle && 'animate-spin',
                            )
                        "
                        aria-hidden="true"
                    />
                    {{ state.text }}
                </Link>
                <button
                    v-else
                    type="button"
                    :class="
                        cn(
                            'inline-flex h-8 items-center gap-1.5 rounded-full border px-3 text-xs font-medium whitespace-nowrap',
                            toneClass[state.tone],
                        )
                    "
                    @click="retry"
                >
                    <component
                        :is="state.icon"
                        class="size-3.5"
                        aria-hidden="true"
                    />
                    {{ state.text }}
                </button>
            </TooltipTrigger>
            <TooltipContent side="bottom" class="max-w-64">
                {{ state.detail }}
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
    <span v-else class="sr-only" role="status">Online</span>
</template>
