<script setup lang="ts">
import { ImageOff } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { splitProductLabel } from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * Kartu produk seperti kepala formulir kertas DokumenOrder:
 * foto, nama produk "GRKT - 10417 (P175)" (ukuran merah), ID produk, dan Platform.
 */
const props = withDefaults(
    defineProps<{
        label: string;
        productId?: number | null;
        photoUrl?: string | null;
        platform?: number | null;
        compact?: boolean;
        class?: string;
    }>(),
    {
        productId: null,
        photoUrl: null,
        platform: null,
        compact: false,
    },
);

const parts = computed(() => splitProductLabel(props.label));
const photoFailed = ref(false);

watch(
    () => props.photoUrl,
    () => {
        photoFailed.value = false;
    },
);
</script>

<template>
    <div
        :class="
            cn(
                'flex items-center gap-4',
                compact ? 'flex-row text-left' : 'flex-col text-center',
                props.class,
            )
        "
    >
        <div
            :class="
                cn(
                    'flex shrink-0 items-center justify-center overflow-hidden rounded-lg bg-muted/40',
                    compact ? 'size-16' : 'h-40 w-full max-w-md sm:h-48',
                )
            "
        >
            <img
                v-if="photoUrl && !photoFailed"
                :src="photoUrl"
                :alt="`Foto produk ${label}`"
                :loading="compact ? 'lazy' : 'eager'"
                decoding="async"
                class="size-full object-contain"
                @error="photoFailed = true"
            />
            <ImageOff
                v-else
                class="size-6 text-muted-foreground"
                aria-label="Foto belum tersedia"
            />
        </div>

        <div
            :class="
                cn(
                    'flex min-w-0 flex-col gap-1.5',
                    compact ? 'items-start' : 'items-center',
                )
            "
        >
            <p
                :class="
                    cn(
                        'font-semibold tracking-wide',
                        compact ? 'text-sm' : 'text-lg',
                    )
                "
            >
                {{ parts.main }}
                <span
                    v-if="parts.size"
                    class="text-red-600 dark:text-red-400"
                    >{{ parts.size }}</span
                >
            </p>
            <p class="text-xs text-muted-foreground sm:text-sm">
                <template v-if="productId !== null">
                    <span class="font-semibold text-foreground">ID :</span>
                    {{ productId }}
                    <span class="mx-1.5" aria-hidden="true">·</span>
                </template>
                <span class="font-semibold text-foreground">Platform :</span>
                {{ platform ?? '-' }}
            </p>
        </div>
    </div>
</template>
