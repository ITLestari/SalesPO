<?php

namespace App\Notifications;

class PurchaseOrderCancelled extends PurchaseOrderNotification
{
    public function kind(): string
    {
        return 'cancelled';
    }

    public function title(): string
    {
        return 'PO dibatalkan';
    }

    public function message(): string
    {
        return sprintf('%s dibatalkan. Alasan: %s', $this->order->number, (string) $this->order->cancel_reason);
    }
}
