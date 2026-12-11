<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\User;

/**
 * Data referensi form order (disimpan juga di IndexedDB perangkat agar bisa offline):
 * salesman (user berperan Sales), customer (customer.Salesman = user.ID), kolom kadar, pengaturan.
 *
 * Sales hanya menerima datanya sendiri; MPC/Admin menerima semua salesman & customer.
 */
final class ReferenceData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(User $user): array
    {
        $manageAll = $user->canManageAllOrders();

        $salesmen = User::query()
            ->withRole(UserRole::Sales)
            ->when(! $manageAll, fn ($query) => $query->whereKey($user->ID))
            ->orderBy('SW')
            ->get(['ID', 'SW'])
            ->map(fn (User $salesman): array => [
                'id' => $salesman->ID,
                'code' => $salesman->SW,
                'name' => $salesman->SW,
            ])->values()->all();

        $customers = Customer::query()
            ->when(! $manageAll, fn ($query) => $query->where('Salesman', $user->ID))
            ->orderBy('Description')
            ->get(['ID', 'Description', 'Salesman'])
            ->map(fn (Customer $customer): array => $customer->toReferenceArray())
            ->values()->all();

        return [
            'user' => (string) $user->ID,
            'salesmen' => $salesmen,
            'customers' => $customers,
            'carats' => OrderCarats::all(),
            'settings' => self::settings(),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{max_qty_per_cell: int, max_lines: int, stock_code: string}
     */
    public static function settings(): array
    {
        return [
            'max_qty_per_cell' => (int) config('salespo.order.max_qty_per_cell', 9999),
            'max_lines' => (int) config('salespo.order.max_lines', 200),
            'stock_code' => (string) config('salespo.order.stock_code', 'STOK'),
        ];
    }
}
