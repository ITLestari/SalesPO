<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('beranda mengarah ke dashboard', function () {
    $this->get('/')->assertRedirect('/dashboard');
});

test('tamu diarahkan ke halaman login', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('pengguna login dapat membuka dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
});

test('sales hanya melihat statistik PO miliknya sendiri', function () {
    seedErp();
    $dian = salesUser(SALESMAN_DIAN);
    $jeje = salesUser(SALESMAN_JEJE);

    createOrder($dian);
    createOrder($dian);
    createOrder($jeje, [
        'lines' => [['customer_id' => CUSTOMER_MRK, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 1]]],
    ]);

    $this->actingAs($dian)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.active', 2)
            ->has('recent', 2)
            ->where('pending', []));
});

test('MPC melihat antrean persetujuan seluruh sales', function () {
    seedErp();
    $mpc = mpcUser();

    createOrder(salesUser(SALESMAN_DIAN));
    createOrder(salesUser(SALESMAN_JEJE), [
        'lines' => [['customer_id' => CUSTOMER_MRK, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_6K => 1]]],
    ]);

    $this->actingAs($mpc)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.active', 2)
            ->has('pending', 2));
});
