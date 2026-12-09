<?php

namespace App\Support;

use App\Models\Erp\Customer;
use App\Models\Erp\Employee;
use App\Models\Erp\ShortText;
use App\Models\User;

/**
 * Data referensi kecil untuk form order (disimpan juga di IndexedDB perangkat agar bisa offline):
 * salesman, customer, kolom kadar, warna sepuh, dan pengaturan order.
 */
final class ReferenceData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(User $user): array
    {
        $salesmen = Employee::query()->active()
            ->when(! $user->canManageAllOrders(), fn ($query) => $query->whereKey($user->employee_id ?? 0))
            ->orderBy('SW')
            ->get(['ID', 'SW', 'Description'])
            ->map(fn (Employee $employee): array => [
                'id' => $employee->ID,
                'code' => $employee->SW,
                'name' => $employee->Description,
            ])->all();

        $customers = Customer::query()->active()
            ->whereNotNull('Salesman')
            ->when(! $user->canManageAllOrders(), fn ($query) => $query->where('Salesman', $user->employee_id ?? 0))
            ->orderBy('SW')
            ->get(['ID', 'SW', 'Description', 'Salesman'])
            ->map(fn (Customer $customer): array => [
                'id' => $customer->ID,
                'code' => $customer->SW,
                'name' => $customer->Description,
                'salesman_id' => $customer->Salesman,
            ])->all();

        $sepuh = ShortText::query()->sepuh()->active()
            ->orderBy('Description')
            ->get(['ID', 'SW', 'Description'])
            ->map(fn (ShortText $text): array => [
                'id' => $text->ID,
                'code' => $text->SW,
                'label' => $text->Description,
            ])->all();

        return [
            'user' => $user->ulid,
            'salesmen' => $salesmen,
            'customers' => $customers,
            'carats' => OrderCarats::all(),
            'sepuh' => $sepuh,
            'settings' => [
                'require_date_months' => (int) config('salespo.order.require_date_months'),
                'max_backdate_days' => (int) config('salespo.order.max_backdate_days'),
                'max_qty_per_cell' => (int) config('salespo.order.max_qty_per_cell'),
                'max_lines' => (int) config('salespo.order.max_lines'),
                'stock_code' => (string) config('salespo.order.stock_code'),
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
