<?php

use App\Events\AuditRecorded;
use App\Models\ProductOrder;
use App\Models\ProductOrderItem;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => seedErp());

test('halaman buat PO dapat dibuka sales; hanya MPC/Admin yang memilih salesman', function () {
    $this->actingAs(salesUser())
        ->get(route('orders.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/Create')
            ->where('canChooseSalesman', false));

    $this->actingAs(mpcUser())
        ->get(route('orders.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canChooseSalesman', true));
});

test('setiap baris customer menjadi satu productorder + productorderitem (IDM = ID)', function () {
    $this->freezeSecond();

    $response = $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload())
        ->assertCreated()
        ->assertJsonPath('replayed', false)
        ->assertJsonPath('data.ids', [1, 2])
        ->assertJsonPath('data.number', '1, 2')
        ->assertJsonPath('data.url', route('orders.index', absolute: false))
        ->assertJsonPath('data.orders.0.customer_label', 'BMJ')
        ->assertJsonPath('data.orders.1.customer_label', 'STOK')
        ->assertJsonPath('data.orders.0.total_qty', 3);

    expect($response->json('data.orders.0.qty'))->toBe(['6' => 2, '8' => 1, '16' => 0, '17' => 0]);

    $this->assertDatabaseHas('productorder', [
        'ID' => 1,
        'CreateDate' => now()->format('Y-m-d H:i:s'),
        'CreateBy' => 'DIAN',
        'Product' => PRODUCT_GRKT,
    ]);
    $this->assertDatabaseHas('productorderitem', [
        'IDM' => 1, 'Salesman' => SALES_DIAN, 'Customer' => CUSTOMER_BMJ,
        'Carat6K' => 2, 'Carat8K' => 1, 'Carat16K' => 0, 'Carat17K' => 0,
    ]);
    $this->assertDatabaseHas('productorderitem', [
        'IDM' => 2, 'Salesman' => SALES_DIAN, 'Customer' => STOCK_CUSTOMER,
        'Carat6K' => 0, 'Carat8K' => 0, 'Carat16K' => 0, 'Carat17K' => 3,
    ]);

    expect(ProductOrder::query()->count())->toBe(2)
        ->and(ProductOrderItem::query()->count())->toBe(2);
});

test('satu baris customer menghasilkan satu PO dengan URL detail', function () {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload([
            'lines' => [
                ['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 0]],
                ['customer_id' => CUSTOMER_BMS, 'qty' => [16 => 4, 17 => null]],
            ],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.ids', [1])
        ->assertJsonPath('data.url', route('orders.show', 1, false))
        ->assertJsonPath('data.orders.0.customer_label', 'BMS');

    // Baris tanpa qty diabaikan.
    expect(ProductOrder::query()->count())->toBe(1);
});

test('ID baru = MAX(ID, IDM) + 1 sehingga tidak bentrok dengan data aplikasi lain', function () {
    ProductOrder::query()->create(['ID' => 40, 'CreateDate' => now(), 'CreateBy' => 'ERP', 'Product' => PRODUCT_GRKT]);
    ProductOrderItem::query()->create(['IDM' => 57, 'Salesman' => SALES_JEJE, 'Customer' => CUSTOMER_MRK, 'Carat6K' => 1, 'Carat8K' => 0, 'Carat16K' => 0]);

    $orders = createOrders(salesUser());

    expect($orders->modelKeys())->toBe([58, 59]);

    $next = createOrder(salesUser());

    expect($next->ID)->toBe(60);
});

test('pembuatan PO dicatat di audit log', function () {
    Event::fake([AuditRecorded::class]);

    $payload = orderPayload();

    $this->actingAs(salesUser())->postJson(route('orders.store'), $payload)->assertCreated();

    Event::assertDispatchedTimes(AuditRecorded::class, 2);
    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'purchase_order.created'
        && $event->context['subject_type'] === 'productorder'
        && $event->context['subject_id'] === 1
        && $event->context['user'] === 'DIAN'
        && $event->context['metadata'] === ['client_key' => $payload['client_key']]
        && $event->context['new']['Carat6K'] === 2);
});

test('kirim ulang dengan client_key sama bersifat idempoten (tidak membuat PO ganda)', function () {
    $payload = orderPayload();

    $this->actingAs(salesUser())->postJson(route('orders.store'), $payload)->assertCreated();

    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), $payload)
        ->assertOk()
        ->assertJsonPath('replayed', true)
        ->assertJsonPath('data.ids', [1, 2]);

    expect(ProductOrder::query()->count())->toBe(2);
});

test('client_key yang sama dari pengguna lain tidak memakai PO milik orang lain', function () {
    $payload = orderPayload();

    $this->actingAs(salesUser())->postJson(route('orders.store'), $payload)->assertCreated();

    $this->actingAs(salesUser(SALES_JEJE))
        ->postJson(route('orders.store'), [...$payload, 'lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [8 => 2]]]])
        ->assertCreated()
        ->assertJsonPath('data.ids', [3]);
});

test('kiriman gagal validasi tidak mengunci client_key', function () {
    $payload = orderPayload(['product_id' => PRODUCT_INACTIVE]);

    $this->actingAs(salesUser())->postJson(route('orders.store'), $payload)->assertUnprocessable();

    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), [...$payload, 'product_id' => PRODUCT_GRKT])
        ->assertCreated();
});

test('customer milik salesman lain atau tidak terdaftar ditolak', function (int $customer) {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload([
            'lines' => [['customer_id' => $customer, 'qty' => [6 => 1]]],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.customer_id' => 'Customer tidak terdaftar untuk salesman DIAN.']);

    expect(ProductOrder::query()->count())->toBe(0);
})->with(['milik JEJE' => CUSTOMER_MRK, 'tidak terdaftar' => 9999]);

test('produk nonaktif atau tidak dikenal ditolak', function (int $product) {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload(['product_id' => $product]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'product_id' => 'Produk tidak ditemukan atau sudah tidak aktif. Sinkronkan katalog lalu pilih ulang produk.',
        ]);
})->with(['nonaktif' => PRODUCT_INACTIVE, 'tidak dikenal' => 99999]);

test('kolom kadar di luar 6K/8K/16K/17K ditolak (8KP & 17KP belum ada di tabel)', function () {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload([
            'lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 1, 7 => 2]]],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.qty' => 'Kolom kadar tidak dikenal. Kadar yang tersedia: 6K, 8K, 16K, 17K.']);
});

test('PO tanpa qty sama sekali ditolak', function () {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload([
            'lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 0, 8 => null]]],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines' => 'Isi minimal satu jumlah order (qty lebih dari 0).']);
});

test('validasi bentuk data', function (array $overrides, string $field) {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'client_key bukan UUID' => [['client_key' => 'bukan-uuid'], 'client_key'],
    'produk kosong' => [['product_id' => null], 'product_id'],
    'tanpa baris' => [['lines' => []], 'lines'],
    'qty negatif' => [['lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => -1]]]], 'lines.0.qty.6'],
    'qty melebihi batas' => [['lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 10000]]]], 'lines.0.qty.6'],
    'qty bukan angka' => [['lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 'dua']]]], 'lines.0.qty.6'],
    'kolom tambahan pada baris' => [['lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 1], 'note' => 'x']]], 'lines.0'],
    'customer ganda' => [['lines' => [
        ['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 1]],
        ['customer_id' => CUSTOMER_BMJ, 'qty' => [8 => 1]],
    ]], 'lines.1.customer_id'],
]);

test('pesan validasi memakai bahasa Indonesia', function () {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload(['product_id' => null]))
        ->assertJsonValidationErrors(['product_id' => 'Produk wajib diisi.']);

    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload(['lines' => [
            ['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 1]],
            ['customer_id' => CUSTOMER_BMJ, 'qty' => [8 => 1]],
        ]]))
        ->assertJsonValidationErrors(['lines.1.customer_id' => 'Customer yang sama tidak boleh muncul dua kali dalam satu kiriman.']);
});

test('salesman_id dari sales diabaikan: PO selalu untuk salesman akun sendiri', function () {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload([
            'salesman_id' => SALES_JEJE,
            'lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 1]]],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.orders.0.salesman_code', 'DIAN');

    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload([
            'salesman_id' => SALES_JEJE,
            'lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 1]]],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.customer_id']);
});

test('MPC wajib memilih salesman berperan Sales dan dapat membuat PO untuk salesman mana pun', function () {
    $mpc = mpcUser();

    $this->actingAs($mpc)
        ->postJson(route('orders.store'), orderPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['salesman_id']);

    $this->actingAs($mpc)
        ->postJson(route('orders.store'), orderPayload(['salesman_id' => USER_MPC]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['salesman_id' => 'Salesman (ADMIN) tidak ditemukan atau tidak berperan Sales.']);

    $this->actingAs($mpc)
        ->postJson(route('orders.store'), orderPayload([
            'salesman_id' => SALES_JEJE,
            'lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 4]]],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.customer_id' => 'Customer tidak terdaftar untuk salesman JEJE.']);

    $this->actingAs($mpc)
        ->postJson(route('orders.store'), orderPayload([
            'salesman_id' => SALES_JEJE,
            'lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 4]]],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.orders.0.salesman_code', 'JEJE')
        ->assertJsonPath('data.orders.0.created_by', 'MPC');

    $this->assertDatabaseHas('productorderitem', ['IDM' => 1, 'Salesman' => SALES_JEJE, 'Customer' => CUSTOMER_MRK, 'Carat6K' => 4]);
});

test('pengiriman PO dibatasi rate limit', function () {
    $sales = salesUser();

    foreach (range(1, 30) as $attempt) {
        $this->actingAs($sales)->postJson(route('orders.store'), ['client_key' => 'x']);
    }

    $this->actingAs($sales)
        ->postJson(route('orders.store'), orderPayload())
        ->assertTooManyRequests();
});
