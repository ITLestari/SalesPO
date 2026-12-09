<script setup lang="ts">
import { watchDebounced } from '@vueuse/core';
import { PackageSearch, RefreshCw, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ProductCard from '@/components/orders/ProductCard.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { searchCatalog } from '@/lib/db';
import { formatNumber, formatRelative } from '@/lib/format';
import { syncNow, syncState } from '@/lib/sync';
import type { CatalogProduct } from '@/types';

/**
 * Pemilih kartu produk dari katalog lokal (IndexedDB) — tetap bisa dipakai offline.
 */
const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
    select: [product: CatalogProduct];
}>();

const query = ref('');
const results = ref<CatalogProduct[]>([]);
const searching = ref(false);
const syncing = ref(false);

async function runSearch(): Promise<void> {
    searching.value = true;

    try {
        results.value = await searchCatalog(query.value, 40);
    } catch {
        results.value = [];
    } finally {
        searching.value = false;
    }
}

watchDebounced(query, () => void runSearch(), { debounce: 200 });

watch(open, (isOpen) => {
    if (isOpen) {
        void runSearch();
    }
});

// Hasil diperbarui setelah katalog tersinkron.
watch(
    () => syncState.catalogSyncedAt,
    () => {
        if (open.value) {
            void runSearch();
        }
    },
);

const catalogEmpty = computed(
    () => syncState.catalogCount === 0 || syncState.catalogCount === null,
);

async function syncCatalogNow(): Promise<void> {
    syncing.value = true;

    try {
        await syncNow({ force: true });
        await runSearch();
    } finally {
        syncing.value = false;
    }
}

function choose(product: CatalogProduct): void {
    emit('select', product);
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex max-h-[92dvh] flex-col gap-3 p-4 sm:max-w-2xl sm:p-6"
        >
            <DialogHeader>
                <DialogTitle>Pilih produk</DialogTitle>
                <DialogDescription>
                    Cari kode kategori, nomor seri, atau ukuran — mis.
                    <span class="font-medium">GRKT 10417</span> atau
                    <span class="font-medium">P175</span>.
                </DialogDescription>
            </DialogHeader>

            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="query"
                    v-focus
                    type="search"
                    class="h-10 pl-8"
                    placeholder="Ketik kode produk…"
                    aria-label="Cari produk"
                    autocomplete="off"
                    enterkeyhint="search"
                />
            </div>

            <div
                class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
            >
                <span role="status">
                    <template v-if="syncState.catalogCount !== null">
                        {{ formatNumber(syncState.catalogCount) }} produk di
                        perangkat
                    </template>
                    <template v-if="syncState.catalogSyncedAt">
                        · sinkron
                        {{ formatRelative(syncState.catalogSyncedAt) }}
                    </template>
                </span>
                <Button
                    variant="ghost"
                    size="sm"
                    :disabled="syncing || !syncState.online"
                    @click="syncCatalogNow"
                >
                    <RefreshCw :class="syncing && 'animate-spin'" />
                    Sinkronkan katalog
                </Button>
            </div>

            <div class="-mx-1 min-h-40 flex-1 overflow-y-auto px-1">
                <div
                    v-if="searching && results.length === 0"
                    class="flex justify-center py-10"
                >
                    <Spinner />
                </div>

                <div
                    v-else-if="catalogEmpty"
                    class="flex flex-col items-center gap-2 py-10 text-center"
                >
                    <PackageSearch
                        class="size-8 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <p class="font-medium">Katalog belum ada di perangkat</p>
                    <p class="max-w-sm text-sm text-muted-foreground">
                        Sambungkan perangkat ke internet lalu tekan “Sinkronkan
                        katalog”. Setelah itu katalog bisa dipakai offline.
                    </p>
                </div>

                <p
                    v-else-if="results.length === 0"
                    class="py-10 text-center text-sm text-muted-foreground"
                >
                    Produk “{{ query }}” tidak ditemukan.
                </p>

                <ul v-else class="divide-y rounded-lg border" role="list">
                    <li v-for="product in results" :key="product.key">
                        <button
                            type="button"
                            class="w-full px-3 py-2.5 text-left transition-colors hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                            @click="choose(product)"
                        >
                            <ProductCard
                                compact
                                :label="product.label"
                                :photo-url="product.photo_url"
                                :weight-min="product.weight_min"
                                :weight-max="product.weight_max"
                                :is-dc="product.is_dc"
                                :platform-tray="product.platform_tray"
                                :min-order="product.min_order"
                            />
                        </button>
                    </li>
                </ul>
            </div>
        </DialogContent>
    </Dialog>
</template>
