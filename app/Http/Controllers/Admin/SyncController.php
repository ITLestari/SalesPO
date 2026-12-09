<?php

namespace App\Http\Controllers\Admin;

use App\Actions\MasterData\MasterEntities;
use App\Enums\ErpSyncStatus;
use App\Http\Controllers\Controller;
use App\Jobs\RebuildCatalog;
use App\Models\CatalogItem;
use App\Models\IntegrationBatch;
use App\Models\OutboxEvent;
use App\Models\PurchaseOrder;
use App\Support\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pemantauan integrasi ERP: master data, katalog, dan antrean outbox.
 */
class SyncController extends Controller
{
    public function index(): Response
    {
        $entities = array_map(function (string $entity): array {
            $batch = IntegrationBatch::query()->where('entity', $entity)->latest('id')->first();

            return [
                'entity' => $entity,
                'rows' => DB::table($entity)->count(),
                'last_synced_at' => DB::table($entity)->max('synced_at'),
                'last_batch' => $batch !== null ? [
                    'batch_id' => $batch->batch_id,
                    'received' => $batch->received,
                    'changed' => $batch->changed,
                    'at' => $batch->created_at?->toIso8601String(),
                ] : null,
            ];
        }, MasterEntities::names());

        $outbox = OutboxEvent::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $oldestUnacked = OutboxEvent::query()->unacked()->min('created_at');

        return Inertia::render('admin/Sync', [
            'integration' => [
                'enabled' => (bool) config('integration.enabled'),
                'key_ids' => array_keys((array) config('integration.keys', [])),
                'ip_allowlist' => count((array) config('integration.allowed_ips', [])),
            ],
            'entities' => $entities,
            'catalog' => [
                'total' => CatalogItem::query()->count(),
                'active' => CatalogItem::query()->active()->count(),
                'last_updated_at' => CatalogItem::query()->max('updated_at'),
            ],
            'outbox' => [
                'pending' => (int) ($outbox[OutboxEvent::STATUS_PENDING] ?? 0),
                'delivered' => (int) ($outbox[OutboxEvent::STATUS_DELIVERED] ?? 0),
                'acked' => (int) ($outbox[OutboxEvent::STATUS_ACKED] ?? 0),
                'oldest_unacked_at' => $oldestUnacked,
            ],
            'rejected' => PurchaseOrder::query()
                ->where('erp_status', ErpSyncStatus::Rejected->value)
                ->latest('erp_synced_at')
                ->limit(20)
                ->get()
                ->map(fn (PurchaseOrder $order): array => [
                    ...$order->toSummaryArray(),
                    'erp_message' => $order->erp_message,
                    'erp_synced_at' => $order->erp_synced_at?->toIso8601String(),
                ])->all(),
            'events' => OutboxEvent::query()->latest('id')->limit(20)->get()
                ->map(fn (OutboxEvent $event): array => [
                    'event_id' => $event->event_id,
                    'event_type' => $event->event_type,
                    'number' => data_get($event->payload, 'order.number'),
                    'status' => $event->status,
                    'attempts' => $event->attempts,
                    'ack_status' => $event->ack_status,
                    'ack_message' => $event->ack_message,
                    'created_at' => $event->created_at?->toIso8601String(),
                    'acked_at' => $event->acked_at?->toIso8601String(),
                ])->all(),
        ]);
    }

    public function rebuildCatalog(): RedirectResponse
    {
        RebuildCatalog::dispatch();

        AuditTrail::record('catalog.rebuild_requested');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembangunan ulang katalog dijadwalkan.']);

        return back();
    }
}
