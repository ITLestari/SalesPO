<script setup lang="ts">
import { Download, X } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { applyUpdate, pwaState } from '@/lib/pwa';

const dismissed = ref(false);
const updating = ref(false);

function update(): void {
    updating.value = true;
    applyUpdate();
}
</script>

<template>
    <div
        v-if="pwaState.needRefresh && !dismissed"
        class="fixed inset-x-3 bottom-3 z-50 mx-auto flex max-w-md items-center gap-3 rounded-xl border bg-background p-3 shadow-lg sm:right-4 sm:left-auto"
        role="alert"
    >
        <Download class="size-5 shrink-0 text-primary" aria-hidden="true" />
        <p class="flex-1 text-sm">
            Versi baru SalesPO tersedia. Muat ulang untuk memperbarui.
        </p>
        <Button size="sm" :disabled="updating" @click="update">
            Muat ulang
        </Button>
        <Button
            size="icon-sm"
            variant="ghost"
            aria-label="Tutup"
            @click="dismissed = true"
        >
            <X />
        </Button>
    </div>
</template>
