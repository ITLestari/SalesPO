<?php

namespace App\Models;

use App\Enums\OrderPurpose;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Baris PO = satu customer (0 = STOK) + satu kadar + qty, ~ erp.worksuggestionitem.
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int $ordinal
 * @property int $customer_id
 * @property string $customer_code
 * @property OrderPurpose $purpose
 * @property int $carat_id
 * @property string $carat_code
 * @property int|null $product_id
 * @property int $qty
 * @property int|null $sepuh_id
 * @property string|null $sepuh_label
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PurchaseOrder $purchaseOrder
 */
class PurchaseOrderItem extends Model
{
    public const STOCK_CUSTOMER_ID = 0;

    protected $fillable = [
        'purchase_order_id', 'ordinal', 'customer_id', 'customer_code', 'purpose', 'carat_id',
        'carat_code', 'product_id', 'qty', 'sepuh_id', 'sepuh_label', 'note',
    ];

    protected function casts(): array
    {
        return [
            'ordinal' => 'integer',
            'customer_id' => 'integer',
            'purpose' => OrderPurpose::class,
            'carat_id' => 'integer',
            'product_id' => 'integer',
            'qty' => 'integer',
            'sepuh_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function isStock(): bool
    {
        return $this->customer_id === self::STOCK_CUSTOMER_ID;
    }
}
