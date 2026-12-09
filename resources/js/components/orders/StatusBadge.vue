<script setup lang="ts">
import { CircleCheck, CircleX, Clock } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';
import type { OrderStatus } from '@/types';

const props = defineProps<{
    status: OrderStatus;
    label?: string;
    class?: string;
}>();

const config = {
    A: {
        label: 'Aktif',
        icon: Clock,
        class: 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200',
    },
    P: {
        label: 'Posting',
        icon: CircleCheck,
        class: 'border-green-200 bg-green-50 text-green-800 dark:border-green-900 dark:bg-green-950 dark:text-green-200',
    },
    C: {
        label: 'Batal',
        icon: CircleX,
        class: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200',
    },
} as const;

const current = computed(() => config[props.status] ?? config.A);
</script>

<template>
    <span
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
