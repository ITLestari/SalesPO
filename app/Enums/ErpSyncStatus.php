<?php

namespace App\Enums;

/**
 * Status pengiriman PO posting ke ERP (lewat outbox yang di-pull konektor ERP).
 */
enum ErpSyncStatus: string
{
    case Queued = 'queued';
    case Delivered = 'delivered';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Antre ke ERP',
            self::Delivered => 'Diambil ERP',
            self::Accepted => 'Diterima ERP',
            self::Rejected => 'Ditolak ERP',
        };
    }
}
