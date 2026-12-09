<?php

namespace App\Enums;

/**
 * Keperluan baris order, selaras worksuggestion.Purpose di ERP.
 * Baris "STOK" pada formulir kertas = Stock (customer_id = 0).
 */
enum OrderPurpose: string
{
    case Customer = 'Customer';
    case Stock = 'Stock';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Customer',
            self::Stock => 'Stok',
        };
    }
}
