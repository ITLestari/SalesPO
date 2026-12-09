<?php

namespace App\Support;

use App\Models\Erp\ProductCarat;
use Illuminate\Support\Facades\Cache;

/**
 * Kolom kadar grid order (urut seperti formulir kertas) beserta label ERP (productcarat.Description)
 * dan warna penanda. Di-cache; dibersihkan saat master productcarat disinkronkan.
 */
final class OrderCarats
{
    public const CACHE_KEY = 'salespo:order-carats';

    /**
     * @return list<array{id: int, code: string, color: string}>
     */
    public static function all(): array
    {
        /** @var list<array{id: int, code: string, color: string}> */
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function (): array {
            /** @var list<int> $ids */
            $ids = config('salespo.order.carat_ids', []);

            $labels = ProductCarat::query()->whereIn('ID', $ids)->pluck('Description', 'ID');

            return array_map(fn (int $id): array => [
                'id' => $id,
                'code' => (string) ($labels[$id] ?? 'K'.$id),
                'color' => self::color($id),
            ], $ids);
        });
    }

    /**
     * @return list<int>
     */
    public static function ids(): array
    {
        return array_map(fn (array $carat): int => $carat['id'], self::all());
    }

    /**
     * @return array<int, string>
     */
    public static function codes(): array
    {
        $codes = [];

        foreach (self::all() as $carat) {
            $codes[$carat['id']] = $carat['code'];
        }

        return $codes;
    }

    public static function color(int $caratId): string
    {
        /** @var array<int, string> $colors */
        $colors = config('salespo.order.carat_colors', []);

        return $colors[$caratId] ?? (string) config('salespo.order.carat_default_color', '#808080');
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
