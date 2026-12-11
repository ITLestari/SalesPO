<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/security';

/**
 * Ganti kata sandi akun (kolom user.Password). Autentikasi dua faktor & passkey
 * ditunda karena tabel user tidak punya kolom untuk menyimpannya (ADR-0007).
 */
const props = defineProps<{
    passwordRules: string;
    passwordMax: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Keamanan akun',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Keamanan akun" />

    <h1 class="sr-only">Keamanan akun</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Ubah kata sandi"
            :description="`Gunakan kata sandi yang sulit ditebak, maksimal ${props.passwordMax} karakter. Sesi di perangkat lain akan keluar otomatis.`"
        />

        <Form
            v-bind="SecurityController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="current_password">Kata sandi saat ini</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    class="mt-1 block w-full"
                    autocomplete="current-password"
                    placeholder="Kata sandi saat ini"
                    :aria-invalid="errors.current_password ? 'true' : undefined"
                />
                <InputError :message="errors.current_password" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Kata sandi baru</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    placeholder="Kata sandi baru"
                    :maxlength="props.passwordMax"
                    :passwordrules="props.passwordRules"
                    :aria-invalid="errors.password ? 'true' : undefined"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation"
                    >Ulangi kata sandi baru</Label
                >
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    class="mt-1 block w-full"
                    autocomplete="new-password"
                    placeholder="Ulangi kata sandi baru"
                    :maxlength="props.passwordMax"
                    :passwordrules="props.passwordRules"
                    :aria-invalid="
                        errors.password_confirmation ? 'true' : undefined
                    "
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="flex items-center gap-4">
                <Button
                    :disabled="processing"
                    data-test="update-password-button"
                >
                    <Spinner v-if="processing" />
                    Simpan kata sandi
                </Button>
            </div>
        </Form>
    </div>

    <Alert>
        <Info />
        <AlertTitle>Autentikasi dua faktor belum tersedia</AlertTitle>
        <AlertDescription>
            Struktur tabel user saat ini belum memiliki kolom untuk menyimpan
            2FA atau passkey. Jaga kerahasiaan kata sandi dan keluar dari
            perangkat bersama setelah dipakai.
        </AlertDescription>
    </Alert>
</template>
