<?php

namespace App\Http\Requests\Orders;

/**
 * Aturan bersama form PO (grid customer × kadar).
 */
trait OrderFormRules
{
    /**
     * @return array<string, mixed>
     */
    protected function orderRules(): array
    {
        $maxQty = (int) config('salespo.order.max_qty_per_cell', 9999);
        $backdate = (int) config('salespo.order.max_backdate_days', 30);

        return [
            // Toleransi +1 hari untuk pengguna di zona WITA/WIT (server memakai WIB).
            'trans_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->subDays($backdate)->toDateString(), 'before_or_equal:'.today()->addDay()->toDateString()],
            'require_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:trans_date', 'before_or_equal:'.today()->addYear()->toDateString()],
            'is_urgent' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:'.(int) config('salespo.order.max_lines', 200)],
            'lines.*' => ['required', 'array:customer_id,sepuh_id,note,qty'],
            'lines.*.customer_id' => ['required', 'integer', 'min:0', 'distinct'],
            'lines.*.sepuh_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.note' => ['nullable', 'string', 'max:150'],
            'lines.*.qty' => ['required', 'array'],
            'lines.*.qty.*' => ['nullable', 'integer', 'min:0', 'max:'.$maxQty],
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
            'catalog_key' => 'produk',
            'trans_date' => 'tanggal order',
            'require_date' => 'tanggal kebutuhan',
            'is_urgent' => 'patas',
            'note' => 'catatan',
            'lines' => 'baris order',
            'lines.*.customer_id' => 'customer',
            'lines.*.sepuh_id' => 'warna sepuh',
            'lines.*.note' => 'keterangan',
            'lines.*.qty' => 'jumlah',
            'lines.*.qty.*' => 'jumlah',
            'version' => 'versi dokumen',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.*.customer_id.distinct' => 'Customer yang sama tidak boleh muncul dua kali dalam satu PO.',
            'lines.*.array' => 'Format baris order tidak valid.',
            'trans_date.after_or_equal' => 'Tanggal order paling lama :date (maksimal '.config('salespo.order.max_backdate_days').' hari ke belakang).',
            'trans_date.before_or_equal' => 'Tanggal order tidak boleh melewati hari ini.',
            'require_date.after_or_equal' => 'Tanggal kebutuhan tidak boleh sebelum tanggal order.',
            'lines.required' => 'Isi minimal satu baris order.',
        ];
    }
}
