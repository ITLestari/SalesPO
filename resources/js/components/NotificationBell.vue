<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/notifications';

/** Lonceng "PO baru" untuk MPC/Admin (PO dari pengguna lain sejak terakhir dilihat). */
const page = usePage();
const visible = computed(() => page.props.auth.can?.view_recap === true);
const unread = computed(() => page.props.notifications?.unread ?? 0);
const label = computed(() =>
    unread.value > 0 ? `PO baru, ${unread.value} belum dilihat` : 'PO baru',
);
</script>

<template>
    <Button
        v-if="visible"
        variant="ghost"
        size="icon"
        class="relative"
        :as="Link"
        :href="index()"
        :aria-label="label"
    >
        <Bell class="size-5" />
        <span
            v-if="unread > 0"
            class="absolute top-1 right-1 flex min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] leading-4 font-semibold text-white"
            aria-hidden="true"
        >
            {{ unread > 99 ? '99+' : unread }}
        </span>
    </Button>
</template>
