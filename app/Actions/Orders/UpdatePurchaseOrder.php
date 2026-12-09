<?php

namespace App\Actions\Orders;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\OrderSnapshot;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Mengubah PO berstatus A dengan optimistic locking (kolom version).
 * Salesman & produk tidak dapat diganti; hanya tanggal, patas, catatan, dan grid qty.
 */
final class UpdatePurchaseOrder
{
    public function __construct(private readonly PrepareOrderData $prepare) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, PurchaseOrder $order, array $input): PurchaseOrder
    {
        $data = $this->prepare->handle($actor, $input, $order);

        return DB::transaction(function () use ($actor, $order, $input, $data): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $locked->isEditable()) {
                throw new ConflictHttpException("PO {$locked->number} sudah berstatus {$locked->status->label()} dan tidak dapat diubah.");
            }

            if ((int) $input['version'] !== $locked->version) {
                throw new ConflictHttpException('PO telah diubah oleh pengguna lain. Muat ulang halaman untuk melihat versi terbaru.');
            }

            $before = OrderSnapshot::forAudit($locked);

            $locked->fill([
                'trans_date' => $data['header']['trans_date'],
                'require_date' => $data['header']['require_date'],
                'is_urgent' => $data['header']['is_urgent'],
                'note' => $data['header']['note'],
                'total_qty' => $data['total_qty'],
                'version' => $locked->version + 1,
                'updated_by' => $actor->id,
            ])->save();

            $locked->items()->delete();
            $locked->items()->createMany($data['items']);
            $locked->unsetRelation('items');

            AuditTrail::record('purchase_order.updated', $locked, $before, OrderSnapshot::forAudit($locked), user: $actor);

            return $locked;
        }, 3);
    }
}
