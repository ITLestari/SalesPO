<?php

namespace App\Http\Controllers\Integration;

use App\Actions\Integration\AcknowledgeOutboxEvent;
use App\Actions\Integration\PullOutboxEvents;
use App\Actions\Integration\StoreProductPhoto;
use App\Actions\MasterData\UpsertMasterData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Integration\AcknowledgeOutboxRequest;
use App\Http\Requests\Integration\UpsertMasterDataRequest;
use App\Models\OutboxEvent;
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

    public function pullOutbox(Request $request, PullOutboxEvents $action): JsonResponse
    {
        $max = (int) config('integration.outbox_batch_limit', 50);
        $validated = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:'.$max]]);

        $events = $action->handle((int) ($validated['limit'] ?? $max));

        return response()->json([
            'data' => $events->map(fn (OutboxEvent $event): array => [
                'event_id' => $event->event_id,
                'event_type' => $event->event_type,
                'attempts' => $event->attempts,
                'created_at' => $event->created_at?->toIso8601String(),
                'payload' => $event->payload,
            ])->values(),
            'count' => $events->count(),
        ]);
    }

    public function acknowledge(AcknowledgeOutboxRequest $request, OutboxEvent $event, AcknowledgeOutboxEvent $action): JsonResponse
    {
        $event = $action->handle(
            $event,
            (string) $request->validated('status'),
            $request->validated('reference'),
            $request->validated('message'),
            (string) $request->attributes->get('integration_key_id'),
        );

        return response()->json([
            'event_id' => $event->event_id,
            'status' => $event->status,
            'ack_status' => $event->ack_status,
            'acked_at' => $event->acked_at?->toIso8601String(),
        ]);
    }
}
