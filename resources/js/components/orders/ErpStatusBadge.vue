<script setup lang="ts">
import { CircleAlert, CircleCheckBig, Send, Timer } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';
import type { ErpStatus } from '@/types';

const props = defineProps<{
    status: ErpStatus | null;
    label?: string | null;
    class?: string;
}>();

const config = {
    queued: {
        label: 'Antre ke ERP',
        icon: Timer,
        class: 'border-neutral-300 bg-neutral-50 text-neutral-700 dark:border-neutral-700 dark:bg-neutral-900 dark:text-neutral-300',
    },
    delivered: {
        label: 'Diambil ERP',
        icon: Send,
        class: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200',
    },
    accepted: {
        label: 'Diterima ERP',
        icon: CircleCheckBig,
        class: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
    },
    rejected: {
        label: 'Ditolak ERP',
        icon: CircleAlert,
        class: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200',
    },
} as const;

const current = computed(() =>
    props.status !== null ? config[props.status] : null,
);
</script>

<template>
    <span
        v-if="current"
        :class="
            cn(
                'inline-flex shrink-0 items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                current.class,
                props.class,
            )
        "
    >
        <component :is="current.icon" class="size-3.5" aria-hidden="true" />
        {{ label ?? current.label }}
    </span>
</template>
