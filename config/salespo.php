<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi bisnis SalesPO
|--------------------------------------------------------------------------
|
| Nilai di sini menyelaraskan SalesPO dengan ERP (lihat docs/erp-knowledge)
| dan formulir kertas DokumenOrder. Ubah lewat .env bila diperlukan.
|
*/

return [

    'order' => [
        // Kolom kadar pada grid order, urut seperti formulir kertas:
        // 6K (1), 8K (3), 8KP (13), 16K (4), 17K (5), 17KP (6) = productcarat.ID ERP.
        'carat_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('SALESPO_ORDER_CARAT_IDS', '1,3,13,4,5,6')),
        ))),

        // Warna penanda kadar, sama dengan ERP (FormOrderProduksiDCController): ID kadar => hex.
        'carat_colors' => [
            1 => '#0000FF',
            3 => '#00FF00',
            13 => '#CFB370',
            4 => '#FF0000',
            5 => '#FF6E01',
            6 => '#FF00FF',
        ],
        'carat_default_color' => '#808080',

        // Tanggal kebutuhan default = Tanggal + N bulan (selaras ERP: RequireDate = TransDate + 1 bulan).
        'require_date_months' => (int) env('SALESPO_REQUIRE_DATE_MONTHS', 1),

        // Tanggal order boleh mundur maksimal N hari (draf offline yang baru terkirim).
        'max_backdate_days' => (int) env('SALESPO_MAX_BACKDATE_DAYS', 30),

        // Batas qty per sel grid (pengaman input).
        'max_qty_per_cell' => (int) env('SALESPO_MAX_QTY_PER_CELL', 9999),

        // Batas jumlah baris customer per PO.
        'max_lines' => 200,

        // shorttext.Type untuk master Warna Sepuh di ERP.
        'sepuh_type' => 'Sepuh Variation',

        // Kode tampilan baris stok (customer_id = 0).
        'stock_code' => 'STOK',

        // Prefix nomor PO SalesPO (berbeda dari ID Form Order ERP "YYMM####").
        'number_prefix' => env('SALESPO_NUMBER_PREFIX', 'PO'),

        'per_page' => 20,
    ],

    'catalog' => [
        // Ukuran halaman sinkronisasi katalog ke perangkat.
        'page_size' => 500,

        // Baris yang diubah < N detik terakhir ditahan sampai sinkron berikutnya
        // agar kursor (updated_at, id) tidak melompati transaksi yang belum commit.
        'sync_margin_seconds' => (int) env('SALESPO_CATALOG_SYNC_MARGIN', 5),

        // Kode ukuran "tanpa ukuran" di ERP (designsize.SW).
        'no_size_codes' => ['000', ''],
    ],

    'photos' => [
        // Foto produk disimpan di luar folder public dan disajikan lewat controller ber-auth.
        'disk' => env('SALESPO_PHOTO_DISK', 'local'),
        'directory' => 'product-photos',
        'max_kb' => (int) env('SALESPO_PHOTO_MAX_KB', 2048),
        'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    'audit' => [
        // Masa simpan audit log (hari) sebelum dipangkas oleh `model:prune`.
        'retention_days' => (int) env('SALESPO_AUDIT_RETENTION_DAYS', 730),
    ],

];
