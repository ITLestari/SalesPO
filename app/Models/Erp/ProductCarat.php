<?php

namespace App\Models\Erp;

/**
 * Cermin productcarat — Kadar. "P" = Putih (emas putih): 8KP = ID 13 (08KW), 17KP = ID 6 (17KW).
 *
 * @property int $ID
 * @property string $SKU
 * @property string|null $Alloy
 * @property string $Description
 * @property string|null $SW
 * @property string $Regular
 */
class ProductCarat extends ErpMirrorModel
{
    protected $table = 'productcarat';

    protected $primaryKey = 'ID';

    public static function syncColumns(): array
    {
        return ['ID', 'SKU', 'Alloy', 'Description', 'SW', 'Regular'];
    }

    public static function syncRules(): array
    {
        return [
            'ID' => ['required', 'integer', 'min:1'],
            'SKU' => ['required', 'string', 'max:10'],
            'Alloy' => ['nullable', 'string', 'max:10'],
            'Description' => ['required', 'string', 'max:30'],
            'SW' => ['nullable', 'string', 'max:10'],
            'Regular' => ['required', 'in:Y,N'],
        ];
    }

    public static function activeFlag(): ?array
    {
        return null;
    }
}
