<?php

namespace App\Actions\Orders;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\PurchaseOrderSubmitted;
use App\Support\AuditTrail;
use App\Support\DocumentNumber;
use App\Support\OrderSnapshot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Membuat PO (status A) secara idempoten berdasarkan client_key (UUID dari perangkat).
 * Kirim ulang dengan client_key yang sama dari pengguna yang sama mengembalikan PO yang sudah ada.
 */
final class CreatePurchaseOrder
{
    public function __construct(
        private readonly PrepareOrderData $prepare,
        private readonly DocumentNumber $numbers,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{order: PurchaseOrder, created: bool}
     */
    public function handle(User $actor, array $input): array
    {
        $clientKey = (string) $input['client_key'];

        if ($existing = $this->findReplay($actor, $clientKey)) {
            return ['order' => $existing, 'created' => false];
        }

        $data = $this->prepare->handle($actor, $input);

        try {
            $order = DB::transaction(function () use ($actor, $clientKey, $data): PurchaseOrder {
                $now = now();

                $order = PurchaseOrder::query()->create([
                    ...$data['header'],
                    'number' => $this->numbers->next((string) config('salespo.order.number_prefix', 'PO'), $now),
                    'client_key' => $clientKey,
                    'status' => PurchaseOrderStatus::Active,
                    'total_qty' => $data['total_qty'],
                    'version' => 1,
                    'created_by' => $actor->id,
                    'submitted_at' => $now,
                ]);

                $order->items()->createMany($data['items']);

                AuditTrail::record(
                    'purchase_order.created',
                    $order,
                    new: OrderSnapshot::forAudit($order),
                    metadata: ['client_key' => $clientKey],
                    user: $actor,
                );

                return $order;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            // Dua kiriman bersamaan dengan client_key sama: kembalikan yang sudah tersimpan.
            if ($existing = $this->findReplay($actor, $clientKey)) {
                return ['order' => $existing, 'created' => false];
            }

            throw $exception;
        }

        $approvers = User::query()->active()->approvers()->whereKeyNot($actor->id)->get();
        Notification::send($approvers, new PurchaseOrderSubmitted($order));

        return ['order' => $order, 'created' => true];
    }

    private function findReplay(User $actor, string $clientKey): ?PurchaseOrder
    {
        $existing = PurchaseOrder::query()->where('client_key', $clientKey)->first();

        if ($existing !== null && $existing->created_by !== $actor->id) {
            throw new ConflictHttpException('Kunci dokumen sudah dipakai oleh PO lain. Buat draf baru.');
        }

        return $existing;
    }
}
