<?php

namespace App\Actions\Orders;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductOrderItem;
use App\Models\User;
use App\Support\OrderCarats;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Aturan bisnis + normalisasi input grid PO (customer × kadar).
 *
 * Validasi bentuk data ada di Form Request; di sini validasi yang butuh data tabel:
 * salesman berperan Sales, produk aktif, customer milik salesman (customer.Salesman = user.ID),
 * dan minimal satu qty > 0. Baris tanpa qty diabaikan.
 *
 * @phpstan-type OrderLine array{customer_id: int, qty: array<int, int>}
 * @phpstan-type PreparedOrder array{salesman: User, product: Product, customers: Collection<int, Customer>, lines: list<OrderLine>}
 */
final class PrepareOrderData
{
    /**
     * @param  array<string, mixed>  $input
     * @return PreparedOrder
     *
     * @throws ValidationException
     */
    public function handle(User $actor, array $input): array
    {
        $salesman = $this->resolveSalesman($actor, $input);
        $product = $this->resolveProduct($input);

        /** @var list<array<string, mixed>> $rawLines */
        $rawLines = array_values((array) ($input['lines'] ?? []));

        $customerIds = array_values(array_unique(array_filter(
            array_map(fn (array $line): int => (int) $line['customer_id'], $rawLines),
        )));

        /** @var Collection<int, Customer> $customers */
        $customers = Customer::query()
            ->whereKey($customerIds)
            ->where('Salesman', $salesman->ID)
            ->get(['ID', 'Description', 'Salesman'])
            ->keyBy('ID');

        $errors = [];
        $lines = [];

        foreach ($rawLines as $index => $line) {
            $customerId = (int) $line['customer_id'];

            if ($customerId !== ProductOrderItem::STOCK_CUSTOMER_ID && ! $customers->has($customerId)) {
                $errors["lines.$index.customer_id"] = "Customer tidak terdaftar untuk salesman {$salesman->SW}.";

                continue;
            }

            $quantities = self::quantities((array) ($line['qty'] ?? []));

            if (array_sum($quantities) > 0) {
                $lines[] = ['customer_id' => $customerId, 'qty' => $quantities];
            }
        }

        if ($errors === [] && $lines === []) {
            $errors['lines'] = 'Isi minimal satu jumlah order (qty lebih dari 0).';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'salesman' => $salesman,
            'product' => $product,
            'customers' => $customers,
            'lines' => $lines,
        ];
    }

    /**
     * Qty per kadar (6, 8, 16, 17); nilai kosong = 0.
     *
     * @param  array<int|string, mixed>  $input
     * @return array<int, int>
     */
    public static function quantities(array $input): array
    {
        $quantities = [];

        foreach (OrderCarats::ids() as $carat) {
            $quantities[$carat] = max(0, (int) ($input[$carat] ?? $input[(string) $carat] ?? 0));
        }

        return $quantities;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolveSalesman(User $actor, array $input): User
    {
        if (! $actor->canManageAllOrders()) {
            if (! $actor->isSales()) {
                throw ValidationException::withMessages(['salesman_id' => 'Akun Anda bukan salesman.']);
            }

            return $actor;
        }

        $salesman = User::query()
            ->withRole(UserRole::Sales)
            ->whereKey((int) ($input['salesman_id'] ?? 0))
            ->first(['ID', 'SW', 'Permission']);

        if ($salesman === null) {
            throw ValidationException::withMessages([
                'salesman_id' => 'Salesman (ADMIN) tidak ditemukan atau tidak berperan Sales.',
            ]);
        }

        return $salesman;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolveProduct(array $input): Product
    {
        $product = Product::query()->find((int) ($input['product_id'] ?? 0));

        if ($product === null || ! $product->isActive()) {
            throw ValidationException::withMessages([
                'product_id' => 'Produk tidak ditemukan atau sudah tidak aktif. Sinkronkan katalog lalu pilih ulang produk.',
            ]);
        }

        return $product;
    }
}
