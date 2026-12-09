<?php

namespace App\Support;

use App\Models\DocumentSequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Penomoran dokumen berurutan per periode bulan: {PREFIX}-{YYMM}-{#####}, mis. PO-2612-00001.
 *
 * Wajib dipanggil di dalam transaksi database: baris sekuens dikunci (SELECT ... FOR UPDATE)
 * sampai transaksi selesai sehingga nomor tidak pernah ganda (pola sama dengan ERP SWOrdinal).
 */
final class DocumentNumber
{
    public function next(string $prefix, CarbonInterface $date): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('DocumentNumber::next() harus dipanggil di dalam transaksi database.');
        }

        $period = $date->format('ym');
        $key = $prefix.'-'.$period;

        $sequence = DocumentSequence::query()->whereKey($key)->lockForUpdate()->first();

        if ($sequence === null) {
            DB::table('document_sequences')->insertOrIgnore([
                'key' => $key,
                'last_value' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DocumentSequence::query()->whereKey($key)->lockForUpdate()->firstOrFail();
        }

        $sequence->last_value++;
        $sequence->save();

        return sprintf('%s-%s-%05d', $prefix, $period, $sequence->last_value);
    }
}
