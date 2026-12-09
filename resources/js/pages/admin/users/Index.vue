<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { Search, ShieldCheck, ShieldOff, UserPlus, Users } from '@lucide/vue';
import { reactive } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatRelative } from '@/lib/format';
import { cn } from '@/lib/utils';
import { create, edit, index } from '@/routes/admin/users';
import type { Option, Paginated } from '@/types';

type UserRow = {
    ulid: string;
    name: string;
    username: string;
    email: string | null;
    role: string;
    role_label: string;
    employee: string | null;
    is_active: boolean;
    two_factor: boolean;
    last_login_at: string | null;
};

const props = defineProps<{
    users: Paginated<UserRow>;
    filters: { q: string; role: string };
    roles: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Pengguna', href: index() }],
    },
});

const filters = reactive({ ...props.filters });

function apply(): void {
    const query: Record<string, string> = {};

    if (filters.q !== '') {
        query.q = filters.q;
    }

    if (filters.role !== '') {
        query.role = filters.role;
    }

    router.get(index.url(), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

watchDebounced(() => filters.q, apply, { debounce: 400 });
</script>

<template>
    <Head title="Pengguna" />

    <div class="mx-auto flex w-full max-w-6xl flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="Pengguna"
            description="Akun dibuat oleh admin (tidak ada registrasi publik). Peran MPC & Admin wajib 2FA."
        >
            <template #actions>
                <Button as-child>
                    <Link :href="create()">
                        <UserPlus />
                        Tambah pengguna
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <form
            class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_200px]"
            role="search"
            @submit.prevent="apply"
        >
            <div class="relative">
                <Label for="user-q" class="sr-only">Cari pengguna</Label>
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    id="user-q"
                    v-model="filters.q"
                    type="search"
                    class="pl-8"
                    placeholder="Cari nama atau username…"
                />
            </div>
            <NativeSelect
                v-model="filters.role"
                :options="roles"
                placeholder="Semua peran"
                aria-label="Filter peran"
                @change="apply"
            />
        </form>

        <EmptyState
            v-if="users.data.length === 0"
            :icon="Users"
            title="Tidak ada pengguna"
        />

        <div v-else class="overflow-x-auto rounded-xl border">
            <table class="w-full min-w-[720px] text-sm">
                <thead class="bg-muted/60 text-left text-xs uppercase">
                    <tr>
                        <th scope="col" class="px-4 py-2.5">Nama</th>
                        <th scope="col" class="px-4 py-2.5">Peran</th>
                        <th scope="col" class="px-4 py-2.5">Salesman ERP</th>
                        <th scope="col" class="px-4 py-2.5">2FA</th>
                        <th scope="col" class="px-4 py-2.5">Login terakhir</th>
                        <th scope="col" class="px-4 py-2.5">
                            <span class="sr-only">Aksi</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="user in users.data"
                        :key="user.ulid"
                        :class="cn('border-t', !user.is_active && 'opacity-60')"
                    >
                        <td class="px-4 py-2.5">
                            <span class="block font-medium">{{
                                user.name
                            }}</span>
                            <span class="block text-xs text-muted-foreground"
                                >@{{ user.username }}
                                <template v-if="!user.is_active">
                                    · nonaktif</template
                                ></span
                            >
                        </td>
                        <td class="px-4 py-2.5">{{ user.role_label }}</td>
                        <td class="px-4 py-2.5">{{ user.employee ?? '-' }}</td>
                        <td class="px-4 py-2.5">
                            <span
                                v-if="user.two_factor"
                                class="inline-flex items-center gap-1 text-green-700 dark:text-green-400"
                            >
                                <ShieldCheck
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                Aktif
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 text-muted-foreground"
                            >
                                <ShieldOff class="size-4" aria-hidden="true" />
                                Belum
                            </span>
                        </td>
                        <td class="px-4 py-2.5 whitespace-nowrap">
                            {{
                                user.last_login_at
                                    ? formatRelative(user.last_login_at)
                                    : '-'
                            }}
                        </td>
                        <td class="px-4 py-2.5 text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="edit(user.ulid)">Ubah</Link>
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination :paginator="users" label="Halaman pengguna" />
    </div>
</template>
