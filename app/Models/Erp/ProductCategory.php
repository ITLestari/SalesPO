<?php

namespace App\Models\Erp;

/**
 * Cermin productcategory — Sub Kategori (mis. GRKT). ProductID = product.Model.
 *
 * @property int $ProductID
 * @property string $SW
 * @property string|null $Description
 * @property int $Active
 * @property int $OutSourcing
 * @property int $IsPacking
 */
class ProductCategory extends ErpMirrorModel
{
    protected $table = 'productcategory';

    protected $primaryKey = 'ProductID';

    public static function syncColumns(): array
    {
        return ['ProductID', 'SW', 'Description', 'Active', 'OutSourcing', 'IsPacking'];
    }

    public static function syncDefaults(): array
    {
        return ['Active' => 1, 'OutSourcing' => 0, 'IsPacking' => 0];
    }

    public static function syncRules(): array
    {
        return [
            'ProductID' => ['required', 'integer', 'min:1'],
            'SW' => ['required', 'string', 'max:30'],
            'Description' => ['nullable', 'string', 'max:100'],
            'Active' => ['required', 'integer', 'in:0,1'],
            'OutSourcing' => ['nullable', 'integer', 'in:0,1'],
            'IsPacking' => ['nullable', 'integer', 'in:0,1'],
        ];
    }

    public static function activeFlag(): ?array
    {
        return ['Active', 1];
    }
}
