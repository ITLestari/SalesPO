<script setup lang="ts">
import type { Component } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    title: string;
    description?: string;
    icon?: Component;
    class?: string;
}>();
</script>

<template>
    <div
        :class="
            cn(
                'flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-6 py-10 text-center',
                props.class,
            )
        "
    >
        <component
            :is="icon"
            v-if="icon"
            class="mb-1 size-8 text-muted-foreground"
            aria-hidden="true"
        />
        <p class="font-medium">{{ title }}</p>
        <p v-if="description" class="max-w-md text-sm text-muted-foreground">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-3">
            <slot />
        </div>
    </div>
</template>
