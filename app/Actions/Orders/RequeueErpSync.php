<?php

namespace App\Actions\Orders;

use App\Enums\ErpSyncStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Admin mengirim ulang PO posting yang ditolak ERP (setelah master/ERP diperbaiki).
 */
final class RequeueErpSync
{
    public function handle(User $actor, PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($actor, $order): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== PurchaseOrderStatus::Posted || $locked->erp_status !== ErpSyncStatus::Rejected) {
                throw new ConflictHttpException('Hanya PO posting yang ditolak ERP yang dapat dikirim ulang.');
            }

            $previous = ['erp_status' => $locked->erp_status->value, 'erp_message' => $locked->erp_message];

            $locked->fill([
                'erp_status' => ErpSyncStatus::Queued,
                'erp_message' => null,
                'erp_synced_at' => null,
            ])->save();

            $event = ApprovePurchaseOrder::queueForErp($locked);

            AuditTrail::record(
                'purchase_order.erp_requeued',
                $locked,
                $previous,
                ['erp_status' => ErpSyncStatus::Queued->value],
                ['event_id' => $event->event_id],
                $actor,
            );

            return $locked;
        });
    }
}
