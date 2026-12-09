<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cermin erp.customer — kode customer (BMJ, BMS, ...) beserta pemiliknya (Salesman).
 *
 * @property int $ID
 * @property string $SW
 * @property string $Description
 * @property int|null $Salesman
 * @property string $Active
 */
class Customer extends ErpMirrorModel
{
    protected $table = 'customer';

    protected $primaryKey = 'ID';

    public static function syncColumns(): array
    {
        return ['ID', 'SW', 'Description', 'Salesman', 'Active'];
    }

    public static function syncRules(): array
    {
        return [
            'ID' => ['required', 'integer', 'min:1'],
            'SW' => ['required', 'string', 'max:30'],
            'Description' => ['required', 'string', 'max:100'],
            'Salesman' => ['nullable', 'integer', 'min:0'],
            'Active' => ['required', 'in:Y,N'],
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function salesman(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'Salesman', 'ID');
    }
}
