<?php

namespace App\Enums;

/**
 * Peran pengguna SalesPO.
 *
 * - Sales : mengisi jumlah order untuk customer miliknya sendiri.
 * - MPC   : menyetujui (posting) PO dan menurunkannya menjadi Form Order ERP.
 * - Admin : mengelola akun, memantau sinkronisasi; punya semua hak MPC.
 */
enum UserRole: string
{
    case Sales = 'sales';
    case Mpc = 'mpc';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Sales => 'Sales',
            self::Mpc => 'MPC',
            self::Admin => 'Admin',
        };
    }

    /**
     * Peran approver & admin wajib 2FA (kriteria keamanan proyek).
     */
    public function requiresTwoFactor(): bool
    {
        return $this !== self::Sales;
    }

    /**
     * Dapat melihat & mengelola PO seluruh sales.
     */
    public function canManageAllOrders(): bool
    {
        return $this !== self::Sales;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $role) => ['value' => $role->value, 'label' => $role->label()],
            self::cases(),
        );
    }
}
