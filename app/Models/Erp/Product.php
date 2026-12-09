<?php

namespace App\Models\Erp;

/**
 * Cermin erp.product — satu baris per varian. Weight = erp.productsize.Weight,
 * IsDC dihitung konektor (part kepala/mainan/komponen ber-header Type 'DC').
 *
 * @property int $ID
 * @property string|null $SW
 * @property string|null $SKU
 * @property string|null $Description
 * @property int $Model
 * @property int $SerialNo
 * @property int|null $VarCarat
 * @property int|null $VarSize
 * @property int|null $VarSepuh
 * @property int|null $VarPutih
 * @property string|null $Photo
 * @property string|null $Weight
 * @property string $IsDC
 * @property string $Type
 * @property string $Active
 */
class Product extends ErpMirrorModel
{
    protected $table = 'product';

    protected $primaryKey = 'ID';

    public static function syncColumns(): array
    {
        return ['ID', 'SW', 'SKU', 'Description', 'Model', 'SerialNo', 'VarCarat', 'VarSize', 'VarSepuh', 'VarPutih', 'Photo', 'Weight', 'IsDC', 'Type', 'Active'];
    }

    public static function syncDefaults(): array
    {
        return ['IsDC' => 'N', 'Type' => 'F', 'Active' => 'Y'];
    }

    public static function syncRules(): array
    {
        return [
            'ID' => ['required', 'integer', 'min:1'],
            'SW' => ['nullable', 'string', 'max:60'],
            'SKU' => ['nullable', 'string', 'max:60'],
            'Description' => ['nullable', 'string', 'max:150'],
            'Model' => ['required', 'integer', 'min:1'],
            'SerialNo' => ['required', 'integer', 'min:0'],
            'VarCarat' => ['nullable', 'integer', 'min:0'],
            'VarSize' => ['nullable', 'integer', 'min:0'],
            'VarSepuh' => ['nullable', 'integer', 'min:0'],
            'VarPutih' => ['nullable', 'integer', 'min:0'],
            'Photo' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._-]+$/'],
            'Weight' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'IsDC' => ['nullable', 'in:Y,N'],
            'Type' => ['nullable', 'string', 'size:1'],
            'Active' => ['required', 'in:Y,N'],
        ];
    }
}
