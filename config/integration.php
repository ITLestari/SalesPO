<?php

/*
|--------------------------------------------------------------------------
| Integrasi ERP (konektor di sisi ERP, koneksi HTTPS keluar)
|--------------------------------------------------------------------------
|
| ERP tidak terekspos ke internet, sehingga konektor di sisi ERP yang memanggil
| API SalesPO: mengirim master data (push) dan mengambil order posting (pull).
| Setiap request ditandatangani HMAC-SHA256 (lihat docs/05-integration.md).
|
| Dua kunci dapat aktif bersamaan untuk rotasi tanpa downtime.
|
*/

$keys = [];

foreach ([
    [env('INTEGRATION_KEY_ID'), env('INTEGRATION_SECRET')],
    [env('INTEGRATION_KEY_ID_NEXT'), env('INTEGRATION_SECRET_NEXT')],
] as [$keyId, $secret]) {
    if (is_string($keyId) && $keyId !== '' && is_string($secret) && strlen($secret) >= 32) {
        $keys[$keyId] = $secret;
    }
}

return [

    'enabled' => (bool) env('INTEGRATION_ENABLED', true),

    // key_id => secret (minimal 32 karakter).
    'keys' => $keys,

    // Toleransi selisih waktu (detik) untuk header X-SalesPO-Timestamp (anti-replay).
    'tolerance_seconds' => (int) env('INTEGRATION_TOLERANCE_SECONDS', 300),

    // Opsional: batasi IP publik konektor ERP (pisahkan dengan koma).
    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('INTEGRATION_ALLOWED_IPS', '')),
    ))),

    // Jumlah maksimum event outbox per pull.
    'outbox_batch_limit' => (int) env('INTEGRATION_OUTBOX_BATCH_LIMIT', 50),

    // Event yang sudah diambil tetapi belum di-ack dikirim ulang setelah N detik (at-least-once).
    'redelivery_seconds' => (int) env('INTEGRATION_REDELIVERY_SECONDS', 300),

    // Event outbox yang sudah di-ack dipangkas setelah N hari.
    'outbox_retention_days' => (int) env('INTEGRATION_OUTBOX_RETENTION_DAYS', 180),

    // Catatan idempotensi batch master data dipangkas setelah N hari.
    'batch_retention_days' => (int) env('INTEGRATION_BATCH_RETENTION_DAYS', 90),

    // Jumlah maksimum baris per batch master data.
    'master_batch_limit' => (int) env('INTEGRATION_MASTER_BATCH_LIMIT', 1000),

    // Request per menit per key untuk API integrasi.
    'rate_limit_per_minute' => (int) env('INTEGRATION_RATE_LIMIT', 120),

];
