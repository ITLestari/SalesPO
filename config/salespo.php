<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi bisnis SalesPO
|--------------------------------------------------------------------------
|
| SalesPO memakai PERSIS 6 tabel milik pengguna (Doc/StrukturDB.md): user,
| permission, customer, product, productorder, productorderitem. SalesPO tidak
| menjalankan DDL apa pun di database tersebut (ADR-0007). Ubah lewat .env.
|
*/

return [

    'roles' => [
        // Peran ditentukan oleh permission.Type milik user (user.Permission → permission.ID).
        // Kode lain berarti pengguna tidak punya akses ke SalesPO.
        'sales' => (string) env('SALESPO_PERMISSION_TYPE_SALES', 'S'),
        'mpc' => (string) env('SALESPO_PERMISSION_TYPE_MPC', 'M'),
        'admin' => (string) env('SALESPO_PERMISSION_TYPE_ADMIN', 'A'),

        // Opsional: bila tabel permission juga dipakai aplikasi lain, isi dengan nilai
        // permission.Module khusus SalesPO (mis. "SalesPO") agar hak akses aplikasi lain
        // tidak ikut memberi akses ke SalesPO. Kosong = Module tidak diperiksa.
        'module' => env('SALESPO_PERMISSION_MODULE') ?: null,
    ],

    'order' => [
        // Kolom kadar = kolom productorderitem (Carat6K, Carat8K, Carat16K, Carat17K), urut seperti
        // formulir kertas. Warna penanda sama dengan ERP.
        'carats' => [
            6 => '#0000FF',
            8 => '#00FF00',
            16 => '#FF0000',
            17 => '#FF6E01',
        ],

        // Batas qty per sel grid (pengaman input).
        'max_qty_per_cell' => (int) env('SALESPO_MAX_QTY_PER_CELL', 9999),

        // Batas jumlah baris customer per kiriman (satu baris = satu productorder).
        'max_lines' => 200,

        // Baris stok memakai productorderitem.Customer = 0.
        'stock_code' => 'STOK',

        'per_page' => 20,

        // Kunci idempotensi kiriman PO (client_key dari perangkat) disimpan di cache selama N hari
        // agar kiriman ulang dari antrean offline tidak membuat PO ganda.
        'idempotency_days' => (int) env('SALESPO_IDEMPOTENCY_DAYS', 30),
    ],

    'product' => [
        // Nilai product.Active untuk produk yang boleh dipesan (ERP memakai 'Y').
        'active_value' => (string) env('SALESPO_PRODUCT_ACTIVE_VALUE', 'Y'),
    ],

    'catalog' => [
        // Ukuran halaman sinkronisasi katalog ke perangkat.
        'page_size' => 500,

        // Versi katalog (hash isi tabel product) di-cache selama N detik.
        'version_ttl_seconds' => (int) env('SALESPO_CATALOG_VERSION_TTL', 300),
    ],

    'photos' => [
        // Foto produk = berkas {product.ID}.jpg|png|webp di disk privat (tanpa kolom database),
        // disajikan lewat controller ber-auth.
        'disk' => env('SALESPO_PHOTO_DISK', 'local'),
        'directory' => 'product-photos',
        'max_kb' => (int) env('SALESPO_PHOTO_MAX_KB', 2048),
        'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    'password' => [
        // user.Password varchar(20) menyimpan kata sandi TEKS BIASA (keputusan pemilik, ADR-0007).
        // Batas atas mengikuti panjang kolom.
        'min' => (int) env('SALESPO_PASSWORD_MIN', 8),
        'max' => 20,
    ],

    'notifications' => [
        // Penanda "PO terakhir yang sudah dilihat" MPC/Admin disimpan di cache (tanpa tabel).
        'marker_days' => 365,
    ],

    // Audit log: berkas storage/logs/audit-YYYY-MM-DD.log, lihat channel "audit" di config/logging.php
    // (retensi SALESPO_AUDIT_RETENTION_DAYS).

];
