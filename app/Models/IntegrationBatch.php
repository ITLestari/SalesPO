<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Batch master data dari konektor ERP (idempotensi per batch_id).
 *
 * @property int $id
 * @property string $batch_id
 * @property string $key_id
 * @property string $entity
 * @property int $received
 * @property int $changed
 * @property string $payload_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class IntegrationBatch extends Model
{
    use MassPrunable;

    protected $fillable = ['batch_id', 'key_id', 'entity', 'received', 'changed', 'payload_hash'];

    protected function casts(): array
    {
        return [
            'received' => 'integer',
            'changed' => 'integer',
        ];
    }

    /**
     * Catatan idempotensi batch cukup disimpan selama jendela kirim ulang konektor.
     * Batch yang lebih tua dari integration.batch_retention_days dipangkas `model:prune`.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(
            'created_at',
            '<',
            now()->subDays((int) config('integration.batch_retention_days', 90)),
        );
    }
}
