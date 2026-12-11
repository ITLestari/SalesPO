<?php

namespace App\Support;

use App\Events\AuditRecorded;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pencatat audit log (append-only) ke berkas harian storage/logs/audit-YYYY-MM-DD.log (format JSON),
 * karena database pengguna tidak punya tabel audit dan SalesPO tidak menambah tabel (ADR-0007).
 *
 * Kata sandi tidak pernah dicatat.
 */
final class AuditTrail
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        string $event,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        array $metadata = [],
        ?User $user = null,
    ): void {
        $request = request();
        $actor = $user ?? Auth::user();

        $context = array_filter([
            'user_id' => $actor instanceof User ? $actor->ID : null,
            'user' => $actor instanceof User ? $actor->SW : null,
            'subject_type' => $subject?->getTable(),
            'subject_id' => $subject?->getKey(),
            'old' => $old === [] ? null : $old,
            'new' => $new === [] ? null : $new,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent() !== null ? Str::limit($request->userAgent(), 250, '') : null,
        ], fn (mixed $value): bool => $value !== null);

        Log::channel(self::channel())->info($event, $context);

        AuditRecorded::dispatch($event, $context);
    }

    /**
     * Nama channel audit. LOG_AUDIT_CHANNEL=null dibaca env() sebagai null PHP → channel "null"
     * (tidak dicatat, untuk test). Nilai kosong → "audit", agar audit tidak mati karena salah isi
     * dan Laravel tidak jatuh ke logger darurat (laravel.log) karena nama channel kosong.
     */
    private static function channel(): string
    {
        $channel = config('logging.audit_channel');

        if ($channel === null) {
            return 'null';
        }

        return is_string($channel) && trim($channel) !== '' ? trim($channel) : 'audit';
    }
}
