<?php

namespace App\Actions\Integration;

use App\Enums\ErpSyncStatus;
use App\Models\OutboxEvent;
use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Konektor ERP mengambil event outbox (at-least-once). Event yang sudah diambil tetapi
 * belum di-ack akan dikirim ulang setelah `integration.redelivery_seconds`.
 * Konektor WAJIB idempoten per event_id.
 */
final class PullOutboxEvents
{
    /**
     * @return Collection<int, OutboxEvent>
     */
    public function handle(int $limit): Collection
    {
        $redeliverBefore = now()->subSeconds((int) config('integration.redelivery_seconds', 300));

        return DB::transaction(function () use ($limit, $redeliverBefore): Collection {
            $ids = OutboxEvent::query()
                ->where(function ($query) use ($redeliverBefore): void {
                    $query->where('status', OutboxEvent::STATUS_PENDING)
                        ->orWhere(function ($query) use ($redeliverBefore): void {
                            $query->where('status', OutboxEvent::STATUS_DELIVERED)
                                ->where('delivered_at', '<', $redeliverBefore);
                        });
                })
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            if ($ids === []) {
                return new Collection;
            }

            OutboxEvent::query()->whereKey($ids)->update([
                'status' => OutboxEvent::STATUS_DELIVERED,
                'delivered_at' => now(),
                'attempts' => DB::raw('attempts + 1'),
            ]);

            $events = OutboxEvent::query()->whereKey($ids)->orderBy('id')->get();

            $orderIds = $events
                ->where('aggregate_type', (new PurchaseOrder)->getMorphClass())
                ->pluck('aggregate_id')
                ->unique()
                ->values()
                ->all();

            if ($orderIds !== []) {
                PurchaseOrder::query()
                    ->whereKey($orderIds)
                    ->where('erp_status', ErpSyncStatus::Queued->value)
                    ->update(['erp_status' => ErpSyncStatus::Delivered->value]);
            }

            return $events;
        });
    }
}
