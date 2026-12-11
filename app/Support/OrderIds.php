<?php

namespace App\Support;

use App\Models\ProductOrder;
use App\Models\ProductOrderItem;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Nomor PO (productorder.ID = productorderitem.IDM) tanpa AUTO_INCREMENT (ADR-0007).
 *
 * ID baru = MAX(productorder.ID, productorderitem.IDM, ID tertinggi yang pernah dihapus) + 1.
 *
 * Tanpa angka "ID tertinggi yang pernah dihapus", menghapus PO ber-ID tertinggi membuat PO
 * berikutnya memakai ulang ID yang sama. PO baru itu lalu terlewat oleh notifikasi MPC
 * (ID > penanda terakhir dilihat) dan oleh tarikan konektor ERP (after_id).
 *
 * Angka itu disimpan sebagai berkas kecil di disk privat `local` (storage/app/private), bukan di
 * cache, agar tidak ikut hilang oleh `cache:clear`. Cadangkan folder itu bersama foto produk.
 */
final class OrderIds
{
    private const FILE = 'salespo/max-deleted-order-id';

    /**
     * ID untuk PO berikutnya. Panggil di dalam transaksi: baris ber-ID tertinggi dikunci
     * (SELECT ... FOR UPDATE) agar kiriman bersamaan tidak mendapat ID yang sama.
     */
    public static function next(): int
    {
        $orderMax = (int) ProductOrder::query()->lockForUpdate()->max('ID');
        $itemMax = (int) ProductOrderItem::query()->lockForUpdate()->max('IDM');

        return max($orderMax, $itemMax, self::maxDeleted()) + 1;
    }

    /**
     * Catat ID PO yang dihapus. Panggil di dalam transaksi hapus, sebelum commit, agar pembuat
     * PO yang sedang menunggu kunci baris sudah membaca angka terbaru.
     */
    public static function rememberDeleted(int $id): void
    {
        Cache::lock('salespo:max-deleted-order-id', 10)->block(5, function () use ($id): void {
            if ($id > self::maxDeleted()) {
                self::disk()->put(self::FILE, (string) $id);
            }
        });
    }

    public static function maxDeleted(): int
    {
        $disk = self::disk();

        if (! $disk->exists(self::FILE)) {
            return 0;
        }

        $value = trim((string) $disk->get(self::FILE));

        return ctype_digit($value) ? (int) $value : 0;
    }

    private static function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
