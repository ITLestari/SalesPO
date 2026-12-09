<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Basis model tabel CERMIN ERP.
 *
 * - Read-only bagi pengguna SalesPO; hanya ditulis oleh App\Actions\MasterData\UpsertMasterData.
 * - Primary key = ID dari ERP (bukan auto-increment), nama tabel/kolom mengikuti ERP.
 */
abstract class ErpMirrorModel extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'int';

    /**
     * Ditulis hanya lewat UpsertMasterData dengan whitelist syncColumns().
     *
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * Kolom ERP yang diterima dari konektor (whitelist).
     *
     * @return list<string>
     */
    abstract public static function syncColumns(): array;

    /**
     * Aturan validasi per item batch sinkronisasi.
     *
     * @return array<string, mixed>
     */
    abstract public static function syncRules(): array;

    /**
     * Nilai pengganti bila konektor mengirim null/tidak mengirim kolom ber-default (NOT NULL).
     *
     * @return array<string, int|string>
     */
    public static function syncDefaults(): array
    {
        return [];
    }

    /**
     * Kolom penanda aktif dan nilai "aktif" — null bila tabel tidak punya flag aktif.
     *
     * @return array{0: string, 1: int|string}|null
     */
    public static function activeFlag(): ?array
    {
        return ['Active', 'Y'];
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $flag = static::activeFlag();

        if ($flag !== null) {
            $query->where($flag[0], $flag[1]);
        }
    }
}
