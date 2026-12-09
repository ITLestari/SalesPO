<?php

namespace App\Http\Controllers\Data;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Sinkronisasi delta katalog ke perangkat dengan kursor (updated_at, id).
 *
 * - Tanpa kursor: unduhan awal, hanya kartu aktif.
 * - Dengan kursor: semua perubahan sejak kursor, termasuk kartu nonaktif (tombstone → dihapus di perangkat).
 * - Baris yang berubah < sync_margin_seconds terakhir ditahan agar kursor tidak melompati
 *   transaksi yang belum commit.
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
        $cursor = $this->decode($validated['cursor'] ?? null);
        $cutoff = now()->subSeconds((int) config('salespo.catalog.sync_margin_seconds', 5));

        $items = CatalogItem::query()
            ->where('updated_at', '<', $cutoff)
            ->when($cursor === null, fn ($query) => $query->where('is_active', true))
            ->when($cursor !== null, function ($query) use ($cursor): void {
                $query->where(function ($query) use ($cursor): void {
                    $query->where('updated_at', '>', $cursor[0])
                        ->orWhere(fn ($query) => $query->where('updated_at', $cursor[0])->where('id', '>', $cursor[1]));
                });
            })
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $items->count() > $limit;
        $items = $items->take($limit);
        $last = $items->last();

        return response()->json([
            'data' => $items->map(fn (CatalogItem $item): array => $item->toCatalogArray())->values(),
            'next_cursor' => $last !== null && $last->updated_at !== null
                ? $this->encode($last->updated_at, $last->id)
                : ($validated['cursor'] ?? null),
            'has_more' => $hasMore,
            'full' => $cursor === null,
            'server_time' => now()->toIso8601String(),
        ])->setPrivate();
    }

    private function encode(Carbon|\DateTimeInterface $at, int $id): string
    {
        return rtrim(strtr(base64_encode($at->format('Y-m-d H:i:s').'|'.$id), '+/', '-_'), '=');
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    private function decode(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);

        if ($decoded === false || preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|(\d+)$/', $decoded, $matches) !== 1) {
            abort(422, 'Kursor sinkronisasi tidak valid. Sinkronkan ulang katalog dari awal.');
        }

        return [$matches[1], (int) $matches[2]];
    }
}
