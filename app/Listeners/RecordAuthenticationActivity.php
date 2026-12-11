<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * Audit log aktivitas autentikasi (didaftarkan otomatis lewat event discovery).
 * Kata sandi tidak pernah dicatat; hanya username yang dicoba.
 */
class RecordAuthenticationActivity
{
    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            AuditTrail::record('auth.login', $event->user, user: $event->user);
        }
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
}
