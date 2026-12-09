<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { KeyRound, Save, ShieldCheck } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    create,
    index,
    resetTwoFactor,
    store,
    update,
} from '@/routes/admin/users';
import type { Option } from '@/types';

type EditableUser = {
    ulid: string;
    name: string;
    username: string;
    email: string | null;
    role: string;
    employee_id: number | null;
    is_active: boolean;
    two_factor: boolean;
};

const props = defineProps<{
    user: EditableUser | null;
    roles: Option[];
    employees: Array<{ value: number; label: string }>;
    passwordRules: string;
}>();

defineOptions({
    layout: (page: { user: EditableUser | null }) => ({
        breadcrumbs: [
            { title: 'Pengguna', href: index() },
            {
                title: page.user ? page.user.name : 'Tambah',
                href: page.user ? index() : create(),
            },
        ],
    }),
});

const editing = computed(() => props.user !== null);

const form = useForm({
    name: props.user?.name ?? '',
    username: props.user?.username ?? '',
    email: props.user?.email ?? '',
    role: props.user?.role ?? 'sales',
    employee_id: props.user?.employee_id ?? (null as number | null),
    is_active: props.user?.is_active ?? true,
    password: '',
    password_confirmation: '',
});

const resetOpen = ref(false);
const resetting = ref(false);

function submit(): void {
    form.transform((data) => {
        const payload: Record<string, unknown> = {
            ...data,
            email: data.email.trim() === '' ? null : data.email.trim(),
            employee_id:
                data.employee_id === null ? null : Number(data.employee_id),
        };

        if (editing.value) {
            delete payload.username;

            if (data.password === '') {
                delete payload.password;
                delete payload.password_confirmation;
            }
        }

        return payload;
    });

    if (props.user !== null) {
        form.put(update.url(props.user.ulid), { preserveScroll: true });
    } else {
        form.post(store.url(), { preserveScroll: true });
    }
}

function confirmReset(): void {
    if (props.user === null) {
        return;
    }

    resetting.value = true;
    router.post(
        resetTwoFactor.url(props.user.ulid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                resetting.value = false;
                resetOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="editing ? `Ubah ${user?.name}` : 'Tambah pengguna'" />

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :title="editing ? `Ubah ${user?.name}` : 'Tambah pengguna'"
            :description="
                editing
                    ? `Username: ${user?.username} (tidak bisa diubah)`
                    : 'Buat akun untuk sales, MPC, atau admin.'
            "
        />

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="name">Nama lengkap</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    required
                    autocomplete="off"
                    :aria-invalid="form.errors.name ? 'true' : undefined"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div v-if="!editing" class="grid gap-2">
                <Label for="username">Username</Label>
                <Input
                    id="username"
                    v-model="form.username"
                    required
                    autocapitalize="none"
                    autocomplete="off"
                    placeholder="mis. dian"
                    :aria-invalid="form.errors.username ? 'true' : undefined"
                />
                <p class="text-xs text-muted-foreground">
                    Huruf kecil, angka, titik, minus, atau garis bawah (3–30
                    karakter). Dipakai untuk login.
                </p>
                <InputError :message="form.errors.username" />
            </div>

            <div class="grid gap-2">
                <Label for="email">Email (opsional)</Label>
                <Input
                    id="email"
                    v-model="form.email"
                    type="email"
                    autocomplete="off"
                    placeholder="Untuk reset kata sandi"
                    :aria-invalid="form.errors.email ? 'true' : undefined"
                />
                <InputError :message="form.errors.email" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="role">Peran</Label>
                    <NativeSelect
                        id="role"
                        v-model="form.role"
                        :options="roles"
                        :aria-invalid="form.errors.role ? 'true' : undefined"
                    />
                    <InputError :message="form.errors.role" />
                </div>
                <div class="grid gap-2">
                    <Label for="employee_id">Salesman ERP</Label>
                    <NativeSelect
                        id="employee_id"
                        :model-value="form.employee_id ?? ''"
                        :options="employees"
                        :placeholder="
                            form.role === 'sales'
                                ? '— Pilih salesman —'
                                : '— Tidak terhubung —'
                        "
                        :aria-invalid="
                            form.errors.employee_id ? 'true' : undefined
                        "
                        @update:model-value="
                            form.employee_id =
                                $event === '' ||
                                $event === null ||
                                $event === undefined
                                    ? null
                                    : Number($event)
                        "
                    />
                    <p class="text-xs text-muted-foreground">
                        Wajib untuk peran Sales (kolom ADMIN di formulir).
                    </p>
                    <InputError :message="form.errors.employee_id" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="password">{{
                        editing ? 'Kata sandi baru (opsional)' : 'Kata sandi'
                    }}</Label>
                    <PasswordInput
                        id="password"
                        v-model="form.password"
                        autocomplete="new-password"
                        :passwordrules="passwordRules"
                        :aria-invalid="
                            form.errors.password ? 'true' : undefined
                        "
                    />
                    <InputError :message="form.errors.password" />
                </div>
                <div class="grid gap-2">
                    <Label for="password_confirmation">Ulangi kata sandi</Label>
                    <PasswordInput
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        autocomplete="new-password"
                    />
                </div>
            </div>

            <Label
                for="is_active"
                class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2.5"
            >
                <Checkbox id="is_active" v-model="form.is_active" />
                <span>
                    Akun aktif
                    <span
                        class="block text-xs font-normal text-muted-foreground"
                        >Akun nonaktif langsung keluar dari semua sesi.</span
                    >
                </span>
            </Label>

            <div class="flex flex-wrap items-center gap-2">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    <Save v-else />
                    Simpan
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="index()">Batal</Link>
                </Button>
            </div>
        </form>

        <section
            v-if="user"
            aria-labelledby="security-title"
            class="space-y-3 rounded-xl border p-4"
        >
            <h2
                id="security-title"
                class="flex items-center gap-2 font-semibold"
            >
                <ShieldCheck class="size-4" aria-hidden="true" />
                Autentikasi dua faktor
            </h2>
            <p class="text-sm text-muted-foreground">
                Status: <b>{{ user.two_factor ? 'aktif' : 'belum aktif' }}</b>.
                Reset bila pengguna kehilangan perangkat autentikator; pengguna
                wajib mendaftar ulang saat login berikutnya.
            </p>
            <Button
                variant="outline"
                size="sm"
                :disabled="!user.two_factor"
                @click="resetOpen = true"
            >
                <KeyRound />
                Reset 2FA
            </Button>
        </section>
    </div>

    <Dialog v-model:open="resetOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Reset 2FA {{ user?.name }}?</DialogTitle>
                <DialogDescription>
                    Kode autentikator dan kode pemulihan lama tidak berlaku
                    lagi. Tindakan ini tercatat di audit log.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" @click="resetOpen = false"
                    >Batal</Button
                >
                <Button
                    variant="destructive"
                    :disabled="resetting"
                    @click="confirmReset"
                >
                    <Spinner v-if="resetting" />
                    Reset 2FA
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
