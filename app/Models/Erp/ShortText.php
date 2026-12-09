<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Builder;

/**
 * Cermin shorttext — lookup varian; Type 'Sepuh Variation' = Warna Sepuh.
 *
 * @property int $ID
 * @property string $Type
 * @property string|null $SW
 * @property string $Description
 * @property string|null $Remarks
 * @property string $Active
 */
class ShortText extends ErpMirrorModel
{
    protected $table = 'shorttext';

    protected $primaryKey = 'ID';

    public static function syncColumns(): array
    {
        return ['ID', 'Type', 'SW', 'Description', 'Remarks', 'Active'];
    }

    public static function syncRules(): array
    {
        return [
            'ID' => ['required', 'integer', 'min:1'],
            'Type' => ['required', 'string', 'max:50'],
            'SW' => ['nullable', 'string', 'max:50'],
            'Description' => ['required', 'string', 'max:100'],
            'Remarks' => ['nullable', 'string', 'max:255'],
            'Active' => ['required', 'in:Y,N'],
        ];
    }

    /**
     * @param  Builder<ShortText>  $query
     */
    public function scopeSepuh(Builder $query): void
    {
        $query->where('Type', config('salespo.order.sepuh_type'));
    }
}
