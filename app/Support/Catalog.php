<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

/**
 * Katalog produk untuk perangkat (IndexedDB, dipakai offline).
 *
 * Tabel product tidak punya kolom updated_at, sehingga sinkronisasi memakai "versi katalog":
 * hash isi produk aktif + daftar foto. Kursor = versi + ID terakhir. Bila versi berubah di
 * tengah/sesudah unduhan, server menjawab 422 dan perangkat mengunduh ulang katalog dari awal.
 */
final class Catalog
{
    private const VERSION_CACHE_KEY = 'salespo:catalog-version';

    public static function version(): string
    {
        return (string) Cache::remember(self::VERSION_CACHE_KEY, (int) config('salespo.catalog.version_ttl_seconds', 300), function (): string {
            $context = hash_init('sha256');

            foreach (Product::query()->active()->select(['ID', 'Model', 'SerialNo', 'Description', 'UploadDate', 'Active', 'Platform'])->lazyById(1000, 'ID') as $product) {
                hash_update($context, (string) json_encode([
                    $product->ID,
                    $product->Model,
                    $product->SerialNo,
                    $product->Description,
                    $product->UploadDate?->toDateString(),
                    $product->Platform,
                ])."\n");
            }

            hash_update($context, (string) json_encode(ProductPhotos::index()));

            return substr(hash_final($context), 0, 16);
        });
    }

    /**
     * Dipanggil setelah master produk atau foto berubah.
     */
    public static function forget(): void
    {
        Cache::forget(self::VERSION_CACHE_KEY);
        ProductPhotos::forget();
    }

    public static function encodeCursor(string $version, int $lastId): string
    {
        return rtrim(strtr(base64_encode($version.'|'.$lastId), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    public static function decodeCursor(string $cursor): ?array
    {
        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);

        if ($decoded === false || preg_match('/^([0-9a-f]{16})\|(\d{1,10})$/', $decoded, $matches) !== 1) {
            return null;
        }

        return [$matches[1], (int) $matches[2]];
    }
}
