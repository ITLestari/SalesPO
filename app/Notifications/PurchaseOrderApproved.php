<?php

namespace App\Notifications;

class PurchaseOrderApproved extends PurchaseOrderNotification
{
    public function kind(): string
    {
        return 'approved';
    }

    public function title(): string
    {
        return 'PO disetujui MPC';
    }

    public function message(): string
    {
        return sprintf('%s (%s) telah diposting dan diteruskan ke ERP.', $this->order->number, $this->order->product_label);
    }
}
