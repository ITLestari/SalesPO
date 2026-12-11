<?php

namespace App\Support;

use App\Models\ProductOrder;

/**
 * Baris grid seperti formulir kertas (ADMIN → CUSTOMER × kadar).
 *
 * Satu productorder = satu baris customer. Rekap menggabungkan banyak PO untuk satu produk:
 * dikelompokkan per salesman lalu customer, qty dijumlahkan.
 *
 * @phpstan-type GridRow array{customer_id: int, customer_label: string, qty: array<int, int>, total: int, orders: list<int>}
 * @phpstan-type GridGroup array{salesman_id: int, salesman_code: string, rows: list<GridRow>, total: int}
 */
final class OrderGrid
{
    /**
     * @return GridRow
     */
    public static function row(ProductOrder $order): array
    {
        $item = $order->item;
        $quantities = $item !== null ? $item->quantities() : array_fill_keys(OrderCarats::ids(), 0);

        return [
            'customer_id' => $item !== null ? $item->Customer : 0,
            'customer_label' => $item !== null ? $item->customerLabel() : '-',
            'qty' => $quantities,
            'total' => array_sum($quantities),
            'orders' => [$order->ID],
        ];
    }

    /**
     * @param  list<array{qty: array<int, int>}>  $rows
     * @return array<int, int>
     */
    public static function totals(array $rows): array
    {
        $totals = array_fill_keys(OrderCarats::ids(), 0);

        foreach ($rows as $row) {
            foreach ($row['qty'] as $carat => $qty) {
                $totals[$carat] = ($totals[$carat] ?? 0) + $qty;
            }
        }

        return $totals;
    }

    /**
     * @param  iterable<ProductOrder>  $orders  relasi item.customerRecord & item.salesmanUser sudah dimuat
     * @return list<GridGroup>
     */
    public static function recap(iterable $orders): array
    {
        /** @var array<int, array{salesman_id: int, salesman_code: string, rows: array<int, GridRow>, total: int}> $groups */
        $groups = [];

        foreach ($orders as $order) {
            $item = $order->item;

            if ($item === null) {
                continue;
            }

            $salesmanId = $item->Salesman;
            $groups[$salesmanId] ??= [
                'salesman_id' => $salesmanId,
                'salesman_code' => $item->salesmanLabel(),
                'rows' => [],
                'total' => 0,
            ];

            $row = self::row($order);
            $existing = $groups[$salesmanId]['rows'][$row['customer_id']] ?? null;

            if ($existing === null) {
                $groups[$salesmanId]['rows'][$row['customer_id']] = $row;
            } else {
                foreach ($row['qty'] as $carat => $qty) {
                    $existing['qty'][$carat] = ($existing['qty'][$carat] ?? 0) + $qty;
                }

                $existing['total'] += $row['total'];
                $existing['orders'] = [...$existing['orders'], ...$row['orders']];
                $groups[$salesmanId]['rows'][$row['customer_id']] = $existing;
            }

            $groups[$salesmanId]['total'] += $row['total'];
        }

        $result = [];

        foreach ($groups as $group) {
            $rows = array_values($group['rows']);

            // Customer urut nama, baris STOK (Customer = 0) di akhir — seperti formulir kertas.
            usort($rows, fn (array $a, array $b): int => [$a['customer_id'] === 0, $a['customer_label']] <=> [$b['customer_id'] === 0, $b['customer_label']]);

            $result[] = [...$group, 'rows' => $rows];
        }

        usort($result, fn (array $a, array $b): int => strcmp($a['salesman_code'], $b['salesman_code']));

        return $result;
    }
}
