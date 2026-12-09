<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- Logo SalesPO: dokumen order (garis emas mengikuti currentColor) -->
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="14 8 36 48"
        fill="none"
        :class="className"
        v-bind="$attrs"
        aria-hidden="true"
    >
        <path
            d="M20 14h17.17L44 20.83V50H20z"
            fill="none"
            stroke="currentColor"
            stroke-width="4"
            stroke-linejoin="round"
        />
        <path
            d="M27 28h10M27 35h10M27 42h5"
            fill="none"
            stroke="currentColor"
            stroke-width="4"
            stroke-linecap="round"
        />
    </svg>
</template>
