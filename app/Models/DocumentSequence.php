<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Penomoran dokumen per periode (mis. "PO-2612"). Dipakai lewat App\Support\DocumentNumber.
 *
 * @property string $key
 * @property int $last_value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DocumentSequence extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'last_value'];

    protected function casts(): array
    {
        return ['last_value' => 'integer'];
    }
}
