<?php

namespace App\Support;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;

/**
 * Mengubah baris PO (customer × kadar) menjadi baris grid seperti formulir kertas:
 * satu baris per customer, kolom per kadar, + Warna Sepuh & Keterangan.
 *
 * @phpstan-type GridRow array{customer_id: int, customer_code: string, purpose: string, sepuh_id: int|null, sepuh_label: string|null, note: string|null, qty: array<int, int>, total: int}
 */
final class OrderGrid
{
    /**
     * @param  iterable<PurchaseOrderItem>  $items
     * @return list<GridRow>
     */
    public static function rows(iterable $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            $key = $item->customer_id;

            if (! isset($rows[$key])) {
                $rows[$key] = [
                    'customer_id' => $item->customer_id,
                    'customer_code' => $item->customer_code,
                    'purpose' => $item->purpose->value,
                    'sepuh_id' => $item->sepuh_id,
                    'sepuh_label' => $item->sepuh_label,
                    'note' => $item->note,
                    'qty' => [],
                    'total' => 0,
                ];
            }

            $rows[$key]['qty'][$item->carat_id] = ($rows[$key]['qty'][$item->carat_id] ?? 0) + $item->qty;
            $rows[$key]['total'] += $item->qty;
        }

        return array_values($rows);
    }

    /**
     * @param  list<array{qty: array<int, int>}>  $rows
     * @return array<int, int>
     */
    public static function totals(array $rows): array
    {
        $totals = [];

        foreach ($rows as $row) {
            foreach ($row['qty'] as $caratId => $qty) {
                $totals[$caratId] = ($totals[$caratId] ?? 0) + $qty;
            }
        }

        return $totals;
    }

    /**
     * Rekap lintas PO untuk satu kartu produk: dikelompokkan per salesman (ADMIN) lalu customer,
     * jumlah dijumlahkan; warna sepuh & keterangan yang berbeda digabung.
     *
     * @param  iterable<PurchaseOrder>  $orders  (relasi items sudah dimuat)
     * @return list<array{salesman_id: int, salesman_code: string, orders: list<string>, rows: list<GridRow>, total: int}>
     */
    public static function recap(iterable $orders): array
    {
        $groups = [];

        foreach ($orders as $order) {
            $salesmanId = $order->salesman_id;

            $groups[$salesmanId] ??= [
                'salesman_id' => $salesmanId,
                'salesman_code' => $order->salesman_code,
                'orders' => [],
                'rows' => [],
                'total' => 0,
            ];

            $groups[$salesmanId]['orders'][] = $order->number;

            foreach (self::rows($order->items) as $row) {
                $existing = $groups[$salesmanId]['rows'][$row['customer_id']] ?? null;

                if ($existing === null) {
                    $groups[$salesmanId]['rows'][$row['customer_id']] = $row;
                } else {
                    foreach ($row['qty'] as $caratId => $qty) {
                        $existing['qty'][$caratId] = ($existing['qty'][$caratId] ?? 0) + $qty;
                    }

                    $existing['total'] += $row['total'];
                    $existing['sepuh_label'] = self::mergeText($existing['sepuh_label'], $row['sepuh_label']);
                    $existing['note'] = self::mergeText($existing['note'], $row['note']);
                    $groups[$salesmanId]['rows'][$row['customer_id']] = $existing;
                }

                $groups[$salesmanId]['total'] += $row['total'];
            }
        }

        $result = [];

        foreach ($groups as $group) {
            $rows = array_values($group['rows']);

            // Customer dulu (urut kode), baris STOK di akhir — seperti formulir kertas.
            usort($rows, fn (array $a, array $b): int => [$a['customer_id'] === 0, $a['customer_code']] <=> [$b['customer_id'] === 0, $b['customer_code']]);

            $group['rows'] = $rows;
            $result[] = $group;
        }

        usort($result, fn (array $a, array $b): int => strcmp($a['salesman_code'], $b['salesman_code']));

        return $result;
    }

    private static function mergeText(?string $current, ?string $next): ?string
    {
        if ($next === null || $next === '' || $current === $next) {
            return $current;
        }

        if ($current === null || $current === '') {
            return $next;
        }

        return str_contains($current, $next) ? $current : $current.'; '.$next;
    }
}
