<script setup lang="ts">
import { ImageOff, Zap } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { formatWeight, splitProductLabel } from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * Kartu produk seperti kepala formulir kertas DokumenOrder:
 * foto, label "GRKT - 10417 (P175)" (ukuran merah), badge DC & berat, Platform / Min Order.
 */
const props = withDefaults(
    defineProps<{
        label: string;
        photoUrl?: string | null;
        description?: string | null;
        weightMin?: number | null;
        weightMax?: number | null;
        isDc?: boolean;
        platformTray?: number | null;
        minOrder?: number | null;
        compact?: boolean;
        class?: string;
    }>(),
    {
        photoUrl: null,
        description: null,
        weightMin: null,
        weightMax: null,
        isDc: false,
        platformTray: null,
        minOrder: null,
        compact: false,
    },
);

const parts = computed(() => splitProductLabel(props.label));
const weight = computed(() => formatWeight(props.weightMin, props.weightMax));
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
            <p
                v-if="description && !compact"
                class="text-sm text-muted-foreground"
            >
                {{ description }}
            </p>
            <div
                v-if="isDc || weight"
                class="flex flex-wrap items-center gap-1.5"
            >
                <span
                    v-if="isDc"
                    class="inline-flex items-center gap-1 rounded-full bg-orange-600 px-2.5 py-0.5 text-xs font-bold text-white"
                >
                    <Zap class="size-3" aria-hidden="true" />
                    DC
                </span>
                <span
                    v-if="weight"
                    class="inline-flex items-center rounded-full bg-slate-800 px-2.5 py-0.5 text-xs font-bold text-white dark:bg-slate-700"
                >
                    {{ weight }}
                </span>
            </div>
            <p class="text-xs text-muted-foreground sm:text-sm">
                <span class="font-semibold text-foreground">Platform :</span>
                {{ platformTray ?? '-' }}
                <span class="ml-3 font-semibold text-foreground"
                    >Min Order :</span
                >
                {{ minOrder ?? '-' }}
            </p>
        </div>
    </div>
</template>
