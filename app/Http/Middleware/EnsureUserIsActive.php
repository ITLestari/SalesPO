<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengakhiri sesi pengguna yang tidak lagi punya peran SalesPO (permission.Type diubah atau
 * baris permission dihapus), walau sesi lamanya masih berlaku. Tabel user tidak punya kolom
 * status aktif; akses dicabut lewat permission (ADR-0007).
 */
class EnsureUserIsActive
{
    private const MESSAGE = 'Akun Anda tidak memiliki akses ke SalesPO. Hubungi admin.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->hasAccess()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => self::MESSAGE], 401);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => self::MESSAGE]);

            return redirect()->route('login');
        }

        return $next($request);
    }
}
