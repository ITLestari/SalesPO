<?php

namespace App\Models;

use App\Support\ProductPhotos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Read model "kartu produk" = Sub Kategori + No Seri + Ukuran (mis. "GRKT - 10417 (P175)").
 * Dibangun ulang oleh App\Actions\MasterData\RebuildCatalogItems dari tabel cermin ERP.
 *
 * @property int $id
 * @property string $key
 * @property int $product_model
 * @property int $serial_no
 * @property int $var_size
 * @property string $sub_category_code
 * @property string|null $size_code
 * @property string $label
 * @property string|null $description
 * @property string|null $photo
 * @property string|null $weight_min
 * @property string|null $weight_max
 * @property bool $is_dc
 * @property int|null $platform_tray
 * @property int|null $min_order
 * @property bool $is_packing
 * @property list<array{carat_id: int, weight: float|null, variants: list<array{product_id: int, sepuh_id: int|null}>}> $carats
 * @property string $search_text
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CatalogItem extends Model
{
    protected $fillable = [
        'key', 'product_model', 'serial_no', 'var_size', 'sub_category_code', 'size_code', 'label',
        'description', 'photo', 'weight_min', 'weight_max', 'is_dc', 'platform_tray', 'min_order',
        'is_packing', 'carats', 'search_text', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'product_model' => 'integer',
            'serial_no' => 'integer',
            'var_size' => 'integer',
            'weight_min' => 'decimal:3',
            'weight_max' => 'decimal:3',
            'is_dc' => 'boolean',
            'platform_tray' => 'integer',
            'min_order' => 'integer',
            'is_packing' => 'boolean',
            'carats' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public static function makeKey(int $model, int $serialNo, int $varSize): string
    {
        return $model.'-'.$serialNo.'-'.$varSize;
    }

    /**
     * @param  Builder<CatalogItem>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<CatalogItem>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        foreach (preg_split('/\s+/', mb_strtolower($term)) ?: [] as $word) {
            $query->where('search_text', 'like', '%'.addcslashes($word, '%_\\').'%');
        }
    }

    /**
     * ID kadar yang tersedia untuk kartu ini.
     *
     * @return list<int>
     */
    public function availableCaratIds(): array
    {
        return array_map(fn (array $carat): int => (int) $carat['carat_id'], $this->carats);
    }

    /**
     * Tentukan product.ID varian bila unik untuk kadar (+ warna sepuh) tertentu; null = diresolusi di ERP.
     */
    public function resolveProductId(int $caratId, ?int $sepuhId): ?int
    {
        foreach ($this->carats as $carat) {
            if ((int) $carat['carat_id'] !== $caratId) {
                continue;
            }

            $variants = $carat['variants'];

            if ($sepuhId !== null) {
                $variants = array_values(array_filter(
                    $variants,
                    fn (array $variant): bool => $variant['sepuh_id'] !== null && (int) $variant['sepuh_id'] === $sepuhId,
                ));
            }

            return count($variants) === 1 ? (int) $variants[0]['product_id'] : null;
        }

        return null;
    }

    /**
     * Bentuk ringkas untuk cache offline perangkat dan pemilih produk.
     *
     * @return array<string, mixed>
     */
    public function toCatalogArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'sub_category_code' => $this->sub_category_code,
            'serial_no' => $this->serial_no,
            'size_code' => $this->size_code,
            'description' => $this->description,
            'photo_url' => ProductPhotos::url($this->photo, $this->updated_at?->getTimestamp()),
            'weight_min' => $this->weight_min !== null ? (float) $this->weight_min : null,
            'weight_max' => $this->weight_max !== null ? (float) $this->weight_max : null,
            'is_dc' => $this->is_dc,
            'platform_tray' => $this->platform_tray,
            'min_order' => $this->min_order,
            'carat_ids' => $this->availableCaratIds(),
            'search_text' => $this->search_text,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
