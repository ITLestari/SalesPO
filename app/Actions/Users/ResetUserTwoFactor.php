<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * Admin mereset 2FA pengguna yang kehilangan perangkat autentikator; pengguna wajib
 * mendaftar ulang 2FA saat login berikutnya (bila perannya mewajibkan).
 */
final class ResetUserTwoFactor
{
    public function handle(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user): void {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();

            DB::table('sessions')->where('user_id', $user->id)->delete();

            AuditTrail::record('user.two_factor_reset', $user, user: $actor);
        });
    }
}
