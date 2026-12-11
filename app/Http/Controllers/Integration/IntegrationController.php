<?php

namespace App\Http\Controllers\Integration;

use App\Actions\Integration\StoreProductPhoto;
use App\Actions\MasterData\UpsertMasterData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Integration\UpsertMasterDataRequest;
use App\Models\ProductOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API integrasi untuk konektor ERP (lihat docs/05-integration.md).
 * Semua endpoint diautentikasi VerifyIntegrationSignature (HMAC) dan di-rate-limit per key.
 */
class IntegrationController extends Controller
{
    public function ping(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'key_id' => $request->attributes->get('integration_key_id'),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function upsertMaster(UpsertMasterDataRequest $request, string $entity, UpsertMasterData $action): JsonResponse
    {
        /** @var list<array<string, mixed>> $items */
        $items = array_values((array) $request->validated('items', []));
        /** @var list<int> $deleted */
        $deleted = array_values(array_map('intval', (array) $request->validated('deleted_ids', [])));

        $result = $action->handle(
            $entity,
            (string) $request->validated('batch_id'),
            $items,
            $deleted,
            (string) $request->attributes->get('integration_key_id'),
        );

        return response()->json($result);
    }

    public function storePhoto(Request $request, string $file, StoreProductPhoto $action): JsonResponse
    {
        return response()->json($action->handle(
            $file,
            (string) $request->getContent(),
            (string) $request->attributes->get('integration_key_id'),
        ));
    }

    /**
     * Daftar PO untuk ERP dengan nama kolom tabel pengguna, urut ID.
     * - after_id: ambil PO dengan ID > after_id (penarikan bertahap);
     * - from/to: batasi tanggal order (CreateDate), mis. untuk rekonsiliasi harian karena
     *   PO dapat diubah/dihapus dan tabel tidak punya kolom waktu ubah.
     */
    public function orders(Request $request): JsonResponse
    {
        $max = (int) config('integration.orders_pull_limit', 200);
        $validated = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.$max],
        ]);

        $limit = (int) ($validated['limit'] ?? $max);
        $afterId = (int) ($validated['after_id'] ?? 0);

        $orders = ProductOrder::query()
            ->with('item')
            ->where('ID', '>', $afterId)
            ->createdBetween($validated['from'] ?? null, $validated['to'] ?? null)
            ->orderBy('ID')
            ->limit($limit + 1)
            ->get();

        $hasMore = $orders->count() > $limit;
        $orders = $orders->take($limit);
        $last = $orders->last();

        return response()->json([
            'data' => $orders->map(fn (ProductOrder $order): array => [
                'ID' => $order->ID,
                'CreateDate' => $order->CreateDate->format('Y-m-d H:i:s'),
                'CreateBy' => $order->CreateBy,
                'Product' => $order->Product,
                'item' => $order->item !== null ? [
                    'IDM' => $order->item->IDM,
                    'Salesman' => $order->item->Salesman,
                    'Customer' => $order->item->Customer,
                    'Carat6K' => $order->item->Carat6K,
                    'Carat8K' => $order->item->Carat8K,
                    'Carat16K' => $order->item->Carat16K,
                    'Carat17K' => $order->item->Carat17K,
                ] : null,
            ])->values(),
            'next_after_id' => $last !== null ? $last->ID : $afterId,
            'has_more' => $hasMore,
        ]);
    }
}
