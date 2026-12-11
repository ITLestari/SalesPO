<?php

use App\Models\ProductOrder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => seedErp());

test('pemilik dapat melihat detail PO beserta grid seperti formulir kertas', function () {
    $order = createOrder(salesUser());

    $this->actingAs(salesUser())
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/Show')
            ->where('order.id', $order->ID)
            ->where('order.number', (string) $order->ID)
            ->where('order.created_by', 'DIAN')
            ->where('order.customer_label', 'BMJ')
            ->where('order.salesman_code', 'DIAN')
            ->where('order.total_qty', 3)
            ->where('order.is_today', true)
            ->where('order.version', $order->version())
            ->where('order.product.label', 'GRKT - 10417 (P175)')
            ->where('order.product.platform', 14)
            ->where('order.product.is_active', true)
            ->where('grid.salesman_code', 'DIAN')
            ->where('grid.rows.0.customer_label', 'BMJ')
            ->where('grid.rows.0.total', 3)
            ->where('grid.totals.6', 2)
            ->where('grid.totals.8', 1)
            ->has('grid.carats', 4)
            ->where('can.update', true)
            ->where('can.delete', true));
});

test('sales lain tidak dapat melihat/mengubah/menghapus PO (404, bukan 403, agar keberadaan PO tidak bocor)', function () {
    $order = createOrder(salesUser());
    $other = salesUser(SALES_JEJE);

    $this->actingAs($other)->get(route('orders.show', $order))->assertNotFound();
    $this->actingAs($other)->get(route('orders.edit', $order))->assertNotFound();
    $this->actingAs($other)->get(route('orders.pdf', $order))->assertNotFound();
    $this->actingAs($other)
        ->putJson(route('orders.update', $order), ['version' => $order->version(), 'qty' => [6 => 9]])
        ->assertNotFound();
    $this->actingAs($other)
        ->deleteJson(route('orders.destroy', $order), ['version' => $order->version()])
        ->assertNotFound();

    $this->assertDatabaseHas('productorderitem', ['IDM' => $order->ID, 'Carat6K' => 2]);
});

test('URL memakai ID PO berupa angka positif', function (string $uri) {
    createOrder(salesUser());

    $this->actingAs(mpcUser())->get($uri)->assertNotFound();
})->with(['bukan angka' => '/orders/abc', 'nol' => '/orders/0', 'diawali nol' => '/orders/01', 'tidak ada' => '/orders/999']);

test('daftar PO sales hanya berisi PO miliknya', function () {
    $own = createOrders(salesUser());
    $foreign = createOrder(salesUser(SALES_JEJE), ['lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 1]]]]);

    $this->actingAs(salesUser())
        ->get(route('orders.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/Index')
            ->has('orders.data', 2)
            ->where('orders.data.0.id', $own[1]->ID)
            ->where('orders.data.1.id', $own[0]->ID)
            ->where('orders.data.0.can_update', true)
            ->where('salesmen', [])
            ->where('canCreate', true)
            ->has('carats', 4));

    $this->actingAs(salesUser(SALES_JEJE))
        ->get(route('orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.id', $foreign->ID));
});

test('filter salesman dari sales diabaikan', function () {
    createOrder(salesUser());
    createOrder(salesUser(SALES_JEJE), ['lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 1]]]]);

    $this->actingAs(salesUser())
        ->get(route('orders.index', ['salesman' => SALES_JEJE]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.salesman_code', 'DIAN')
            ->where('filters.salesman', ''));
});

test('MPC melihat semua PO dan dapat menyaring per salesman', function () {
    createOrders(salesUser());
    $jeje = createOrder(salesUser(SALES_JEJE), ['lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 1]]]]);

    $this->actingAs(mpcUser())
        ->get(route('orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 3)
            ->where('salesmen', [
                ['value' => (string) SALES_DIAN, 'label' => 'DIAN'],
                ['value' => (string) SALES_JEJE, 'label' => 'JEJE'],
            ]));

    $this->actingAs(mpcUser())
        ->get(route('orders.index', ['salesman' => SALES_JEJE]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.id', $jeje->ID)
            ->where('filters.salesman', (string) SALES_JEJE));
});

test('pencarian daftar PO: nomor, customer, produk, salesman, dan STOK', function (string $term, array $expectedIds) {
    createOrders(salesUser()); // ID 1 = BMJ, ID 2 = STOK (GRKT)
    createOrder(salesUser(), ['product_id' => PRODUCT_CNTG, 'lines' => [['customer_id' => CUSTOMER_BMS, 'qty' => [8 => 1]]]]); // ID 3
    createOrder(mpcUser(), ['salesman_id' => SALES_JEJE, 'lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 1]]]]); // ID 4

    $this->actingAs(mpcUser())
        ->get(route('orders.index', ['q' => $term]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('orders.data', fn ($data) => collect($data)->pluck('id')->sort()->values()->all() === $expectedIds));
})->with([
    'nomor PO' => ['3', [3]],
    'customer' => ['bms', [3]],
    'produk' => ['CNTG', [3]],
    'salesman' => ['jeje', [4]],
    'stok' => ['stok', [2]],
    'karakter wildcard tidak dianggap wildcard' => ['%', []],
]);

test('filter tanggal order (CreateDate) inklusif', function () {
    $this->travelTo(now()->subDays(10)->setTime(23, 59, 59));
    $old = createOrder(salesUser());
    $this->travelBack();
    $new = createOrder(salesUser());

    $day = $old->CreateDate->toDateString();

    $this->actingAs(salesUser())
        ->get(route('orders.index', ['from' => $day, 'to' => $day]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.id', $old->ID));

    $this->actingAs(salesUser())
        ->get(route('orders.index', ['from' => now()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.id', $new->ID));

    $this->actingAs(salesUser())
        ->get(route('orders.index', ['from' => '2026-12-31', 'to' => '2026-01-01']))
        ->assertSessionHasErrors('to');
});

test('pemilik dapat mengunduh PDF PO (dengan foto produk bila ada)', function () {
    $order = createOrder(salesUser());
    Storage::disk(config('salespo.photos.disk'))->put('product-photos/'.PRODUCT_GRKT.'.jpg', fakeJpeg(20, 20));

    $response = $this->actingAs(salesUser())->get(route('orders.pdf', $order));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->getContent())->toStartWith('%PDF');
});

test('MPC dapat membuka semua PO', function () {
    $order = createOrder(salesUser());

    $this->actingAs(mpcUser())->get(route('orders.show', $order))->assertOk();
    $this->actingAs(adminUser())->get(route('orders.pdf', $order))->assertOk();
});

test('rekap per produk menggabungkan PO semua salesman seperti formulir kertas', function () {
    createOrders(salesUser()); // BMJ 6K=2 8K=1, STOK 17K=3
    createOrder(salesUser(), ['lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 5]]]]); // BMJ lagi
    createOrder(mpcUser(), ['salesman_id' => SALES_JEJE, 'lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [16 => 4]]]]);
    createOrder(salesUser(), ['product_id' => PRODUCT_CNTG, 'lines' => [['customer_id' => CUSTOMER_BMS, 'qty' => [8 => 1]]]]);

    $this->actingAs(mpcUser())
        ->get(route('recap.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('recap/Index')
            ->where('filters.from', today()->startOfMonth()->toDateString())
            ->where('filters.to', today()->toDateString())
            ->has('products.data', 2)
            ->where('products.data.0.product_id', PRODUCT_GRKT)
            ->where('products.data.0.orders_count', 4)
            ->where('products.data.0.total_qty', 15)
            ->where('products.data.1.product_id', PRODUCT_CNTG)
            ->where('selected', null));

    $this->actingAs(mpcUser())
        ->get(route('recap.index', ['product' => PRODUCT_GRKT]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selected.product.label', 'GRKT - 10417 (P175)')
            ->where('selected.total', 15)
            ->where('selected.totals.6', 7)
            ->where('selected.totals.17', 3)
            ->has('selected.groups', 2)
            ->where('selected.groups.0.salesman_code', 'DIAN')
            ->where('selected.groups.0.total', 11)
            ->has('selected.groups.0.rows', 2)
            ->where('selected.groups.0.rows.0.customer_label', 'BMJ')
            ->where('selected.groups.0.rows.0.qty.6', 7)
            ->where('selected.groups.0.rows.0.orders', [1, 3])
            ->where('selected.groups.0.rows.1.customer_label', 'STOK')
            ->where('selected.groups.1.salesman_code', 'JEJE')
            ->has('selected.orders', 4));

    $response = $this->actingAs(mpcUser())->get(route('recap.pdf', ['product' => PRODUCT_GRKT]));
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf');
});

test('rekap PDF tanpa PO untuk produk & periode menghasilkan 404', function () {
    createOrder(salesUser());

    $this->actingAs(mpcUser())->get(route('recap.pdf', ['product' => PRODUCT_CNTG]))->assertNotFound();
    $this->actingAs(mpcUser())->get(route('recap.pdf'))->assertNotFound();
});

test('rekap per produk dan notifikasi hanya untuk MPC & admin', function () {
    $this->actingAs(salesUser())->get(route('recap.index'))->assertForbidden();
    $this->actingAs(salesUser())->get(route('recap.pdf', ['product' => PRODUCT_GRKT]))->assertForbidden();
    $this->actingAs(salesUser())->get(route('notifications.index'))->assertForbidden();
    $this->actingAs(salesUser())->post(route('notifications.read-all'))->assertForbidden();

    $this->actingAs(mpcUser())->get(route('recap.index'))->assertOk();
    $this->actingAs(adminUser())->get(route('recap.index'))->assertOk();
});

test('PO yang produknya tidak ada lagi di master tetap dapat dibuka', function () {
    $order = createOrder(salesUser());
    ProductOrder::query()->whereKey($order->ID)->update(['Product' => 77777]);

    $this->actingAs(mpcUser())
        ->get(route('orders.show', $order->ID))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.product_label', 'Produk #77777')
            ->where('order.product.is_active', false));
});
