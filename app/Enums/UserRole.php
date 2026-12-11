<?php

namespace App\Enums;

/**
 * Peran pengguna SalesPO, diturunkan dari permission.Type (config salespo.roles).
 *
 * - Sales : mengisi jumlah order untuk customer miliknya sendiri.
 * - MPC   : melihat, merekap, dan mencetak semua PO, lalu memprosesnya di ERP.
 * - Admin : semua hak MPC + mengelola akun.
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
     * Dapat melihat & mengelola PO seluruh sales.
     */
    public function canManageAllOrders(): bool
    {
        return $this !== self::Sales;
    }

    /**
     * Kode permission.Type untuk peran ini.
     */
    public function permissionType(): string
    {
        return (string) config('salespo.roles.'.$this->value);
    }

    /**
     * Peran untuk kode permission.Type; null bila kode tidak memberi akses ke SalesPO.
     */
    public static function fromPermissionType(?string $type): ?self
    {
        if ($type === null || trim($type) === '') {
            return null;
        }

        foreach (self::cases() as $role) {
            if (strcasecmp(trim($type), $role->permissionType()) === 0) {
                return $role;
            }
        }

        return null;
    }
}
