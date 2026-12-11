<?php

namespace App\Http\Requests\Orders;

use App\Support\OrderCarats;

/**
 * Aturan bersama form PO (grid customer × kadar 6K/8K/16K/17K).
 */
trait OrderFormRules
{
    /**
     * Aturan qty satu baris: kunci = kadar (6, 8, 16, 17).
     *
     * @return array<string, mixed>
     */
    protected function quantityRules(string $prefix): array
    {
        $maxQty = (int) config('salespo.order.max_qty_per_cell', 9999);

        return [
            $prefix => ['required', 'array:'.implode(',', OrderCarats::ids())],
            $prefix.'.*' => ['nullable', 'integer', 'min:0', 'max:'.$maxQty],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'client_key' => 'kunci dokumen',
            'salesman_id' => 'salesman (ADMIN)',
            'product_id' => 'produk',
            'lines' => 'baris order',
            'lines.*.customer_id' => 'customer',
            'lines.*.qty' => 'jumlah',
            'lines.*.qty.*' => 'jumlah',
            'qty' => 'jumlah',
            'qty.*' => 'jumlah',
            'version' => 'versi dokumen',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.*.customer_id.distinct' => 'Customer yang sama tidak boleh muncul dua kali dalam satu kiriman.',
            'lines.*.array' => 'Format baris order tidak valid.',
            'lines.*.qty.array' => 'Kolom kadar tidak dikenal. Kadar yang tersedia: 6K, 8K, 16K, 17K.',
            'qty.array' => 'Kolom kadar tidak dikenal. Kadar yang tersedia: 6K, 8K, 16K, 17K.',
            'lines.required' => 'Isi minimal satu baris order.',
        ];
    }
}
