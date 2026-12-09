<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { cn } from '@/lib/utils';

/**
 * Select native bergaya input shadcn: ramah layar sentuh (picker bawaan OS),
 * mendukung opsi kosong ("Semua"), dan aksesibel tanpa JavaScript tambahan.
 */
defineOptions({ inheritAttrs: false });

const model = defineModel<string | number | null>();

const props = defineProps<{
    options: ReadonlyArray<{ value: string | number; label: string }>;
    placeholder?: string;
    class?: string;
}>();
</script>

<template>
    <div :class="cn('relative w-full', props.class)">
        <select
            v-bind="$attrs"
            v-model="model"
            class="h-9 w-full min-w-0 appearance-none rounded-md border border-input bg-transparent py-1 pr-8 pl-3 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30 dark:aria-invalid:ring-destructive/40 [&>option]:bg-background [&>option]:text-foreground"
        >
            <option v-if="placeholder !== undefined" value="">
                {{ placeholder }}
            </option>
            <option
                v-for="option in options"
                :key="option.value"
                :value="option.value"
            >
                {{ option.label }}
            </option>
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-muted-foreground"
            aria-hidden="true"
        />
    </div>
</template>
