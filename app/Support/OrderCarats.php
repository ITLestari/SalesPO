<?php

namespace App\Support;

use App\Models\ProductOrderItem;

/**
 * Kolom kadar grid order = kolom qty tabel productorderitem (Carat6K, Carat8K, Carat16K, Carat17K),
 * urut seperti formulir kertas. Warna penanda dari config salespo.order.carats.
 *
 * Kolom 8KP dan 17KP pada formulir kertas belum ada di tabel pengguna sehingga belum didukung.
 */
final class OrderCarats
{
    /**
     * Kadar yang punya kolom di productorderitem. Jangan diubah tanpa perubahan struktur tabel.
     */
    private const IDS = [6, 8, 16, 17];

    /**
     * @return list<array{id: int, code: string, color: string, column: string}>
     */
    public static function all(): array
    {
        /** @var array<int, string> $colors */
        $colors = (array) config('salespo.order.carats', []);

        return array_map(fn (int $carat): array => [
            'id' => $carat,
            'code' => $carat.'K',
            'color' => (string) ($colors[$carat] ?? '#808080'),
            'column' => ProductOrderItem::column($carat),
        ], self::IDS);
    }

    /**
     * @return list<int>
     */
    public static function ids(): array
    {
        return self::IDS;
    }
}
