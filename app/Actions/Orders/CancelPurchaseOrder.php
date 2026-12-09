<?php

namespace App\Actions\Orders;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\PurchaseOrderCancelled;
use App\Support\AuditTrail;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Membatalkan PO berstatus A (→ C) dengan alasan wajib, seperti "Batal" Form Order di ERP.
 */
final class CancelPurchaseOrder
{
    public function handle(User $actor, PurchaseOrder $order, string $reason, ?int $version = null): PurchaseOrder
    {
        $order = DB::transaction(function () use ($actor, $order, $reason, $version): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $locked->isEditable()) {
                throw new ConflictHttpException("PO {$locked->number} sudah berstatus {$locked->status->label()} dan tidak dapat dibatalkan.");
            }

            if ($version !== null && $version !== $locked->version) {
                throw new ConflictHttpException('PO telah diubah oleh pengguna lain. Muat ulang halaman sebelum membatalkan.');
            }

            $locked->fill([
                'status' => PurchaseOrderStatus::Cancelled,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'version' => $locked->version + 1,
            ])->save();

            AuditTrail::record(
                'purchase_order.cancelled',
                $locked,
                ['status' => PurchaseOrderStatus::Active->value],
                ['status' => PurchaseOrderStatus::Cancelled->value, 'reason' => $reason],
                user: $actor,
            );

            return $locked;
        }, 3);

        if ($order->created_by !== $actor->id) {
            $order->creator->notify(new PurchaseOrderCancelled($order));
        }

        return $order;
    }
}
