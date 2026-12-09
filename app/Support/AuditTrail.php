<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Pencatat audit log (append-only). Dipanggil dari Action di dalam transaksi yang sama
 * dengan perubahan data sehingga log dan data selalu konsisten.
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
    ): AuditLog {
        $request = request();
        $actor = $user ?? Auth::user();

        return AuditLog::query()->create([
            'user_id' => $actor instanceof User ? $actor->id : null,
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $old === [] ? null : $old,
            'new_values' => $new === [] ? null : $new,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);
    }
}
