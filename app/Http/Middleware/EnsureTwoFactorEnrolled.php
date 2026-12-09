<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Peran MPC & Admin wajib mengaktifkan 2FA (TOTP) sebelum memakai aplikasi.
 * Halaman keamanan, konfirmasi kata sandi, 2FA, dan logout tetap dapat diakses.
 */
class EnsureTwoFactorEnrolled
{
    /**
     * @var list<string>
     */
    private const ALLOWED_ROUTES = [
        'security.edit',
        'user-password.update',
        'password.confirm',
        'password.confirm.*',
        'password.confirmation',
        'two-factor.*',
        'passkey.*',
        'passkeys.*',
        'logout',
        'profile.*',
        'appearance.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            ! $user instanceof User
            || ! config('security.enforce_two_factor', true)
            || ! $user->requiresTwoFactor()
            || $user->hasConfirmedTwoFactor()
            || $request->routeIs(...self::ALLOWED_ROUTES)
        ) {
            return $next($request);
        }

        $message = 'Peran '.$user->role->label().' wajib mengaktifkan autentikasi dua faktor (2FA) sebelum melanjutkan.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        Inertia::flash('toast', ['type' => 'warning', 'message' => $message]);

        return redirect()->route('security.edit');
    }
}
