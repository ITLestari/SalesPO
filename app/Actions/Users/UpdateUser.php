<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin mengubah akun: nama, email, peran, tautan salesman ERP, status aktif, dan
 * (opsional) kata sandi baru. Menonaktifkan akun langsung mengakhiri semua sesinya.
 */
final class UpdateUser
{
    /**
     * @param  array{name: string, email?: string|null, password?: string|null, role: string, employee_id?: int|null, is_active?: bool}  $data
     */
    public function handle(User $actor, User $user, array $data): User
    {
        $role = UserRole::from($data['role']);
        $isActive = (bool) ($data['is_active'] ?? true);

        if ($actor->is($user) && (! $isActive || $role !== UserRole::Admin)) {
            throw ValidationException::withMessages([
                'role' => 'Anda tidak dapat menonaktifkan atau menurunkan peran akun Anda sendiri.',
            ]);
        }

        return DB::transaction(function () use ($actor, $user, $data, $role, $isActive): User {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'role' => $role,
                'employee_id' => $data['employee_id'] ?? null,
                'is_active' => $isActive,
            ]);

            $passwordChanged = isset($data['password']) && $data['password'] !== '';

            if ($passwordChanged) {
                $user->password = $data['password'];
            }

            $changes = array_keys($user->getDirty());
            $old = array_intersect_key($user->getOriginal(), array_flip(array_diff($changes, ['password'])));
            $new = array_intersect_key($user->getAttributes(), array_flip(array_diff($changes, ['password'])));

            $user->save();

            if (! $user->is_active || $passwordChanged) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            AuditTrail::record('user.updated', $user, self::scalar($old), self::scalar($new), [
                'password_changed' => $passwordChanged,
            ], $actor);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function scalar(array $values): array
    {
        return array_map(
            fn (mixed $value): mixed => $value instanceof \BackedEnum ? $value->value : $value,
            $values,
        );
    }
}
