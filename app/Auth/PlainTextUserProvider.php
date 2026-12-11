<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use SensitiveParameter;

/**
 * Provider autentikasi untuk tabel `user` milik pengguna (ADR-0007).
 *
 * - Login memakai kolom SW (username), tidak membedakan huruf besar/kecil.
 * - Kata sandi di kolom Password adalah TEKS BIASA (keputusan pemilik agar sama dengan aplikasi
 *   lain); dibandingkan dengan waktu konstan, tidak pernah di-hash ulang.
 * - Tabel tidak punya kolom remember token: "Ingat saya" tidak didukung.
 *
 * Provider bawaan Laravel akan meng-hash ulang kata sandi teks biasa saat login
 * (rehashPasswordIfRequired) sehingga merusak data aplikasi lain; karena itu dimatikan di sini.
 */
class PlainTextUserProvider extends EloquentUserProvider
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    public function retrieveByCredentials(#[SensitiveParameter] array $credentials): ?Authenticatable
    {
        $username = trim((string) ($credentials['username'] ?? $credentials['SW'] ?? ''));

        if ($username === '' || mb_strlen($username) > 10) {
            return null;
        }

        $user = $this->newModelQuery()->where('SW', $username)->first();

        return $user instanceof Authenticatable ? $user : null;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function validateCredentials(Authenticatable $user, #[SensitiveParameter] array $credentials): bool
    {
        $password = $credentials['password'] ?? null;

        if (! is_string($password) || ! $user instanceof User) {
            return false;
        }

        return $user->passwordMatches($password);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function rehashPasswordIfRequired(Authenticatable $user, #[SensitiveParameter] array $credentials, bool $force = false): void
    {
        // Sengaja kosong: kata sandi tetap teks biasa (ADR-0007).
    }

    /**
     * @param  mixed  $identifier
     * @param  string  $token
     */
    public function retrieveByToken($identifier, #[SensitiveParameter] $token): ?Authenticatable
    {
        return null;
    }

    /**
     * @param  string  $token
     */
    public function updateRememberToken(Authenticatable $user, #[SensitiveParameter] $token): void
    {
        // Tidak ada kolom remember token.
    }
}
