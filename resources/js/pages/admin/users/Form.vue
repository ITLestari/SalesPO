<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { create, index, store, update } from '@/routes/admin/users';

/**
 * Tambah/ubah akun tabel `user` (ID, SW, Password, Permission).
 * ID & username tidak bisa diubah setelah dibuat; kata sandi baru opsional saat mengubah.
 */
type Account = {
    id: number;
    username: string;
    permission_id: number;
};

const props = defineProps<{
    account: Account | null;
    permissions: Array<{ value: number; label: string }>;
    nextId: number;
    passwordRules: string;
    passwordMax: number;
}>();

defineOptions({
    layout: (page: { account: Account | null }) => ({
        breadcrumbs: [
            { title: 'Pengguna', href: index() },
            {
                title: page.account ? page.account.username : 'Tambah',
                href: page.account ? index() : create(),
            },
        ],
    }),
});

const editing = computed(() => props.account !== null);

const form = useForm({
    user_id: '',
    username: '',
    permission_id: props.account?.permission_id ?? (null as number | null),
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.transform((data) => {
        const payload: Record<string, unknown> = {
            permission_id:
                data.permission_id === null ? null : Number(data.permission_id),
            password: data.password,
            password_confirmation: data.password_confirmation,
        };

        if (!editing.value) {
            payload.user_id =
                String(data.user_id).trim() === ''
                    ? null
                    : Number(data.user_id);
            payload.username = data.username.trim();
        } else if (data.password === '') {
            delete payload.password;
            delete payload.password_confirmation;
        }

        return payload;
    });

    if (props.account !== null) {
        form.put(update.url(props.account.id), { preserveScroll: true });
    } else {
        form.post(store.url(), { preserveScroll: true });
    }
}
</script>

<template>
    <Head :title="editing ? `Ubah ${account?.username}` : 'Tambah pengguna'" />

    <div class="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 md:p-6">
        <PageHeader
            :title="editing ? `Ubah ${account?.username}` : 'Tambah pengguna'"
            :description="
                editing
                    ? `ID ${account?.id} · username tidak bisa diubah`
                    : 'Buat akun untuk sales, MPC, atau admin.'
            "
        />

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <div v-if="!editing" class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="user_id">ID pengguna (opsional)</Label>
                    <Input
                        id="user_id"
                        v-model="form.user_id"
                        inputmode="numeric"
                        autocomplete="off"
                        :placeholder="`Otomatis: ${nextId}`"
                        :aria-invalid="form.errors.user_id ? 'true' : undefined"
                    />
                    <p class="text-xs text-muted-foreground">
                        Kosongkan agar diisi otomatis. Untuk salesman, ID ini
                        dipakai di customer.Salesman.
                    </p>
                    <InputError :message="form.errors.user_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="username">Username</Label>
                    <Input
                        id="username"
                        v-model="form.username"
                        required
                        maxlength="10"
                        autocapitalize="characters"
                        autocomplete="off"
                        placeholder="mis. DIAN"
                        :aria-invalid="
                            form.errors.username ? 'true' : undefined
                        "
                    />
                    <p class="text-xs text-muted-foreground">
                        Maksimal 10 karakter: huruf, angka, titik, minus, atau
                        garis bawah. Dipakai untuk login dan kolom ADMIN.
                    </p>
                    <InputError :message="form.errors.username" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="permission_id">Permission (peran)</Label>
                <NativeSelect
                    id="permission_id"
                    :model-value="form.permission_id ?? ''"
                    :options="permissions"
                    placeholder="— Pilih permission —"
                    :aria-invalid="
                        form.errors.permission_id ? 'true' : undefined
                    "
                    @update:model-value="
                        form.permission_id =
                            $event === '' ||
                            $event === null ||
                            $event === undefined
                                ? null
                                : Number($event)
                    "
                />
                <p class="text-xs text-muted-foreground">
                    Peran mengikuti kolom Type: S = Sales, M = MPC, A = Admin.
                    Permission lain = tanpa akses SalesPO.
                </p>
                <InputError :message="form.errors.permission_id" />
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
                        :maxlength="passwordMax"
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
                        :maxlength="passwordMax"
                    />
                </div>
            </div>
            <p class="-mt-2 text-xs text-muted-foreground">
                Maksimal {{ passwordMax }} karakter (batas kolom user.Password).
                Bila kata sandi diganti, sesi pengguna di perangkat lain keluar
                otomatis.
            </p>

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
    </div>
</template>
