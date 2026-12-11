<?php

namespace App\Support;

use App\Models\ProductOrder;
use App\Models\ProductOrderItem;

/**
 * Isi lengkap PO (kolom productorder + productorderitem) untuk audit log.
 */
final class OrderSnapshot
{
    /**
     * @return array<string, int|string|null>
     */
    public static function of(ProductOrder $order): array
    {
        $item = $order->item;
        $snapshot = [
            'ID' => $order->ID,
            'CreateDate' => $order->CreateDate->format('Y-m-d H:i:s'),
            'CreateBy' => $order->CreateBy,
            'Product' => $order->Product,
            'Salesman' => $item?->Salesman,
            'Customer' => $item?->Customer,
        ];

        foreach ($item !== null ? $item->quantities() : [] as $carat => $qty) {
            $snapshot[ProductOrderItem::column($carat)] = $qty;
        }

        return $snapshot;
    }
}
