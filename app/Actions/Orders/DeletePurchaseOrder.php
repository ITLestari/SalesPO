<?php

namespace App\Actions\Orders;

use App\Models\ProductOrder;
use App\Models\ProductOrderItem;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\OrderIds;
use App\Support\OrderSnapshot;
use App\Support\TransactionRetry;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Menghapus PO (productorder + productorderitem) secara permanen. Tabel tidak punya kolom
 * status batal (ADR-0007); isi lengkap PO yang dihapus disimpan di audit log.
 */
final class DeletePurchaseOrder
{
    public function handle(User $actor, ProductOrder $order, string $version): void
    {
        [$deleted, $snapshot] = DB::transaction(function () use ($order, $version): array {
            $locked = UpdatePurchaseOrder::lock($order);

            if (! hash_equals($locked->version(), $version)) {
                throw new ConflictHttpException('PO telah diubah oleh pengguna lain. Muat ulang halaman sebelum menghapus.');
            }

            $snapshot = OrderSnapshot::of($locked);

            // ID yang dihapus tidak boleh dipakai ulang PO berikutnya (notifikasi & tarikan ERP).
            OrderIds::rememberDeleted($locked->ID);

            ProductOrderItem::query()->whereKey($locked->ID)->delete();
            ProductOrder::query()->whereKey($locked->ID)->delete();

            return [$locked, $snapshot];
        }, TransactionRetry::ATTEMPTS);

        AuditTrail::record('purchase_order.deleted', $deleted, old: $snapshot, user: $actor);
    }
}
