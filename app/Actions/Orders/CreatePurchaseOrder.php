<?php

namespace App\Actions\Orders;

use App\Models\ProductOrder;
use App\Models\ProductOrderItem;
use App\Models\User;
use App\Support\AuditTrail;
use App\Support\OrderIds;
use App\Support\OrderSnapshot;
use App\Support\TransactionRetry;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Menyimpan kiriman form PO: setiap baris customer dengan qty > 0 menjadi satu productorder
 * (ID dari OrderIds::next(), CreateDate = sekarang, CreateBy = SW pengirim, Product) dan satu
 * productorderitem (IDM = ID, Salesman, Customer, Carat6K/8K/16K/17K) dalam satu transaksi.
 *
 * Idempoten per client_key (UUID dari perangkat): kiriman ulang dari antrean offline dengan
 * client_key yang sama mengembalikan PO yang sudah tersimpan. Kunci disimpan di cache
 * (tanpa tabel tambahan, ADR-0007).
 *
 * @phpstan-import-type PreparedOrder from PrepareOrderData
 */
final class CreatePurchaseOrder
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(private readonly PrepareOrderData $prepare) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{orders: Collection<int, ProductOrder>, created: bool}
     */
    public function handle(User $actor, array $input): array
    {
        $clientKey = (string) $input['client_key'];
        $cacheKey = 'salespo:order-submit:'.$actor->ID.':'.$clientKey;

        if (($replay = $this->replay($cacheKey)) !== null) {
            return ['orders' => $replay, 'created' => false];
        }

        $data = $this->prepare->handle($actor, $input);

        try {
            return Cache::lock($cacheKey.':lock', 30)->block(10, function () use ($actor, $data, $cacheKey, $clientKey): array {
                if (($replay = $this->replay($cacheKey)) !== null) {
                    return ['orders' => $replay, 'created' => false];
                }

                $orders = $this->insert($actor, $data);

                Cache::put(
                    $cacheKey,
                    $orders->modelKeys(),
                    now()->addDays((int) config('salespo.order.idempotency_days', 30)),
                );

                foreach ($orders as $order) {
                    AuditTrail::record(
                        'purchase_order.created',
                        $order,
                        new: OrderSnapshot::of($order),
                        metadata: ['client_key' => $clientKey],
                        user: $actor,
                    );
                }

                return ['orders' => $orders, 'created' => true];
            });
        } catch (LockTimeoutException) {
            throw new ServiceUnavailableHttpException(5, 'Kiriman yang sama sedang diproses. Coba lagi sebentar.');
        }
    }

    /**
     * @param  PreparedOrder  $data
     * @return Collection<int, ProductOrder>
     */
    private function insert(User $actor, array $data): Collection
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($actor, $data): Collection {
                    $nextId = OrderIds::next();
                    $now = now();
                    $orders = new Collection;

                    foreach ($data['lines'] as $offset => $line) {
                        $id = $nextId + $offset;

                        $order = ProductOrder::query()->create([
                            'ID' => $id,
                            'CreateDate' => $now,
                            'CreateBy' => $actor->SW,
                            'Product' => $data['product']->ID,
                        ]);

                        $item = ProductOrderItem::query()->create([
                            'IDM' => $id,
                            'Salesman' => $data['salesman']->ID,
                            'Customer' => $line['customer_id'],
                            ...self::columns($line['qty']),
                        ]);

                        $item->setRelation('customerRecord', $data['customers']->get($line['customer_id']));
                        $item->setRelation('salesmanUser', $data['salesman']);
                        $order->setRelation('item', $item);
                        $order->setRelation('productRecord', $data['product']);

                        $orders->push($order);
                    }

                    return $orders;
                }, TransactionRetry::ATTEMPTS);
            } catch (UniqueConstraintViolationException $exception) {
                // ID bentrok dengan aplikasi lain yang menulis tabel yang sama: hitung ulang MAX(ID).
                if ($attempt >= self::MAX_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * @param  array<int, int>  $quantities
     * @return array<string, int>
     */
    public static function columns(array $quantities): array
    {
        $columns = [];

        foreach ($quantities as $carat => $qty) {
            $columns[ProductOrderItem::column($carat)] = $qty;
        }

        return $columns;
    }

    /**
     * @return Collection<int, ProductOrder>|null
     */
    private function replay(string $cacheKey): ?Collection
    {
        $ids = Cache::get($cacheKey);

        if (! is_array($ids)) {
            return null;
        }

        return ProductOrder::query()
            ->whereKey(array_map('intval', $ids))
            ->with(ProductOrder::summaryRelations())
            ->orderBy('ID')
            ->get();
    }
}
