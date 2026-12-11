<?php

use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => seedErp());

test('beranda mengarah ke dashboard', function () {
    $this->get('/')->assertRedirect('/dashboard');
});

test('tamu diarahkan ke halaman login', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('pengguna login dapat membuka dashboard dengan data akun yang aman', function () {
    $this->actingAs(salesUser())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('auth.user', [
                'id' => (string) SALES_DIAN,
                'username' => 'DIAN',
                'name' => 'DIAN',
                'role' => 'sales',
                'role_label' => 'Sales',
            ])
            ->where('auth.can', [
                'create_orders' => true,
                'manage_all_orders' => false,
                'view_recap' => false,
                'admin' => false,
            ])
            ->where('notifications.unread', 0));
});

test('statistik dashboard: sales hanya PO miliknya, MPC semua PO', function () {
    $this->travelTo(now()->subMonthsNoOverflow(2));
    createOrder(salesUser()); // ID 1, dua bulan lalu
    $this->travelBack();

    createOrders(salesUser()); // ID 2 & 3, hari ini
    createOrder(salesUser(SALES_JEJE), ['lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 1]]]]); // ID 4

    $this->actingAs(salesUser())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats', ['today' => 2, 'month' => 2, 'total' => 3])
            ->has('recent', 3)
            ->where('recent.0.id', 3)
            ->where('recent.2.id', 1));

    $this->actingAs(salesUser(SALES_JEJE))
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats', ['today' => 1, 'month' => 1, 'total' => 1])
            ->where('recent.0.customer_label', 'MRK'));

    $this->actingAs(mpcUser())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats', ['today' => 3, 'month' => 3, 'total' => 4])
            ->has('recent', 4)
            ->where('auth.can.view_recap', true)
            ->where('auth.can.admin', false));
});

test('dashboard menampilkan paling banyak 5 PO terbaru', function () {
    foreach (range(1, 4) as $ignored) {
        createOrders(salesUser());
    }

    $this->actingAs(salesUser())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.total', 8)
            ->has('recent', 5)
            ->where('recent.0.id', 8));
});
