<?php

namespace App\Actions\Orders;

use App\Enums\ErpSyncStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\OutboxEvent;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\PurchaseOrderApproved;
use App\Support\AuditTrail;
use App\Support\OrderSnapshot;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Persetujuan MPC: A → P (Posting). Dalam transaksi yang sama ditulis event outbox
 * `purchase_order.posted` yang akan diambil konektor ERP (transactional outbox).
 */
final class ApprovePurchaseOrder
{
    public const EVENT_POSTED = 'purchase_order.posted';

    public function handle(User $actor, PurchaseOrder $order, int $version): PurchaseOrder
    {
        $order = DB::transaction(function () use ($actor, $order, $version): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $locked->isEditable()) {
                throw new ConflictHttpException("PO {$locked->number} sudah berstatus {$locked->status->label()}.");
            }

            if ($version !== $locked->version) {
                throw new ConflictHttpException('PO telah diubah sejak Anda membukanya. Muat ulang dan periksa kembali sebelum menyetujui.');
            }

            $locked->fill([
                'status' => PurchaseOrderStatus::Posted,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'erp_status' => ErpSyncStatus::Queued,
                'erp_message' => null,
                'version' => $locked->version + 1,
            ])->save();

            self::queueForErp($locked);

            AuditTrail::record(
                'purchase_order.posted',
                $locked,
                ['status' => PurchaseOrderStatus::Active->value],
                ['status' => PurchaseOrderStatus::Posted->value, 'erp_status' => ErpSyncStatus::Queued->value],
                user: $actor,
            );

            return $locked;
        }, 3);

        if ($order->created_by !== $actor->id) {
            $order->creator->notify(new PurchaseOrderApproved($order));
        }

        return $order;
    }

    public static function queueForErp(PurchaseOrder $order): OutboxEvent
    {
        $order->unsetRelation('items');

        return OutboxEvent::query()->create([
            'event_type' => self::EVENT_POSTED,
            'aggregate_type' => $order->getMorphClass(),
            'aggregate_id' => $order->id,
            'payload' => OrderSnapshot::forErp($order),
        ]);
    }
}
