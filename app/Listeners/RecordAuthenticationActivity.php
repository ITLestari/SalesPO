<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Fortify;

/**
 * Audit log aktivitas autentikasi (didaftarkan otomatis lewat event discovery).
 * Kata sandi tidak pernah dicatat; hanya username yang dicoba.
 */
class RecordAuthenticationActivity
{
    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        // Tanpa menyentuh updated_at.
        User::query()->whereKey($event->user->id)->update(['last_login_at' => now()]);

        AuditTrail::record('auth.login', $event->user, metadata: ['remember' => $event->remember], user: $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        AuditTrail::record('auth.failed', metadata: [
            'username' => Str::limit((string) ($event->credentials[Fortify::username()] ?? ''), 60, ''),
        ], user: $event->user instanceof User ? $event->user : null);
    }

    public function handleLockout(Lockout $event): void
    {
        AuditTrail::record('auth.lockout', metadata: [
            'username' => Str::limit((string) $event->request->input(Fortify::username(), ''), 60, ''),
        ]);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            AuditTrail::record('auth.logout', $event->user, user: $event->user);
        }
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            AuditTrail::record('auth.password_reset', $event->user, user: $event->user);
        }
    }

    public function handleTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        AuditTrail::record('auth.two_factor_enabled', $event->user, user: $event->user);
    }

    public function handleTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        AuditTrail::record('auth.two_factor_disabled', $event->user, user: $event->user);
    }
}
