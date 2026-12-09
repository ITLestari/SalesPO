<?php

namespace App\Models\Erp;

/**
 * Cermin mastertray3dp — Platform (Tray = pcs per platform) & Min Order (MinimumPrintType).
 * VarCarat 99 = berlaku untuk semua kadar.
 *
 * @property int $ID
 * @property int $Model
 * @property int $SerialNo
 * @property int $VarSize
 * @property int $VarCarat
 * @property int $Tray
 * @property int|null $MinimumPrintType
 */
class MasterTray3dp extends ErpMirrorModel
{
    public const ALL_CARATS = 99;

    protected $table = 'mastertray3dp';

    protected $primaryKey = 'ID';

    public static function syncColumns(): array
    {
        return ['ID', 'Model', 'SerialNo', 'VarSize', 'VarCarat', 'Tray', 'MinimumPrintType'];
    }

    public static function syncDefaults(): array
    {
        return ['VarSize' => 0, 'VarCarat' => self::ALL_CARATS, 'Tray' => 0];
    }

    public static function syncRules(): array
    {
        return [
            'ID' => ['required', 'integer', 'min:1'],
            'Model' => ['required', 'integer', 'min:1'],
            'SerialNo' => ['required', 'integer', 'min:0'],
            'VarSize' => ['nullable', 'integer', 'min:0'],
            'VarCarat' => ['nullable', 'integer', 'min:0'],
            'Tray' => ['required', 'integer', 'min:0'],
            'MinimumPrintType' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public static function activeFlag(): ?array
    {
        return null;
    }
}
