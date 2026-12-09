<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * Data pengguna dibatasi pada field yang dibutuhkan UI (ID internal tidak dikirim).
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user instanceof User ? [
                    'ulid' => $user->ulid,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'avatar' => null,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'employee_id' => $user->employee_id,
                    'two_factor_enabled' => $user->hasConfirmedTwoFactor(),
                    'requires_two_factor' => $user->requiresTwoFactor() && (bool) config('security.enforce_two_factor', true),
                ] : null,
                'can' => $user instanceof User ? [
                    'create_orders' => $user->canManageAllOrders() || $user->employee_id !== null,
                    'manage_all_orders' => $user->canManageAllOrders(),
                    'approve_orders' => $user->hasRole(UserRole::Mpc, UserRole::Admin),
                    'admin' => $user->isAdmin(),
                ] : null,
            ],
            'notifications' => fn (): array => [
                'unread' => $user instanceof User ? $user->unreadNotifications()->count() : 0,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
