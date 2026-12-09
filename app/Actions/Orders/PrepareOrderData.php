<?php

namespace App\Actions\Orders;

use App\Enums\OrderPurpose;
use App\Models\CatalogItem;
use App\Models\Erp\Customer;
use App\Models\Erp\Employee;
use App\Models\Erp\ShortText;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Support\OrderCarats;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis + normalisasi input grid PO (customer × kadar) menjadi header & baris.
 *
 * Validasi bentuk data ada di Form Request; di sini validasi yang butuh data master:
 * salesman aktif, produk aktif, customer milik salesman, kadar tersedia, warna sepuh valid,
 * dan minimal satu qty > 0.
 */
final class PrepareOrderData
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{header: array<string, mixed>, items: list<array<string, mixed>>, total_qty: int}
     *
     * @throws ValidationException
     */
    public function handle(User $actor, array $input, ?PurchaseOrder $existing = null): array
    {
        $salesman = $this->resolveSalesman($actor, $input, $existing);
        $catalog = $this->resolveCatalog($input, $existing);

        $orderCaratIds = OrderCarats::ids();
        $caratCodes = OrderCarats::codes();
        $availableCaratIds = array_values(array_intersect($orderCaratIds, $catalog->availableCaratIds()));

        /** @var list<array<string, mixed>> $lines */
        $lines = array_values((array) ($input['lines'] ?? []));

        $customerIds = array_values(array_unique(array_filter(
            array_map(fn (array $line): int => (int) $line['customer_id'], $lines),
        )));
        $customers = Customer::query()->active()
            ->whereKey($customerIds)
            ->where('Salesman', $salesman->ID)
            ->get(['ID', 'SW'])
            ->keyBy('ID');

        $sepuhIds = array_values(array_unique(array_filter(
            array_map(fn (array $line): int => (int) ($line['sepuh_id'] ?? 0), $lines),
        )));
        $sepuhOptions = ShortText::query()->sepuh()->active()
            ->whereKey($sepuhIds)
            ->get(['ID', 'Description'])
            ->keyBy('ID');

        $errors = [];
        $items = [];
        $total = 0;
        $stockCode = (string) config('salespo.order.stock_code', 'STOK');

        foreach ($lines as $index => $line) {
            $customerId = (int) $line['customer_id'];
            $customer = $customers->get($customerId);

            if ($customerId !== PurchaseOrderItem::STOCK_CUSTOMER_ID && $customer === null) {
                $errors["lines.$index.customer_id"] = "Customer tidak terdaftar untuk salesman {$salesman->SW} atau sudah tidak aktif.";

                continue;
            }

            $sepuhId = isset($line['sepuh_id']) ? (int) $line['sepuh_id'] : null;
            $sepuh = $sepuhId !== null ? $sepuhOptions->get($sepuhId) : null;

            if ($sepuhId !== null && $sepuh === null) {
                $errors["lines.$index.sepuh_id"] = 'Warna sepuh tidak ditemukan atau sudah tidak aktif.';
            }

            /** @var array<int|string, int|string|null> $quantities */
            $quantities = (array) ($line['qty'] ?? []);

            foreach (array_keys($quantities) as $caratKey) {
                if (! in_array((int) $caratKey, $orderCaratIds, true)) {
                    $errors["lines.$index.qty.$caratKey"] = 'Kolom kadar tidak dikenal.';
                }
            }

            // Urutan baris mengikuti urutan kolom kadar formulir kertas.
            foreach ($orderCaratIds as $caratId) {
                $qty = (int) ($quantities[$caratId] ?? $quantities[(string) $caratId] ?? 0);

                if ($qty <= 0) {
                    continue;
                }

                if (! in_array($caratId, $availableCaratIds, true)) {
                    $errors["lines.$index.qty.$caratId"] = 'Kadar '.($caratCodes[$caratId] ?? $caratId).' belum tersedia untuk produk ini.';

                    continue;
                }

                $items[] = [
                    'ordinal' => count($items) + 1,
                    'customer_id' => $customerId,
                    'customer_code' => $customer !== null ? $customer->SW : $stockCode,
                    'purpose' => $customer !== null ? OrderPurpose::Customer : OrderPurpose::Stock,
                    'carat_id' => $caratId,
                    'carat_code' => $caratCodes[$caratId] ?? (string) $caratId,
                    'product_id' => $catalog->resolveProductId($caratId, $sepuhId),
                    'qty' => $qty,
                    'sepuh_id' => $sepuh?->ID,
                    'sepuh_label' => $sepuh?->Description,
                    'note' => isset($line['note']) && $line['note'] !== '' ? (string) $line['note'] : null,
                ];

                $total += $qty;
            }
        }

        if ($errors === [] && $total === 0) {
            $errors['lines'] = 'Isi minimal satu jumlah order (qty lebih dari 0).';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'header' => [
                'salesman_id' => $salesman->ID,
                'salesman_code' => $salesman->SW,
                'product_model' => $catalog->product_model,
                'product_serial_no' => $catalog->serial_no,
                'product_var_size' => $catalog->var_size,
                'product_label' => $catalog->label,
                'product_photo' => $catalog->photo,
                'product_weight_min' => $catalog->weight_min,
                'product_weight_max' => $catalog->weight_max,
                'product_is_dc' => $catalog->is_dc,
                'platform_tray' => $catalog->platform_tray,
                'min_order' => $catalog->min_order,
                'trans_date' => (string) $input['trans_date'],
                'require_date' => (string) $input['require_date'],
                'is_urgent' => (bool) ($input['is_urgent'] ?? false),
                'note' => isset($input['note']) && $input['note'] !== '' ? (string) $input['note'] : null,
            ],
            'items' => $items,
            'total_qty' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolveSalesman(User $actor, array $input, ?PurchaseOrder $existing): Employee
    {
        $salesmanId = match (true) {
            $existing !== null => $existing->salesman_id,
            $actor->canManageAllOrders() => (int) ($input['salesman_id'] ?? 0),
            default => (int) $actor->employee_id,
        };

        $salesman = Employee::query()->find($salesmanId);

        // PO lama tetap boleh diubah walau salesman kemudian dinonaktifkan di ERP.
        if ($salesman === null || ($existing === null && $salesman->Active !== 'Y')) {
            throw ValidationException::withMessages([
                'salesman_id' => 'Salesman (ADMIN) tidak ditemukan atau sudah tidak aktif di ERP.',
            ]);
        }

        return $salesman;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolveCatalog(array $input, ?PurchaseOrder $existing): CatalogItem
    {
        $key = $existing !== null
            ? CatalogItem::makeKey($existing->product_model, $existing->product_serial_no, $existing->product_var_size)
            : (string) ($input['catalog_key'] ?? '');

        $catalog = CatalogItem::query()->where('key', $key)->first();

        if ($catalog === null || ($existing === null && ! $catalog->is_active)) {
            throw ValidationException::withMessages([
                'catalog_key' => 'Produk tidak ditemukan atau sudah tidak aktif. Sinkronkan katalog lalu pilih ulang produk.',
            ]);
        }

        return $catalog;
    }
}
