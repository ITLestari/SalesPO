<?php

namespace App\Models;

use App\Support\OrderCarats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `productorderitem` milik pengguna: IDM (= productorder.ID, primary key), Salesman (user.ID),
 * Customer (customer.ID; 0 = STOK), Carat6K, Carat8K, Carat16K, Carat17K (boleh NULL).
 *
 * Karena IDM adalah primary key, satu productorder hanya punya satu baris item
 * (satu baris customer pada formulir kertas).
 *
 * @property int $IDM
 * @property int $Salesman
 * @property int $Customer
 * @property int $Carat6K
 * @property int $Carat8K
 * @property int $Carat16K
 * @property int|null $Carat17K
 * @property-read ProductOrder|null $order
 * @property-read Customer|null $customerRecord
 * @property-read User|null $salesmanUser
 */
class ProductOrderItem extends Model
{
    /**
     * productorderitem.Customer untuk baris STOK (tanpa customer).
     */
    public const STOCK_CUSTOMER_ID = 0;

    protected $table = 'productorderitem';

    protected $primaryKey = 'IDM';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['IDM', 'Salesman', 'Customer', 'Carat6K', 'Carat8K', 'Carat16K', 'Carat17K'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'IDM' => 'integer',
            'Salesman' => 'integer',
            'Customer' => 'integer',
            'Carat6K' => 'integer',
            'Carat8K' => 'integer',
            'Carat16K' => 'integer',
            'Carat17K' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProductOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ProductOrder::class, 'IDM', 'ID');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customerRecord(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'Customer', 'ID');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function salesmanUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'Salesman', 'ID');
    }

    /**
     * Nama kolom qty untuk kadar (6 → Carat6K).
     */
    public static function column(int $carat): string
    {
        return 'Carat'.$carat.'K';
    }

    /**
     * Qty per kadar, urut seperti formulir kertas. NULL dibaca sebagai 0.
     *
     * @return array<int, int>
     */
    public function quantities(): array
    {
        $quantities = [];

        foreach (OrderCarats::ids() as $carat) {
            $quantities[$carat] = (int) ($this->getAttribute(self::column($carat)) ?? 0);
        }

        return $quantities;
    }

    public function total(): int
    {
        return array_sum($this->quantities());
    }

    public function isStock(): bool
    {
        return $this->Customer === self::STOCK_CUSTOMER_ID;
    }

    public function customerLabel(): string
    {
        if ($this->isStock()) {
            return (string) config('salespo.order.stock_code', 'STOK');
        }

        return $this->customerRecord !== null ? $this->customerRecord->Description : 'Customer #'.$this->Customer;
    }

    public function salesmanLabel(): string
    {
        return $this->salesmanUser !== null ? $this->salesmanUser->SW : 'Salesman #'.$this->Salesman;
    }
}
