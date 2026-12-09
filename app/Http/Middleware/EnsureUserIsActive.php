<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengakhiri sesi pengguna yang dinonaktifkan admin, walau sesi lamanya masih berlaku.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akun Anda dinonaktifkan. Hubungi admin.'], 401);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'Akun Anda dinonaktifkan. Hubungi admin.']);

            return redirect()->route('login');
        }

        return $next($request);
    }
}
