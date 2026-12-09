<?php

namespace App\Enums;

/**
 * Status PO, selaras konvensi ERP (worksuggestion.Active):
 * A = Aktif (diajukan, masih dapat diubah), P = Posting (disetujui MPC, read-only),
 * C = Batal. Draft hanya ada di perangkat (IndexedDB) sebelum dikirim.
 */
enum PurchaseOrderStatus: string
{
    case Active = 'A';
    case Posted = 'P';
    case Cancelled = 'C';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Posted => 'Posting',
            self::Cancelled => 'Batal',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Active => 'Menunggu persetujuan MPC',
            self::Posted => 'Disetujui MPC',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function isEditable(): bool
    {
        return $this === self::Active;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status) => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
