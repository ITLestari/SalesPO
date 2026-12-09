<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { formatNumber } from '@/lib/format';
import type { Paginated } from '@/types';

const props = defineProps<{
    paginator: Pick<
        Paginated<unknown>,
        | 'current_page'
        | 'last_page'
        | 'from'
        | 'to'
        | 'total'
        | 'links'
        | 'prev_page_url'
        | 'next_page_url'
    >;
    label?: string;
}>();

// Tautan nomor halaman tanpa "Sebelumnya"/"Berikutnya" (dirender terpisah).
const pages = computed(() => props.paginator.links.slice(1, -1));
</script>

<template>
    <nav
        v-if="paginator.total > 0"
        class="flex flex-col items-center justify-between gap-3 sm:flex-row"
        :aria-label="label ?? 'Navigasi halaman'"
    >
        <p class="text-sm text-muted-foreground">
            Menampilkan {{ formatNumber(paginator.from) }}–{{
                formatNumber(paginator.to)
            }}
            dari {{ formatNumber(paginator.total) }}
        </p>

        <div v-if="paginator.last_page > 1" class="flex items-center gap-1">
            <Button
                variant="outline"
                size="icon-sm"
                :disabled="!paginator.prev_page_url"
                :as="paginator.prev_page_url ? Link : 'button'"
                :href="paginator.prev_page_url ?? undefined"
                preserve-scroll
                aria-label="Halaman sebelumnya"
            >
                <ChevronLeft />
            </Button>

            <template v-for="(link, index) in pages" :key="index">
                <span
                    v-if="link.url === null"
                    class="px-2 text-sm text-muted-foreground"
                    aria-hidden="true"
                    >…</span
                >
                <Button
                    v-else
                    :variant="link.active ? 'default' : 'ghost'"
                    size="icon-sm"
                    :as="Link"
                    :href="link.url"
                    preserve-scroll
                    :aria-current="link.active ? 'page' : undefined"
                    :aria-label="`Halaman ${link.label}`"
                    class="hidden sm:inline-flex"
                >
                    {{ link.label }}
                </Button>
            </template>

            <span class="px-2 text-sm sm:hidden">
                {{ paginator.current_page }} / {{ paginator.last_page }}
            </span>

            <Button
                variant="outline"
                size="icon-sm"
                :disabled="!paginator.next_page_url"
                :as="paginator.next_page_url ? Link : 'button'"
                :href="paginator.next_page_url ?? undefined"
                preserve-scroll
                aria-label="Halaman berikutnya"
            >
                <ChevronRight />
            </Button>
        </div>
    </nav>
</template>
