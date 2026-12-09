<?php

use App\Support\DocumentNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function nextNumber(string $prefix, string $date): string
{
    return DB::transaction(fn () => app(DocumentNumber::class)->next($prefix, CarbonImmutable::parse($date)));
}

test('format nomor {PREFIX}-{YYMM}-{#####} dan berurutan', function () {
    expect(nextNumber('PO', '2026-12-09'))->toBe('PO-2612-00001')
        ->and(nextNumber('PO', '2026-12-31'))->toBe('PO-2612-00002')
        ->and(nextNumber('PO', '2026-12-01'))->toBe('PO-2612-00003');
});

test('urutan dimulai ulang setiap bulan dan terpisah per prefix', function () {
    nextNumber('PO', '2026-12-09');

    expect(nextNumber('PO', '2027-01-02'))->toBe('PO-2701-00001')
        ->and(nextNumber('RK', '2026-12-09'))->toBe('RK-2612-00001')
        ->and(nextNumber('PO', '2026-12-10'))->toBe('PO-2612-00002');
});
