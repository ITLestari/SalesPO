<?php

namespace App\Notifications;

use App\Enums\ErpSyncStatus;

class PurchaseOrderErpUpdated extends PurchaseOrderNotification
{
    public function kind(): string
    {
        return $this->order->erp_status === ErpSyncStatus::Rejected ? 'erp_rejected' : 'erp_accepted';
    }

    public function title(): string
    {
        return $this->order->erp_status === ErpSyncStatus::Rejected ? 'PO ditolak ERP' : 'PO diterima ERP';
    }

    public function message(): string
    {
        if ($this->order->erp_status === ErpSyncStatus::Rejected) {
            return sprintf('%s: %s', $this->order->number, $this->order->erp_message ?? 'tanpa keterangan');
        }

        return sprintf(
            '%s sudah dibuat di ERP%s.',
            $this->order->number,
            $this->order->erp_reference ? ' (Form Order '.$this->order->erp_reference.')' : '',
        );
    }
}
