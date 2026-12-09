<?php

namespace App\Actions\Integration;

use App\Enums\ErpSyncStatus;
use App\Models\OutboxEvent;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\PurchaseOrderErpUpdated;
use App\Support\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Konektor ERP mengonfirmasi hasil pemrosesan event: accepted (FO dibuat; reference = ID FO)
 * atau rejected (message = alasan). Idempoten: ack ulang dengan status sama = tanpa perubahan.
 */
final class AcknowledgeOutboxEvent
{
    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public function handle(OutboxEvent $event, string $status, ?string $reference, ?string $message, string $keyId): OutboxEvent
    {
        $order = null;

        $event = DB::transaction(function () use ($event, $status, $reference, $message, $keyId, &$order): OutboxEvent {
            $locked = OutboxEvent::query()->lockForUpdate()->findOrFail($event->id);

            if ($locked->status === OutboxEvent::STATUS_ACKED) {
                if ($locked->ack_status === $status) {
                    return $locked;
                }

                throw new ConflictHttpException('Event sudah dikonfirmasi dengan status berbeda.');
            }

            $locked->fill([
                'status' => OutboxEvent::STATUS_ACKED,
                'acked_at' => now(),
                'ack_status' => $status,
                'ack_message' => $message,
            ])->save();

            if ($locked->aggregate_type === (new PurchaseOrder)->getMorphClass()) {
                $order = PurchaseOrder::query()->lockForUpdate()->find($locked->aggregate_id);

                if ($order !== null) {
                    $previous = ['erp_status' => $order->erp_status?->value];

                    $order->fill([
                        'erp_status' => $status === self::ACCEPTED ? ErpSyncStatus::Accepted : ErpSyncStatus::Rejected,
                        'erp_reference' => $reference ?? $order->erp_reference,
                        'erp_message' => $message,
                        'erp_synced_at' => now(),
                    ])->save();

                    AuditTrail::record(
                        'purchase_order.erp_'.$status,
                        $order,
                        $previous,
                        ['erp_status' => $order->erp_status?->value, 'erp_reference' => $order->erp_reference, 'erp_message' => $message],
                        ['event_id' => $locked->event_id, 'key_id' => $keyId],
                    );
                }
            }

            return $locked;
        });

        if ($order instanceof PurchaseOrder) {
            $recipients = User::query()->active()
                ->whereKey(array_filter([$order->created_by, $order->approved_by]))
                ->get();

            Notification::send($recipients, new PurchaseOrderErpUpdated($order));
        }

        return $event;
    }
}
