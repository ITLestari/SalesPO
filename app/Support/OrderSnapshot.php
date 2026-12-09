<?php

namespace App\Support;

use App\Models\PurchaseOrder;

/**
 * Snapshot ringkas PO untuk audit log dan payload integrasi ERP.
 */
final class OrderSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public static function forAudit(PurchaseOrder $order): array
    {
        $order->loadMissing('items');

        return [
            'number' => $order->number,
            'status' => $order->status->value,
            'version' => $order->version,
            'trans_date' => $order->trans_date->toDateString(),
            'require_date' => $order->require_date->toDateString(),
            'is_urgent' => $order->is_urgent,
            'note' => $order->note,
            'total_qty' => $order->total_qty,
            'items' => $order->items->map(fn ($item): array => [
                'customer' => $item->customer_code,
                'carat' => $item->carat_code,
                'qty' => $item->qty,
                'sepuh' => $item->sepuh_label,
                'note' => $item->note,
            ])->all(),
        ];
    }

    /**
     * Payload event `purchase_order.posted` yang diambil konektor ERP (skema v1, lihat docs/05-integration.md).
     *
     * @return array<string, mixed>
     */
    public static function forErp(PurchaseOrder $order): array
    {
        $order->loadMissing(['items', 'approver', 'creator']);

        return [
            'schema' => 1,
            'order' => [
                'ulid' => $order->ulid,
                'number' => $order->number,
                'trans_date' => $order->trans_date->toDateString(),
                'require_date' => $order->require_date->toDateString(),
                'is_urgent' => $order->is_urgent,
                'note' => $order->note,
                'salesman' => ['id' => $order->salesman_id, 'code' => $order->salesman_code],
                'product' => [
                    'model' => $order->product_model,
                    'serial_no' => $order->product_serial_no,
                    'var_size' => $order->product_var_size,
                    'label' => $order->product_label,
                    'is_dc' => $order->product_is_dc,
                    'platform_tray' => $order->platform_tray,
                    'min_order' => $order->min_order,
                ],
                'total_qty' => $order->total_qty,
                'submitted_at' => $order->submitted_at?->toIso8601String(),
                'created_by' => $order->creator->username,
                'approved_at' => $order->approved_at?->toIso8601String(),
                'approved_by' => $order->approver?->username,
            ],
            'items' => $order->items->map(fn ($item): array => [
                'ordinal' => $item->ordinal,
                'customer_id' => $item->customer_id,
                'customer_code' => $item->customer_code,
                'purpose' => $item->purpose->value,
                'carat_id' => $item->carat_id,
                'carat_code' => $item->carat_code,
                'product_id' => $item->product_id,
                'qty' => $item->qty,
                'sepuh_id' => $item->sepuh_id,
                'sepuh_label' => $item->sepuh_label,
                'note' => $item->note,
            ])->all(),
        ];
    }
}
