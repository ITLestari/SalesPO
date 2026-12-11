<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\OrderNotifications;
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
     * Data pengguna dibatasi pada field yang dibutuhkan UI; kata sandi tidak pernah dikirim.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $role = $user instanceof User ? $user->role() : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => (string) $user->ID,
                    'username' => $user->SW,
                    'name' => $user->SW,
                    'role' => $role?->value,
                    'role_label' => $role?->label(),
                ] : null,
                'can' => $user instanceof User ? [
                    'create_orders' => $role !== null,
                    'manage_all_orders' => $user->canManageAllOrders(),
                    'view_recap' => $user->canManageAllOrders(),
                    'admin' => $user->isAdmin(),
                ] : null,
            ],
            'notifications' => fn (): array => [
                'unread' => $user instanceof User ? OrderNotifications::unreadCount($user) : 0,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
