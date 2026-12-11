<?php

use App\Events\AuditRecorded;
use App\Models\ProductOrder;
use App\Models\ProductOrderItem;
use App\Support\OrderIds;
use App\Support\OrderNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
|--------------------------------------------------------------------------
| Ubah & hapus PO (tanpa kolom status, ADR-0007)
|--------------------------------------------------------------------------
|
| Sales boleh mengubah/menghapus PO miliknya pada hari yang sama dengan tanggal
| order; MPC & Admin kapan saja. Versi = hash isi PO (optimistic lock → 409).
|
*/

beforeEach(fn () => seedErp());

function freshOrder(int $id): ProductOrder
{
    return ProductOrder::query()->with(ProductOrder::summaryRelations())->findOrFail($id);
}

test('halaman ubah PO berisi versi dan qty saat ini', function () {
    $order = createOrder(salesUser());

    $this->actingAs(salesUser())
        ->get(route('orders.edit', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/Edit')
            ->where('order.id', $order->ID)
            ->where('form.version', $order->version())
            ->where('form.qty.6', 2)
            ->where('form.qty.8', 1)
            ->where('form.qty.16', 0)
            ->where('form.qty.17', 0)
            ->has('carats', 4)
            ->where('settings.stock_code', 'STOK'));
});

test('pemilik mengubah qty PO pada hari yang sama; versi berubah dan perubahan diaudit', function () {
    Event::fake([AuditRecorded::class]);
    $order = createOrder(salesUser());
    $version = $order->version();

    $response = $this->actingAs(salesUser())
        ->putJson(route('orders.update', $order), ['version' => $version, 'qty' => [6 => 5, 8 => 0, 16 => null, 17 => 2]])
        ->assertOk()
        ->assertJsonPath('data.id', $order->ID)
        ->assertJsonPath('data.total_qty', 7)
        ->assertJsonPath('data.url', route('orders.show', $order, false));

    $this->assertDatabaseHas('productorderitem', [
        'IDM' => $order->ID, 'Customer' => CUSTOMER_BMJ, 'Salesman' => SALES_DIAN,
        'Carat6K' => 5, 'Carat8K' => 0, 'Carat16K' => 0, 'Carat17K' => 2,
    ]);

    $newVersion = $response->json('data.version');
    expect($newVersion)->not->toBe($version)->toBe(freshOrder($order->ID)->version());

    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'purchase_order.updated'
        && $event->context['subject_id'] === $order->ID
        && $event->context['old']['Carat6K'] === 2
        && $event->context['new']['Carat6K'] === 5
        && $event->context['new']['Carat17K'] === 2);
});

test('produk, customer, salesman, dan tanggal order tidak dapat diganti lewat ubah PO', function () {
    $order = createOrder(salesUser());
    $createdAt = ProductOrder::query()->whereKey($order->ID)->value('CreateDate');

    $this->actingAs(salesUser())
        ->putJson(route('orders.update', $order), [
            'version' => $order->version(),
            'qty' => [6 => 1],
            'product_id' => PRODUCT_CNTG,
            'customer_id' => CUSTOMER_BMS,
            'salesman_id' => SALES_JEJE,
            'CreateDate' => '2020-01-01 00:00:00',
        ])
        ->assertOk();

    $this->assertDatabaseHas('productorder', ['ID' => $order->ID, 'Product' => PRODUCT_GRKT, 'CreateBy' => 'DIAN', 'CreateDate' => $createdAt]);
    $this->assertDatabaseHas('productorderitem', ['IDM' => $order->ID, 'Customer' => CUSTOMER_BMJ, 'Salesman' => SALES_DIAN, 'Carat6K' => 1, 'Carat8K' => 0]);
});

test('ubah dengan versi usang ditolak 409 (optimistic locking)', function () {
    $order = createOrder(salesUser());
    $stale = $order->version();

    // Pengguna lain (MPC) mengubah PO lebih dulu.
    $this->actingAs(mpcUser())
        ->putJson(route('orders.update', $order), ['version' => $stale, 'qty' => [6 => 9]])
        ->assertOk();

    $this->actingAs(salesUser())
        ->putJson(route('orders.update', $order), ['version' => $stale, 'qty' => [6 => 1]])
        ->assertConflict()
        ->assertJsonPath('message', 'PO telah diubah oleh pengguna lain. Muat ulang halaman untuk melihat versi terbaru.');

    $this->assertDatabaseHas('productorderitem', ['IDM' => $order->ID, 'Carat6K' => 9]);
});

test('ubah PO divalidasi: qty wajib > 0, kadar dikenal, versi valid', function (array $body, string $field, ?string $message) {
    $order = createOrder(salesUser());

    $response = $this->actingAs(salesUser())
        ->putJson(route('orders.update', $order), [...['version' => $order->version()], ...$body])
        ->assertUnprocessable();

    $message === null
        ? $response->assertJsonValidationErrors([$field])
        : $response->assertJsonValidationErrors([$field => $message]);

    $this->assertDatabaseHas('productorderitem', ['IDM' => $order->ID, 'Carat6K' => 2, 'Carat8K' => 1]);
})->with([
    'semua qty nol' => [['qty' => [6 => 0, 8 => 0]], 'qty', 'Isi minimal satu jumlah order (qty lebih dari 0). Untuk membatalkan PO, hapus PO.'],
    'kadar tidak dikenal' => [['qty' => [9 => 1]], 'qty', 'Kolom kadar tidak dikenal. Kadar yang tersedia: 6K, 8K, 16K, 17K.'],
    'qty negatif' => [['qty' => [6 => -1]], 'qty.6', null],
    'tanpa qty' => [['qty' => null], 'qty', null],
    'versi bukan hash' => [['version' => 'xyz', 'qty' => [6 => 1]], 'version', null],
]);

test('sales tidak dapat mengubah/menghapus PO setelah lewat hari order; MPC & admin tetap dapat', function () {
    $this->travelTo(now()->setTime(23, 59));
    $order = createOrder(salesUser());
    $version = $order->version();

    $this->travelTo(now()->addMinutes(2)); // sudah berganti hari

    $this->actingAs(salesUser())->get(route('orders.edit', $order))->assertForbidden();

    $this->actingAs(salesUser())
        ->putJson(route('orders.update', $order), ['version' => $version, 'qty' => [6 => 1]])
        ->assertForbidden()
        ->assertJsonPath('message', 'PO hanya dapat diubah sales pada hari yang sama dengan tanggal order. Hubungi MPC untuk perubahan.');

    $this->actingAs(salesUser())
        ->deleteJson(route('orders.destroy', $order), ['version' => $version])
        ->assertForbidden()
        ->assertJsonPath('message', 'PO hanya dapat dihapus sales pada hari yang sama dengan tanggal order. Hubungi MPC untuk perubahan.');

    $this->actingAs(salesUser())
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.is_today', false)
            ->where('can.update', false)
            ->where('can.delete', false));

    $this->actingAs(mpcUser())
        ->putJson(route('orders.update', $order), ['version' => $version, 'qty' => [6 => 1]])
        ->assertOk();

    $this->actingAs(adminUser())
        ->deleteJson(route('orders.destroy', $order), ['version' => freshOrder($order->ID)->version()])
        ->assertOk();

    expect(ProductOrder::query()->count())->toBe(0);
});

test('daftar PO menandai PO yang masih dapat diubah sales', function () {
    $this->travelTo(now()->subDay());
    $yesterday = createOrder(salesUser());
    $this->travelBack();
    $today = createOrder(salesUser());

    $this->actingAs(salesUser())
        ->get(route('orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.id', $today->ID)
            ->where('orders.data.0.can_update', true)
            ->where('orders.data.1.id', $yesterday->ID)
            ->where('orders.data.1.can_update', false));

    $this->actingAs(mpcUser())
        ->get(route('orders.index'))
        ->assertInertia(fn (Assert $page) => $page->where('orders.data.1.can_update', true));
});

test('pemilik menghapus PO: productorder & productorderitem terhapus dan isi lengkap diaudit', function () {
    Event::fake([AuditRecorded::class]);
    [$first, $second] = createOrders(salesUser())->all();

    $this->actingAs(salesUser())
        ->deleteJson(route('orders.destroy', $first), ['version' => $first->version()])
        ->assertOk()
        ->assertJsonPath('message', "PO {$first->ID} dihapus.")
        ->assertJsonPath('url', route('orders.index', absolute: false));

    $this->assertDatabaseMissing('productorder', ['ID' => $first->ID]);
    $this->assertDatabaseMissing('productorderitem', ['IDM' => $first->ID]);
    $this->assertDatabaseHas('productorder', ['ID' => $second->ID]);
    $this->assertDatabaseHas('productorderitem', ['IDM' => $second->ID]);

    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'purchase_order.deleted'
        && $event->context['subject_id'] === $first->ID
        && $event->context['old']['Customer'] === CUSTOMER_BMJ
        && $event->context['old']['Carat6K'] === 2
        && ! isset($event->context['new']));

    $this->actingAs(salesUser())->get(route('orders.show', $first->ID))->assertNotFound();
});

test('PO baru tidak memakai ulang ID PO terakhir yang dihapus, sehingga tetap muncul di notifikasi MPC dan tarikan ERP', function () {
    createOrder(salesUser());
    $latest = createOrder(salesUser());

    // MPC sudah melihat PO terakhir: penanda notifikasi = ID-nya; konektor ERP juga sudah menariknya.
    OrderNotifications::markAllRead(mpcUser());

    $this->actingAs(salesUser())
        ->deleteJson(route('orders.destroy', $latest), ['version' => $latest->version()])
        ->assertOk();

    $next = createOrder(salesUser());

    expect($next->ID)->toBe($latest->ID + 1)
        ->and(OrderIds::maxDeleted())->toBe($latest->ID)
        ->and(OrderNotifications::unreadCount(mpcUser()))->toBe(1);

    integrationCall('GET', '/api/integration/v1/orders?after_id='.$latest->ID)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.ID', $next->ID);
});

test('catatan ID terhapus hanya naik dan diabaikan bila berkasnya rusak', function () {
    OrderIds::rememberDeleted(10);
    OrderIds::rememberDeleted(7);

    expect(OrderIds::maxDeleted())->toBe(10)
        ->and(OrderIds::next())->toBe(11);

    Storage::disk('local')->put('salespo/max-deleted-order-id', 'bukan-angka');

    expect(OrderIds::maxDeleted())->toBe(0)
        ->and(OrderIds::next())->toBe(1);
});

test('hapus dengan versi usang ditolak 409', function () {
    $order = createOrder(salesUser());
    $stale = $order->version();

    $this->actingAs(mpcUser())
        ->putJson(route('orders.update', $order), ['version' => $stale, 'qty' => [6 => 4]])
        ->assertOk();

    $this->actingAs(salesUser())
        ->deleteJson(route('orders.destroy', $order), ['version' => $stale])
        ->assertConflict()
        ->assertJsonPath('message', 'PO telah diubah oleh pengguna lain. Muat ulang halaman sebelum menghapus.');

    $this->actingAs(salesUser())
        ->deleteJson(route('orders.destroy', $order), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('version');

    expect(ProductOrder::query()->whereKey($order->ID)->exists())->toBeTrue();
});

test('PO yang barisnya tidak lengkap (tanpa productorderitem) tidak dapat diubah', function () {
    $order = createOrder(mpcUser(), ['salesman_id' => SALES_DIAN]);
    $version = $order->version();
    ProductOrderItem::query()->whereKey($order->ID)->delete();

    // Tanpa item, sales tidak lagi pemilik PO → 404; MPC mendapat 409 (data tidak lengkap).
    $this->actingAs(salesUser())->get(route('orders.show', $order->ID))->assertNotFound();

    $this->actingAs(mpcUser())
        ->putJson(route('orders.update', $order->ID), ['version' => $version, 'qty' => [6 => 1]])
        ->assertConflict();
});
