<?php

namespace App\Support;

/**
 * Jumlah percobaan untuk DB::transaction($callback, TransactionRetry::ATTEMPTS).
 *
 * Laravel mengulang transaksi otomatis bila database memutusnya karena error konkurensi
 * (deadlock atau lock wait timeout di MySQL InnoDB). Contohnya dua kiriman PO bersamaan yang
 * sama-sama mengunci MAX(ID) dengan SELECT ... FOR UPDATE. SQLite tidak mengalami hal ini.
 */
final class TransactionRetry
{
    public const ATTEMPTS = 3;
}
