<?php

use App\Actions\Orders\ApprovePurchaseOrder;
use App\Enums\ErpSyncStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\OutboxEvent;
use App\Notifications\PurchaseOrderApproved;
use App\Notifications\PurchaseOrderCancelled;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    seedErp();
    $this->sales = salesUser();
    $this->mpc = mpcUser();
    $this->order = createOrder($this->sales);
});

test('pemilik dapat mengubah PO berstatus A; versi naik dan perubahan diaudit', function () {
    $payload = orderUpdatePayload(1, [
        'is_urgent' => true,
        'lines' => [['customer_id' => CUSTOMER_BMS, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_8K => 5]]],
    ]);

    $this->actingAs($this->sales)
        ->putJson(route('orders.update', $this->order), $payload)
        ->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.total_qty', 5)
        ->assertJsonPath('data.is_urgent', true);

    $order = $this->order->refresh()->load('items');

    expect($order->version)->toBe(2)
        ->and($order->updated_by)->toBe($this->sales->id)
        ->and($order->items)->toHaveCount(1)
        ->and($order->items->first()->customer_code)->toBe('BMS');

    $this->assertDatabaseHas('audit_logs', ['event' => 'purchase_order.updated', 'auditable_id' => $order->id]);
});

test('ubah dengan versi usang ditolak 409 (optimistic locking)', function () {
    $this->actingAs($this->sales)
        ->putJson(route('orders.update', $this->order), orderUpdatePayload(1))
        ->assertOk();

    $this->actingAs($this->sales)
        ->putJson(route('orders.update', $this->order), orderUpdatePayload(1, ['note' => 'perubahan lama']))
        ->assertConflict();

    expect($this->order->refresh()->version)->toBe(2)
        ->and($this->order->note)->toBeNull();
});

test('MPC menyetujui PO: status P, antre ERP, event outbox, dan notifikasi pembuat', function () {
    Notification::fake();

    $this->actingAs($this->mpc)
        ->post(route('orders.approve', $this->order), ['version' => 1])
        ->assertRedirect(route('orders.show', $this->order));

    $order = $this->order->refresh();

    expect($order->status)->toBe(PurchaseOrderStatus::Posted)
        ->and($order->erp_status)->toBe(ErpSyncStatus::Queued)
        ->and($order->approved_by)->toBe($this->mpc->id)
        ->and($order->version)->toBe(2);

    $event = OutboxEvent::query()->sole();

    expect($event->event_type)->toBe(ApprovePurchaseOrder::EVENT_POSTED)
        ->and($event->aggregate_id)->toBe($order->id)
        ->and($event->status)->toBe(OutboxEvent::STATUS_PENDING)
        ->and($event->payload['schema'])->toBe(1)
        ->and($event->payload['order']['number'])->toBe($order->number)
        ->and($event->payload['order']['approved_by'])->toBe($this->mpc->username)
        ->and($event->payload['items'])->toHaveCount(3);

    $this->assertDatabaseHas('audit_logs', ['event' => 'purchase_order.posted', 'auditable_id' => $order->id]);
    Notification::assertSentTo($this->sales, PurchaseOrderApproved::class);
});

test('sales tidak dapat menyetujui PO', function () {
    $this->actingAs($this->sales)
        ->post(route('orders.approve', $this->order), ['version' => 1])
        ->assertForbidden();

    expect($this->order->refresh()->status)->toBe(PurchaseOrderStatus::Active);
});

test('persetujuan dengan versi usang tidak mengubah PO', function () {
    $this->actingAs($this->sales)
        ->putJson(route('orders.update', $this->order), orderUpdatePayload(1))
        ->assertOk();

    $this->actingAs($this->mpc)
        ->post(route('orders.approve', $this->order), ['version' => 1])
        ->assertRedirect(route('orders.show', $this->order));

    expect($this->order->refresh()->status)->toBe(PurchaseOrderStatus::Active)
        ->and(OutboxEvent::query()->count())->toBe(0);
});

test('PO posting bersifat read-only', function () {
    $this->actingAs($this->mpc)->post(route('orders.approve', $this->order), ['version' => 1]);

    $this->actingAs($this->sales)
        ->putJson(route('orders.update', $this->order), orderUpdatePayload(2))
        ->assertForbidden();

    $this->actingAs($this->sales)
        ->post(route('orders.cancel', $this->order), ['reason' => 'Batal saja', 'version' => 2])
        ->assertForbidden();

    $this->actingAs($this->mpc)
        ->post(route('orders.approve', $this->order), ['version' => 2])
        ->assertForbidden();

    expect($this->order->refresh()->status)->toBe(PurchaseOrderStatus::Posted);
});

test('pembatalan wajib beralasan dan mencatat siapa yang membatalkan', function () {
    Notification::fake();

    $this->actingAs($this->mpc)
        ->post(route('orders.cancel', $this->order), ['reason' => '', 'version' => 1])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->mpc)
        ->post(route('orders.cancel', $this->order), ['reason' => 'Customer membatalkan order', 'version' => 1])
        ->assertRedirect(route('orders.show', $this->order));

    $order = $this->order->refresh();

    expect($order->status)->toBe(PurchaseOrderStatus::Cancelled)
        ->and($order->cancel_reason)->toBe('Customer membatalkan order')
        ->and($order->cancelled_by)->toBe($this->mpc->id);

    $this->assertDatabaseHas('audit_logs', ['event' => 'purchase_order.cancelled', 'auditable_id' => $order->id]);
    Notification::assertSentTo($this->sales, PurchaseOrderCancelled::class);
});

test('pemilik dapat membatalkan PO miliknya sendiri', function () {
    $this->actingAs($this->sales)
        ->post(route('orders.cancel', $this->order), ['reason' => 'Salah input produk', 'version' => 1])
        ->assertRedirect(route('orders.show', $this->order));

    expect($this->order->refresh()->status)->toBe(PurchaseOrderStatus::Cancelled);
});

test('admin dapat mengirim ulang PO yang ditolak ERP', function () {
    $admin = adminUser();
    $this->actingAs($this->mpc)->post(route('orders.approve', $this->order), ['version' => 1]);

    $this->order->refresh()->forceFill(['erp_status' => ErpSyncStatus::Rejected, 'erp_message' => 'Kode customer tidak dikenal'])->save();

    $this->actingAs($this->mpc)
        ->post(route('admin.orders.requeue', $this->order))
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.orders.requeue', $this->order))
        ->assertRedirect(route('orders.show', $this->order));

    expect($this->order->refresh()->erp_status)->toBe(ErpSyncStatus::Queued)
        ->and($this->order->erp_message)->toBeNull()
        ->and(OutboxEvent::query()->count())->toBe(2);

    $this->assertDatabaseHas('audit_logs', ['event' => 'purchase_order.erp_requeued', 'auditable_id' => $this->order->id]);
});
