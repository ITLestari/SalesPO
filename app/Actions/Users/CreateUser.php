<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\AuditTrail;
use App\Support\TransactionRetry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin membuat akun di tabel `user` (registrasi publik dimatikan).
 * ID kosong → MAX(ID) + 1. Kata sandi disimpan teks biasa (ADR-0007).
 */
final class CreateUser
{
    /**
     * @param  array{user_id?: int|null, username: string, password: string, permission_id: int}  $data
     */
    public function handle(?User $actor, array $data): User
    {
        try {
            $user = DB::transaction(function () use ($data): User {
                $id = isset($data['user_id']) && (int) $data['user_id'] > 0
                    ? (int) $data['user_id']
                    : (int) User::query()->lockForUpdate()->max('ID') + 1;

                return User::query()->create([
                    'ID' => $id,
                    'SW' => trim($data['username']),
                    'Password' => $data['password'],
                    'Permission' => (int) $data['permission_id'],
                ]);
            }, TransactionRetry::ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'user_id' => 'ID pengguna sudah dipakai. Kosongkan ID agar diisi otomatis, lalu simpan ulang.',
            ]);
        }

        AuditTrail::record('user.created', $user, new: [
            'ID' => $user->ID,
            'SW' => $user->SW,
            'Permission' => $user->Permission,
        ], user: $actor);

        return $user;
    }
}
