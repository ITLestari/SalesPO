<?php

/*
|--------------------------------------------------------------------------
| Integrasi ERP (konektor di sisi ERP, koneksi HTTPS keluar)
|--------------------------------------------------------------------------
|
| SalesPO tidak terhubung ke database ERP. Konektor di sisi ERP yang memanggil API
| SalesPO: mengirim master customer/product & foto (push) dan mengambil PO (pull).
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

    // Jumlah maksimum PO per pull (GET /orders).
    'orders_pull_limit' => (int) env('INTEGRATION_ORDERS_PULL_LIMIT', 200),

    // Catatan idempotensi batch master data (di cache, tanpa tabel) disimpan N hari.
    'batch_retention_days' => (int) env('INTEGRATION_BATCH_RETENTION_DAYS', 90),

    // Jumlah maksimum baris per batch master data.
    'master_batch_limit' => (int) env('INTEGRATION_MASTER_BATCH_LIMIT', 1000),

    // Request per menit per key untuk API integrasi.
    'rate_limit_per_minute' => (int) env('INTEGRATION_RATE_LIMIT', 120),

];
