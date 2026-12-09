<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Transactional outbox: event ditulis bersama perubahan status PO, lalu di-pull konektor ERP
 * (at-least-once) dan dikonfirmasi lewat ack (idempoten per event_id).
 *
 * @property int $id
 * @property string $event_id
 * @property string $event_type
 * @property string $aggregate_type
 * @property int $aggregate_id
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property Carbon|null $delivered_at
 * @property Carbon|null $acked_at
 * @property string|null $ack_status
 * @property string|null $ack_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OutboxEvent extends Model
{
    use HasUlids, MassPrunable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_ACKED = 'acked';

    protected $table = 'integration_outbox';

    protected $fillable = [
        'event_type', 'aggregate_type', 'aggregate_id', 'payload', 'status', 'attempts',
        'delivered_at', 'acked_at', 'ack_status', 'ack_message',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'aggregate_id' => 'integer',
            'payload' => 'array',
            'attempts' => 'integer',
            'delivered_at' => 'datetime',
            'acked_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['event_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'event_id';
    }

    /**
     * Retensi: hanya event yang sudah di-ack dan lebih tua dari
     * integration.outbox_retention_days yang dipangkas (`model:prune` terjadwal).
     * Event yang belum di-ack tidak pernah dihapus otomatis.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->where('status', self::STATUS_ACKED)
            ->where('acked_at', '<', now()->subDays((int) config('integration.outbox_retention_days', 180)));
    }

    /**
     * Event yang belum di-ack (pending atau sudah diambil tapi belum dikonfirmasi).
     *
     * @param  Builder<OutboxEvent>  $query
     */
    public function scopeUnacked(Builder $query): void
    {
        $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_DELIVERED]);
    }
}
