<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Validation\ValidationException;

/**
 * Admin mengubah akun: hak akses (user.Permission) dan, opsional, kata sandi baru.
 *
 * - ID & SW tidak dapat diubah (SW dipakai sebagai productorder.CreateBy).
 * - Admin tidak dapat mencabut peran Admin akunnya sendiri.
 * - Sesi lain pengguna berakhir pada request berikutnya bila kata sandinya diganti
 *   (middleware auth.session) atau bila hak aksesnya dicabut (middleware active).
 */
final class UpdateUser
{
    /**
     * @param  array{password?: string|null, permission_id: int}  $data
     */
    public function handle(User $actor, User $user, array $data): User
    {
        $permission = Permission::query()->findOrFail((int) $data['permission_id']);

        if ($actor->is($user) && $permission->role() !== UserRole::Admin) {
            throw ValidationException::withMessages([
                'permission_id' => 'Anda tidak dapat mencabut peran Admin akun Anda sendiri.',
            ]);
        }

        $old = ['Permission' => $user->Permission];
        $user->Permission = $permission->ID;

        $passwordChanged = isset($data['password']) && $data['password'] !== '';

        if ($passwordChanged) {
            $user->Password = (string) $data['password'];
        }

        $user->save();
        $user->setRelation('permissionRecord', $permission);

        AuditTrail::record('user.updated', $user, $old, ['Permission' => $user->Permission], [
            'password_changed' => $passwordChanged,
        ], $actor);

        return $user;
    }
}
