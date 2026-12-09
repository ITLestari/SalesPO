<?php

namespace App\Models\Erp;

/**
 * Cermin erp.employee — Salesman/Admin order (kolom ADMIN di formulir kertas).
 *
 * @property int $ID
 * @property string $SW
 * @property string $Description
 * @property int|null $Department
 * @property string $Active
 */
class Employee extends ErpMirrorModel
{
    protected $table = 'employee';

    protected $primaryKey = 'ID';

    public static function syncColumns(): array
    {
        return ['ID', 'SW', 'Description', 'Department', 'Active'];
    }

    public static function syncRules(): array
    {
        return [
            'ID' => ['required', 'integer', 'min:1'],
            'SW' => ['required', 'string', 'max:30'],
            'Description' => ['required', 'string', 'max:100'],
            'Department' => ['nullable', 'integer', 'min:0'],
            'Active' => ['required', 'in:Y,N'],
        ];
    }
}
