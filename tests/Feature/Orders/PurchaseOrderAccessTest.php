<?php

use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedErp();
    $this->dian = salesUser(SALESMAN_DIAN);
    $this->jeje = salesUser(SALESMAN_JEJE);
    $this->order = createOrder($this->dian);
});

test('pemilik dapat melihat detail PO beserta grid dan riwayat', function () {
    $this->actingAs($this->dian)
        ->get(route('orders.show', $this->order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/Show')
            ->where('order.ulid', $this->order->ulid)
            ->where('order.total_qty', 6)
            ->has('grid.rows', 2)
            ->has('history', 1)
            ->where('can.update', true)
            ->where('can.approve', false));
});

test('sales lain tidak dapat melihat PO (404, bukan 403, agar keberadaan PO tidak bocor)', function () {
    $this->actingAs($this->jeje)->get(route('orders.show', $this->order))->assertNotFound();
    $this->actingAs($this->jeje)->get(route('orders.edit', $this->order))->assertNotFound();
    $this->actingAs($this->jeje)->get(route('orders.pdf', $this->order))->assertNotFound();
});

test('sales lain tidak dapat mengubah atau membatalkan PO', function () {
    $this->actingAs($this->jeje)
        ->putJson(route('orders.update', $this->order), orderUpdatePayload(1))
        ->assertNotFound();

    $this->actingAs($this->jeje)
        ->post(route('orders.cancel', $this->order), ['reason' => 'Coba batalkan', 'version' => 1])
        ->assertNotFound();

    expect($this->order->refresh()->status->value)->toBe('A')
        ->and($this->order->version)->toBe(1);
});

test('URL memakai ULID; ID numerik internal tidak dapat dipakai', function () {
    $this->actingAs($this->dian)->get('/orders/'.$this->order->id)->assertNotFound();
});

test('daftar PO sales hanya berisi PO miliknya', function () {
    createOrder($this->jeje, [
        'lines' => [['customer_id' => CUSTOMER_MRK, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 1]]],
    ]);

    $this->actingAs($this->jeje)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/Index')
            ->has('orders.data', 1)
            ->where('orders.data.0.salesman_code', 'JEJE')
            ->where('salesmen', []));
});

test('MPC melihat semua PO dan dapat menyaring per salesman', function () {
    createOrder($this->jeje, [
        'lines' => [['customer_id' => CUSTOMER_MRK, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 1]]],
    ]);
    $mpc = mpcUser();

    $this->actingAs($mpc)
        ->get(route('orders.index'))
        ->assertInertia(fn (Assert $page) => $page->has('orders.data', 2));

    $this->actingAs($mpc)
        ->get(route('orders.index', ['salesman' => SALESMAN_JEJE]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)
            ->where('filters.salesman', (string) SALESMAN_JEJE));

    $this->actingAs($mpc)->get(route('orders.show', $this->order))->assertOk();
});

test('pencarian dan filter status pada daftar PO', function () {
    $this->actingAs($this->dian)
        ->get(route('orders.index', ['q' => $this->order->number, 'status' => 'A']))
        ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1));

    $this->actingAs($this->dian)
        ->get(route('orders.index', ['status' => 'P']))
        ->assertInertia(fn (Assert $page) => $page->has('orders.data', 0));

    $this->actingAs($this->dian)
        ->get(route('orders.index', ['status' => 'X']))
        ->assertSessionHasErrors('status');
});

test('pemilik dapat mengunduh PDF PO', function () {
    $response = $this->actingAs($this->dian)->get(route('orders.pdf', $this->order));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
});

test('rekap per produk hanya untuk MPC & admin', function () {
    $this->actingAs($this->dian)->get(route('recap.index'))->assertForbidden();

    $this->actingAs(mpcUser())
        ->get(route('recap.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('recap/Index'));
});
