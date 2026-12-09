<?php

namespace App\Models\Erp;

/**
 * Cermin designsize — kode Ukuran (mis. P175).
 *
 * @property int $ID
 * @property string $SW
 * @property string|null $Description
 */
class DesignSize extends ErpMirrorModel
{
    protected $table = 'designsize';

    protected $primaryKey = 'ID';

    public static function syncColumns(): array
    {
        return ['ID', 'SW', 'Description'];
    }

    public static function syncRules(): array
    {
        return [
            'ID' => ['required', 'integer', 'min:0'],
            'SW' => ['required', 'string', 'max:20'],
            'Description' => ['nullable', 'string', 'max:100'],
        ];
    }

    public static function activeFlag(): ?array
    {
        return null;
    }
}
