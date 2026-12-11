<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian: ->middleware('role:admin') atau 'role:mpc,admin'.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $allowed = array_map(
            fn (string $role): UserRole => UserRole::tryFrom($role) ?? throw new InvalidArgumentException("Peran tidak dikenal: {$role}"),
            $roles,
        );

        abort_unless($user instanceof User && $user->hasRole(...$allowed), 403, 'Anda tidak memiliki akses ke halaman ini.');

        return $next($request);
    }
}
