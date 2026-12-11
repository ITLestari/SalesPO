<?php

namespace App\Actions\Orders;

use App\Models\ProductOrder;
use App\Models\ProductOrderItem;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\OrderSnapshot;
use App\Support\TransactionRetry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Mengubah qty per kadar sebuah PO dengan optimistic locking.
 *
 * Tabel tidak punya kolom versi, sehingga versi = hash isi PO (ProductOrder::version()).
 * Bila isi sudah diubah orang lain sejak halaman dibuka → 409.
 * Produk, salesman, customer, dan tanggal order tidak dapat diganti.
 */
final class UpdatePurchaseOrder
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, ProductOrder $order, array $input): ProductOrder
    {
        $quantities = PrepareOrderData::quantities((array) ($input['qty'] ?? []));

        if (array_sum($quantities) === 0) {
            throw ValidationException::withMessages([
                'qty' => 'Isi minimal satu jumlah order (qty lebih dari 0). Untuk membatalkan PO, hapus PO.',
            ]);
        }

        [$updated, $before] = DB::transaction(function () use ($order, $input, $quantities): array {
            $locked = self::lock($order);

            if (! hash_equals($locked->version(), (string) $input['version'])) {
                throw new ConflictHttpException('PO telah diubah oleh pengguna lain. Muat ulang halaman untuk melihat versi terbaru.');
            }

            $before = OrderSnapshot::of($locked);

            /** @var ProductOrderItem $item */
            $item = $locked->item;
            $item->fill(CreatePurchaseOrder::columns($quantities))->save();

            return [$locked, $before];
        }, TransactionRetry::ATTEMPTS);

        AuditTrail::record('purchase_order.updated', $updated, $before, OrderSnapshot::of($updated), user: $actor);

        return $updated;
    }

    /**
     * Kunci baris productorder & productorderitem (SELECT ... FOR UPDATE) di dalam transaksi.
     */
    public static function lock(ProductOrder $order): ProductOrder
    {
        $locked = ProductOrder::query()->lockForUpdate()->find($order->ID);
        $item = ProductOrderItem::query()->lockForUpdate()->find($order->ID);

        if ($locked === null || $item === null) {
            throw new ConflictHttpException('PO sudah dihapus atau datanya tidak lengkap. Muat ulang halaman.');
        }

        $locked->setRelation('item', $item);

        return $locked;
    }
}
