<?php

namespace App\Notifications;

class PurchaseOrderSubmitted extends PurchaseOrderNotification
{
    public function kind(): string
    {
        return 'submitted';
    }

    public function title(): string
    {
        return 'PO baru menunggu persetujuan';
    }

    public function message(): string
    {
        return sprintf(
            '%s · %s · %s · %d pcs',
            $this->order->number,
            $this->order->product_label,
            $this->order->salesman_code,
            $this->order->total_qty,
        );
    }
}
