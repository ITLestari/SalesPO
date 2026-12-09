<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * Admin membuat akun (registrasi publik dimatikan, ADR-0004).
 */
final class CreateUser
{
    /**
     * @param  array{name: string, username: string, email?: string|null, password: string, role: string, employee_id?: int|null, is_active?: bool}  $data
     */
    public function handle(User $actor, array $data): User
    {
        return DB::transaction(function () use ($actor, $data): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'username' => mb_strtolower(trim($data['username'])),
                'email' => $data['email'] ?? null,
                'password' => $data['password'],
                'role' => UserRole::from($data['role']),
                'employee_id' => $data['employee_id'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            AuditTrail::record('user.created', $user, new: [
                'username' => $user->username,
                'role' => $user->role->value,
                'employee_id' => $user->employee_id,
                'is_active' => $user->is_active,
            ], user: $actor);

            return $user;
        });
    }
}
