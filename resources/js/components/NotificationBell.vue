<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/notifications';

const page = usePage();
const unread = computed(() => page.props.notifications?.unread ?? 0);
const label = computed(() =>
    unread.value > 0
        ? `Notifikasi, ${unread.value} belum dibaca`
        : 'Notifikasi',
);
</script>

<template>
    <Button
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
