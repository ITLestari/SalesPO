<?php

use App\Enums\OrderPurpose;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\PurchaseOrderSubmitted;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedErp();
});

test('halaman buat PO dapat dibuka sales yang tertaut salesman', function () {
    $this->actingAs(salesUser())
        ->get(route('orders.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/Create')
            ->where('canChooseSalesman', false));
});

test('sales membuat PO: nomor berurutan, baris per kadar, audit, dan notifikasi MPC', function () {
    Notification::fake();
    $sales = salesUser();
    $mpc = mpcUser();
    $payload = orderPayload(['is_urgent' => true, 'note' => 'Untuk pameran']);

    $response = $this->actingAs($sales)->postJson(route('orders.store'), $payload);

    $response->assertCreated()
        ->assertJsonPath('replayed', false)
        ->assertJsonPath('data.status', 'A')
        ->assertJsonPath('data.total_qty', 6)
        ->assertJsonPath('data.salesman_code', 'DIAN');

    $order = PurchaseOrder::query()->with('items')->sole();

    expect($order->number)->toBe('PO-'.now()->format('ym').'-00001')
        ->and($order->status)->toBe(PurchaseOrderStatus::Active)
        ->and($order->is_urgent)->toBeTrue()
        ->and($order->product_label)->toBe('GRKT - 10417 (P175)')
        ->and($order->platform_tray)->toBe(14)
        ->and($order->created_by)->toBe($sales->id)
        ->and($order->items)->toHaveCount(3);

    $response->assertJsonPath('data.url', route('orders.show', $order, false));

    $stock = $order->items->firstWhere('customer_id', 0);
    expect($stock->purpose)->toBe(OrderPurpose::Stock)
        ->and($stock->customer_code)->toBe('STOK')
        ->and($stock->carat_code)->toBe('17K')
        ->and($stock->qty)->toBe(3);

    $bmj = $order->items->where('customer_id', CUSTOMER_BMJ)->values();
    expect($bmj->pluck('carat_id')->all())->toBe([CARAT_6K, CARAT_8K])
        ->and($bmj->first()->sepuh_label)->toBe('Kuning')
        ->and($bmj->first()->note)->toBe('Kirim cepat');

    $this->assertDatabaseHas('audit_logs', [
        'event' => 'purchase_order.created',
        'auditable_id' => $order->id,
        'user_id' => $sales->id,
    ]);

    Notification::assertSentTo($mpc, PurchaseOrderSubmitted::class);
    Notification::assertNotSentTo($sales, PurchaseOrderSubmitted::class);
});

test('nomor PO bertambah dan tidak pernah ganda', function () {
    $sales = salesUser();

    $first = createOrder($sales);
    $second = createOrder($sales);

    expect($first->number)->toEndWith('-00001')
        ->and($second->number)->toEndWith('-00002');
});

test('kirim ulang dengan client_key sama bersifat idempoten (tidak membuat PO ganda)', function () {
    $sales = salesUser();
    $payload = orderPayload();

    $first = $this->actingAs($sales)->postJson(route('orders.store'), $payload)->assertCreated();
    $replay = $this->actingAs($sales)->postJson(route('orders.store'), $payload)->assertOk();

    $replay->assertJsonPath('replayed', true)
        ->assertJsonPath('data.ulid', $first->json('data.ulid'));

    expect(PurchaseOrder::query()->count())->toBe(1);
});

test('client_key milik pengguna lain ditolak dengan 409', function () {
    $payload = orderPayload();
    $this->actingAs(salesUser())->postJson(route('orders.store'), $payload)->assertCreated();

    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), $payload)
        ->assertConflict()
        ->assertJsonPath('message', 'Kunci dokumen sudah dipakai oleh PO lain. Buat draf baru.');

    expect(PurchaseOrder::query()->count())->toBe(1);
});

test('customer milik salesman lain ditolak', function () {
    $payload = orderPayload([
        'lines' => [['customer_id' => CUSTOMER_MRK, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 1]]],
    ]);

    $this->actingAs(salesUser(SALESMAN_DIAN))
        ->postJson(route('orders.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.customer_id']);
});

test('kadar yang belum tersedia untuk produk ditolak', function () {
    // GRKT-10418 (P160) hanya tersedia di 6K, 8K, 17K.
    $payload = orderPayload([
        'catalog_key' => PRODUCT_KEY_LIMITED,
        'lines' => [['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => null, 'note' => null, 'qty' => [13 => 2]]],
    ]);

    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.qty.13']);
});

test('kolom kadar di luar formulir ditolak', function () {
    $payload = orderPayload([
        'lines' => [['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 1, CARAT_20K => 1]]],
    ]);

    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.qty.'.CARAT_20K]);
});

test('PO tanpa qty sama sekali ditolak', function () {
    $payload = orderPayload([
        'lines' => [['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 0]]],
    ]);

    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines' => 'Isi minimal satu jumlah order (qty lebih dari 0).']);
});

test('validasi bentuk data berbahasa Indonesia', function (array $overrides, string $field) {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with([
    'client_key bukan UUID' => [['client_key' => 'bukan-uuid'], 'client_key'],
    'produk kosong' => [['catalog_key' => ''], 'catalog_key'],
    'produk tidak dikenal' => [['catalog_key' => '999-1-0'], 'catalog_key'],
    'tanggal terlalu lama' => [['trans_date' => '2020-01-01'], 'trans_date'],
    'tanggal kebutuhan sebelum tanggal order' => [['require_date' => '2020-01-01'], 'require_date'],
    'qty negatif' => [['lines' => [['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => -1]]]], 'lines.0.qty.'.CARAT_6K],
    'qty melebihi batas' => [['lines' => [['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 10000]]]], 'lines.0.qty.'.CARAT_6K],
    'customer ganda' => [['lines' => [
        ['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 1]],
        ['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_8K => 1]],
    ]], 'lines.1.customer_id'],
    'warna sepuh tidak dikenal' => [['lines' => [['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => 999, 'note' => null, 'qty' => [CARAT_6K => 1]]]], 'lines.0.sepuh_id'],
]);

test('pesan validasi memakai bahasa Indonesia', function () {
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload(['trans_date' => '']))
        ->assertJsonValidationErrors(['trans_date' => 'Tanggal order wajib diisi.']);
});

test('sales yang belum tertaut salesman ERP tidak dapat membuat PO', function () {
    $user = User::factory()->sales(null)->create();

    $this->actingAs($user)->postJson(route('orders.store'), orderPayload())->assertForbidden();
    $this->actingAs($user)->get(route('orders.create'))->assertForbidden();
});

test('sales tidak dapat membuat PO atas nama salesman lain', function () {
    $sales = salesUser(SALESMAN_DIAN);

    // salesman_id dari sales diabaikan: PO selalu milik salesman akun sendiri.
    $this->actingAs($sales)
        ->postJson(route('orders.store'), orderPayload(['salesman_id' => SALESMAN_JEJE]))
        ->assertCreated()
        ->assertJsonPath('data.salesman_code', 'DIAN');
});

test('MPC wajib memilih salesman dan dapat membuat PO untuk salesman mana pun', function () {
    $mpc = mpcUser();

    $this->actingAs($mpc)
        ->postJson(route('orders.store'), orderPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['salesman_id']);

    $this->actingAs($mpc)
        ->postJson(route('orders.store'), orderPayload([
            'salesman_id' => SALESMAN_JEJE,
            'lines' => [['customer_id' => CUSTOMER_MRK, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 4]]],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.salesman_code', 'JEJE');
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
