<?php

namespace App\Actions\MasterData;

use App\Models\Erp\Customer;
use App\Models\Erp\DesignSize;
use App\Models\Erp\Employee;
use App\Models\Erp\ErpMirrorModel;
use App\Models\Erp\MasterTray3dp;
use App\Models\Erp\Product;
use App\Models\Erp\ProductCarat;
use App\Models\Erp\ProductCategory;
use App\Models\Erp\ShortText;
use InvalidArgumentException;

/**
 * Daftar entitas master ERP yang boleh dikirim konektor (nama = nama tabel ERP).
 */
final class MasterEntities
{
    /**
     * @var array<string, class-string<ErpMirrorModel>>
     */
    private const MAP = [
        'employee' => Employee::class,
        'customer' => Customer::class,
        'productcategory' => ProductCategory::class,
        'productcarat' => ProductCarat::class,
        'designsize' => DesignSize::class,
        'shorttext' => ShortText::class,
        'product' => Product::class,
        'mastertray3dp' => MasterTray3dp::class,
    ];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::MAP);
    }

    /**
     * @return class-string<ErpMirrorModel>
     */
    public static function modelFor(string $entity): string
    {
        return self::MAP[$entity] ?? throw new InvalidArgumentException("Entitas master tidak dikenal: {$entity}");
    }
}
