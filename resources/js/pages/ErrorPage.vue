<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';

const props = defineProps<{
    status: number;
    message?: string | null;
}>();

const copy: Record<number, { title: string; description: string }> = {
    403: {
        title: 'Akses ditolak',
        description: 'Anda tidak memiliki izin untuk membuka halaman ini.',
    },
    404: {
        title: 'Halaman tidak ditemukan',
        description:
            'Halaman atau data yang Anda cari tidak ada, sudah dihapus, atau bukan milik Anda.',
    },
    429: {
        title: 'Terlalu banyak permintaan',
        description: 'Tunggu sebentar lalu coba lagi.',
    },
    500: {
        title: 'Terjadi gangguan',
        description:
            'Server mengalami kesalahan. Tim IT sudah dapat melihat log-nya. Coba lagi beberapa saat lagi.',
    },
    503: {
        title: 'Sedang pemeliharaan',
        description: 'SalesPO sedang diperbarui. Silakan coba lagi nanti.',
    },
};

const content = computed(
    () =>
        copy[props.status] ?? {
            title: 'Terjadi kesalahan',
            description: 'Permintaan tidak dapat diproses.',
        },
);
</script>

<template>
    <Head :title="content.title" />

    <main
        class="flex min-h-svh flex-col items-center justify-center gap-6 p-6 text-center"
    >
        <div
            class="flex size-12 items-center justify-center rounded-xl bg-primary text-primary-foreground"
        >
            <AppLogoIcon class="size-7" />
        </div>
        <div class="space-y-2">
            <p class="text-sm font-semibold text-muted-foreground">
                Kode {{ status }}
            </p>
            <h1 class="text-2xl font-semibold tracking-tight">
                {{ content.title }}
            </h1>
            <p class="max-w-md text-muted-foreground">
                {{ message || content.description }}
            </p>
        </div>
        <Button as-child>
            <Link :href="dashboard()">Kembali ke dashboard</Link>
        </Button>
    </main>
</template>
