<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Tabel `productorder` milik pengguna: ID, CreateDate, CreateBy (= user.SW), Product (= product.ID).
 *
 * Satu productorder = satu baris customer formulir kertas (item di productorderitem, IDM = ID).
 * Satu kiriman form dengan beberapa customer menghasilkan beberapa productorder.
 *
 * Tanpa kolom status/versi/timestamp (ADR-0007):
 * - setiap PO tersimpan dianggap Aktif;
 * - sales boleh mengubah/menghapus PO miliknya pada hari yang sama, MPC/Admin kapan saja;
 * - optimistic lock memakai hash isi (version()).
 *
 * @property int $ID
 * @property CarbonInterface $CreateDate
 * @property string $CreateBy
 * @property int $Product
 * @property-read ProductOrderItem|null $item
 * @property-read Product|null $productRecord
 */
class ProductOrder extends Model
{
    protected $table = 'productorder';

    protected $primaryKey = 'ID';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['ID', 'CreateDate', 'CreateBy', 'Product'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ID' => 'integer',
            'CreateDate' => 'datetime',
            'Product' => 'integer',
        ];
    }

    /**
     * Relasi yang dibutuhkan toSummaryArray() (untuk eager loading).
     *
     * @return list<string>
     */
    public static function summaryRelations(): array
    {
        return ['item.customerRecord', 'item.salesmanUser', 'productRecord'];
    }

    /**
     * @return HasOne<ProductOrderItem, $this>
     */
    public function item(): HasOne
    {
        return $this->hasOne(ProductOrderItem::class, 'IDM', 'ID');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function productRecord(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'Product', 'ID');
    }

    /**
     * Sales hanya melihat PO untuk dirinya (productorderitem.Salesman = user.ID).
     *
     * @param  Builder<ProductOrder>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->canManageAllOrders()) {
            $query->whereHas('item', fn (Builder $item) => $item->where('Salesman', $user->ID));
        }
    }

    /**
     * Pencarian: nomor PO, nama produk, customer, atau kode salesman.
     *
     * @param  Builder<ProductOrder>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $query) use ($term, $like): void {
            if (ctype_digit($term)) {
                $query->orWhere('ID', (int) $term);
            }

            $query->orWhereHas('productRecord', fn (Builder $product) => $product->where('Description', 'like', $like))
                ->orWhereHas('item.customerRecord', fn (Builder $customer) => $customer->where('Description', 'like', $like))
                ->orWhereHas('item.salesmanUser', fn (Builder $salesman) => $salesman->where('SW', 'like', $like));

            if (stripos((string) config('salespo.order.stock_code', 'STOK'), $term) !== false) {
                $query->orWhereHas('item', fn (Builder $item) => $item->where('Customer', ProductOrderItem::STOCK_CUSTOMER_ID));
            }
        });
    }

    /**
     * Filter tanggal order (CreateDate) inklusif, format Y-m-d.
     *
     * @param  Builder<ProductOrder>  $query
     */
    public function scopeCreatedBetween(Builder $query, ?string $from, ?string $to): void
    {
        if ($from !== null && $from !== '') {
            $query->where('CreateDate', '>=', $from.' 00:00:00');
        }

        if ($to !== null && $to !== '') {
            $query->where('CreateDate', '<=', $to.' 23:59:59');
        }
    }

    public function number(): string
    {
        return (string) $this->ID;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->item !== null && $this->item->Salesman === $user->ID;
    }

    public function isCreatedToday(): bool
    {
        return $this->CreateDate->isSameDay(now());
    }

    /**
     * Versi isi PO untuk optimistic locking (tabel tidak punya kolom versi):
     * hash dari seluruh kolom productorder + productorderitem.
     */
    public function version(): string
    {
        $item = $this->item;

        return substr(hash('sha256', (string) json_encode([
            $this->ID,
            $this->CreateDate->format('Y-m-d H:i:s'),
            $this->CreateBy,
            $this->Product,
            $item?->Salesman,
            $item?->Customer,
            $item?->quantities(),
        ])), 0, 16);
    }

    public function productLabel(): string
    {
        return $this->productRecord !== null ? $this->productRecord->Description : 'Produk #'.$this->Product;
    }

    /**
     * @return array{id: int, number: string, created_at: string, created_by: string, product_id: int, product_label: string, salesman_id: int|null, salesman_code: string, customer_id: int|null, customer_label: string, qty: array<int, int>, total_qty: int}
     */
    public function toSummaryArray(): array
    {
        $item = $this->item;

        return [
            'id' => $this->ID,
            'number' => $this->number(),
            'created_at' => $this->CreateDate->toIso8601String(),
            'created_by' => $this->CreateBy,
            'product_id' => $this->Product,
            'product_label' => $this->productLabel(),
            'salesman_id' => $item?->Salesman,
            'salesman_code' => $item !== null ? $item->salesmanLabel() : '-',
            'customer_id' => $item?->Customer,
            'customer_label' => $item !== null ? $item->customerLabel() : '-',
            'qty' => $item !== null ? $item->quantities() : [],
            'total_qty' => $item !== null ? $item->total() : 0,
        ];
    }
}
