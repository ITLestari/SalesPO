<?php

namespace App\Models;

use App\Enums\ErpSyncStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Erp\Employee;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Dokumen PO SalesPO: satu kartu produk untuk satu salesman (kolom ADMIN di formulir kertas).
 *
 * @property int $id
 * @property string $ulid
 * @property string $number
 * @property string $client_key
 * @property int $salesman_id
 * @property string $salesman_code
 * @property int $product_model
 * @property int $product_serial_no
 * @property int $product_var_size
 * @property string $product_label
 * @property string|null $product_photo
 * @property string|null $product_weight_min
 * @property string|null $product_weight_max
 * @property bool $product_is_dc
 * @property int|null $platform_tray
 * @property int|null $min_order
 * @property Carbon $trans_date
 * @property Carbon $require_date
 * @property bool $is_urgent
 * @property string|null $note
 * @property PurchaseOrderStatus $status
 * @property int $total_qty
 * @property int $version
 * @property int $created_by
 * @property int|null $updated_by
 * @property Carbon|null $submitted_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property int|null $cancelled_by
 * @property Carbon|null $cancelled_at
 * @property string|null $cancel_reason
 * @property ErpSyncStatus|null $erp_status
 * @property string|null $erp_reference
 * @property string|null $erp_message
 * @property Carbon|null $erp_synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $creator
 * @property-read User|null $approver
 * @property-read User|null $canceller
 * @property-read Employee|null $salesman
 * @property-read Collection<int, PurchaseOrderItem> $items
 */
class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'number', 'client_key', 'salesman_id', 'salesman_code',
        'product_model', 'product_serial_no', 'product_var_size', 'product_label', 'product_photo',
        'product_weight_min', 'product_weight_max', 'product_is_dc', 'platform_tray', 'min_order',
        'trans_date', 'require_date', 'is_urgent', 'note', 'status', 'total_qty', 'version',
        'created_by', 'updated_by', 'submitted_at', 'approved_by', 'approved_at',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
        'erp_status', 'erp_reference', 'erp_message', 'erp_synced_at',
    ];

    protected $attributes = [
        'status' => 'A',
        'version' => 1,
        'total_qty' => 0,
    ];

    protected function casts(): array
    {
        return [
            'salesman_id' => 'integer',
            'product_model' => 'integer',
            'product_serial_no' => 'integer',
            'product_var_size' => 'integer',
            'product_weight_min' => 'decimal:3',
            'product_weight_max' => 'decimal:3',
            'product_is_dc' => 'boolean',
            'platform_tray' => 'integer',
            'min_order' => 'integer',
            'trans_date' => 'date',
            'require_date' => 'date',
            'is_urgent' => 'boolean',
            'status' => PurchaseOrderStatus::class,
            'total_qty' => 'integer',
            'version' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'erp_status' => ErpSyncStatus::class,
            'erp_synced_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('ordinal');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function salesman(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'salesman_id', 'ID');
    }

    /**
     * @return MorphMany<AuditLog, $this>
     */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest('id');
    }

    /**
     * PO yang boleh dilihat pengguna: sales hanya miliknya (salesman = employee_id atau dibuat olehnya).
     *
     * @param  Builder<PurchaseOrder>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->canManageAllOrders()) {
            return;
        }

        $query->where(function (Builder $query) use ($user): void {
            $query->where('created_by', $user->id);

            if ($user->employee_id !== null) {
                $query->orWhere('salesman_id', $user->employee_id);
            }
        });
    }

    /**
     * @param  Builder<PurchaseOrder>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $query) use ($like): void {
            $query->where('number', 'like', $like)
                ->orWhere('product_label', 'like', $like)
                ->orWhere('salesman_code', 'like', $like);
        });
    }

    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->created_by === $user->id
            || ($user->employee_id !== null && $this->salesman_id === $user->employee_id);
    }

    /**
     * Ringkasan untuk daftar / notifikasi.
     *
     * @return array<string, mixed>
     */
    public function toSummaryArray(): array
    {
        return [
            'ulid' => $this->ulid,
            'number' => $this->number,
            'salesman_code' => $this->salesman_code,
            'product_label' => $this->product_label,
            'trans_date' => $this->trans_date->toDateString(),
            'require_date' => $this->require_date->toDateString(),
            'is_urgent' => $this->is_urgent,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'total_qty' => $this->total_qty,
            'erp_status' => $this->erp_status?->value,
            'erp_status_label' => $this->erp_status?->label(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
        ];
    }
}
