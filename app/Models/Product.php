<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `product` milik pengguna: ID, Model, SerialNo, Description, UploadDate, Active, Platform.
 *
 * Produk yang boleh dipesan: Active = salespo.product.active_value ('Y').
 * Foto produk disimpan sebagai berkas {ID}.jpg|png|webp (App\Support\ProductPhotos).
 *
 * @property int $ID
 * @property int $Model
 * @property int|null $SerialNo
 * @property string $Description
 * @property CarbonInterface|null $UploadDate
 * @property string $Active
 * @property int|null $Platform
 */
class Product extends Model
{
    protected $table = 'product';

    protected $primaryKey = 'ID';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['ID', 'Model', 'SerialNo', 'Description', 'UploadDate', 'Active', 'Platform'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ID' => 'integer',
            'Model' => 'integer',
            'SerialNo' => 'integer',
            'UploadDate' => 'date',
            'Platform' => 'integer',
        ];
    }

    public static function activeValue(): string
    {
        return (string) config('salespo.product.active_value', 'Y');
    }

    /**
     * @param  Builder<Product>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('Active', self::activeValue());
    }

    public function isActive(): bool
    {
        return strcasecmp(trim((string) $this->Active), self::activeValue()) === 0;
    }

    /**
     * Kartu produk untuk katalog perangkat (IndexedDB) dan halaman PO.
     *
     * @return array{id: int, model: int, serial_no: int|null, label: string, platform: int|null, upload_date: string|null, photo_url: string|null, is_active: bool}
     */
    public function toCatalogArray(?string $photoUrl): array
    {
        return [
            'id' => $this->ID,
            'model' => $this->Model,
            'serial_no' => $this->SerialNo,
            'label' => $this->Description,
            'platform' => $this->Platform,
            'upload_date' => $this->UploadDate?->toDateString(),
            'photo_url' => $photoUrl,
            'is_active' => $this->isActive(),
        ];
    }
}
