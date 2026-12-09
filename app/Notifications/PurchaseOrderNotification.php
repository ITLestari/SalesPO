<?php

namespace App\Notifications;

use App\Models\PurchaseOrder;
use Illuminate\Notifications\Notification;

/**
 * Basis notifikasi PO (kanal database → lonceng notifikasi di aplikasi).
 */
abstract class PurchaseOrderNotification extends Notification
{
    public function __construct(public readonly PurchaseOrder $order) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    abstract public function kind(): string;

    abstract public function title(): string;

    abstract public function message(): string;

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'order_ulid' => $this->order->ulid,
            'number' => $this->order->number,
            'product_label' => $this->order->product_label,
            'salesman_code' => $this->order->salesman_code,
            'title' => $this->title(),
            'message' => $this->message(),
            'url' => route('orders.show', $this->order, false),
        ];
    }
}
