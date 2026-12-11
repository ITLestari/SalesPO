<?php

namespace App\Support;

use App\Models\ProductOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Notifikasi "PO baru" untuk MPC/Admin tanpa tabel notifikasi (ADR-0007):
 * PO dengan ID lebih besar dari penanda "terakhir dilihat" (disimpan di cache per pengguna),
 * tidak termasuk PO yang dibuat pengguna itu sendiri.
 */
final class OrderNotifications
{
    public static function key(User $user): string
    {
        return 'salespo:notifications:last-seen:'.$user->ID;
    }

    public static function lastSeen(User $user): ?int
    {
        $value = Cache::get(self::key($user));

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return Builder<ProductOrder>
     */
    public static function unreadQuery(User $user, int $lastSeen): Builder
    {
        return ProductOrder::query()
            ->where('ID', '>', $lastSeen)
            ->where('CreateBy', '!=', $user->SW);
    }

    public static function unreadCount(User $user): int
    {
        if (! $user->canManageAllOrders()) {
            return 0;
        }

        $lastSeen = self::lastSeen($user);

        if ($lastSeen === null) {
            // Pertama kali (atau cache dibersihkan): mulai dari PO terbaru saat ini.
            self::markAllRead($user);

            return 0;
        }

        return self::unreadQuery($user, $lastSeen)->count();
    }

    public static function markAllRead(User $user): void
    {
        Cache::put(
            self::key($user),
            (int) ProductOrder::query()->max('ID'),
            now()->addDays((int) config('salespo.notifications.marker_days', 365)),
        );
    }
}
