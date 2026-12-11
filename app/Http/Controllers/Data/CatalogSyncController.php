<?php

namespace App\Http\Controllers\Data;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\Catalog;
use App\Support\ProductPhotos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sinkronisasi katalog produk aktif ke perangkat (IndexedDB) per halaman.
 *
 * Tabel product tidak punya updated_at, sehingga kursor = versi katalog + ID terakhir:
 * - tanpa kursor: unduhan penuh dari awal (`full: true`);
 * - kursor dengan versi yang sama: lanjutkan halaman berikutnya (kosong bila sudah lengkap);
 * - kursor dengan versi berbeda: 422, perangkat mengulang unduhan penuh.
 */
class CatalogSyncController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cursor' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:10', 'max:1000'],
        ]);

        $limit = (int) ($validated['limit'] ?? config('salespo.catalog.page_size', 500));
        $version = Catalog::version();
        $lastId = 0;

        if (($validated['cursor'] ?? '') !== '') {
            $cursor = Catalog::decodeCursor((string) $validated['cursor']);

            if ($cursor === null) {
                abort(422, 'Kursor sinkronisasi tidak valid. Sinkronkan ulang katalog dari awal.');
            }

            if ($cursor[0] !== $version) {
                abort(422, 'Katalog produk berubah. Sinkronkan ulang katalog dari awal.');
            }

            $lastId = $cursor[1];
        }

        $products = Product::query()
            ->active()
            ->where('ID', '>', $lastId)
            ->orderBy('ID')
            ->limit($limit + 1)
            ->get();

        $hasMore = $products->count() > $limit;
        $products = $products->take($limit);
        $last = $products->last();

        return response()->json([
            'data' => $products->map(fn (Product $product): array => $product->toCatalogArray(ProductPhotos::urlFor($product->ID)))->values(),
            'next_cursor' => Catalog::encodeCursor($version, $last !== null ? $last->ID : $lastId),
            'has_more' => $hasMore,
            'full' => $lastId === 0 && ($validated['cursor'] ?? '') === '',
            'version' => $version,
            'server_time' => now()->toIso8601String(),
        ])->setPrivate();
    }
}
