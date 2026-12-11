<?php

use App\Support\OrderNotifications;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

/*
|--------------------------------------------------------------------------
| Notifikasi "PO baru" untuk MPC/Admin (tanpa tabel notifikasi, ADR-0007)
|--------------------------------------------------------------------------
*/

beforeEach(fn () => seedErp());

test('kunjungan pertama MPC memulai penanda dari PO terbaru (PO lama tidak dihitung)', function () {
    createOrders(salesUser());

    $this->actingAs(mpcUser())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 0));

    expect(OrderNotifications::lastSeen(mpcUser()))->toBe(2);
});

test('MPC menerima hitungan PO baru dari sales, tidak termasuk PO buatannya sendiri', function () {
    $this->actingAs(mpcUser())->get(route('dashboard'));

    createOrders(salesUser()); // 2 PO baru dari DIAN
    createOrder(mpcUser(), ['salesman_id' => SALES_JEJE, 'lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 1]]]]);

    $this->actingAs(mpcUser())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 2));

    // Admin punya penanda sendiri.
    $this->actingAs(adminUser())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 0));
});

test('halaman PO baru menandai PO yang belum dilihat lalu dapat ditandai semua sudah dilihat', function () {
    $this->actingAs(mpcUser())->get(route('dashboard'));

    createOrders(salesUser());
    createOrder(mpcUser(), ['salesman_id' => SALES_JEJE, 'lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [6 => 1]]]]);

    $this->actingAs(mpcUser())
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('notifications/Index')
            ->has('items.data', 3)
            ->where('items.data.0.id', 3)
            ->where('items.data.0.is_new', false) // buatan MPC sendiri
            ->where('items.data.1.is_new', true)
            ->where('items.data.1.url', route('orders.show', 2, false))
            ->where('items.data.2.is_new', true)
            ->has('carats', 4)
            ->where('notifications.unread', 2));

    $this->actingAs(mpcUser())
        ->from(route('notifications.index'))
        ->post(route('notifications.read-all'))
        ->assertRedirect(route('notifications.index'));

    $this->actingAs(mpcUser())
        ->get(route('notifications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.unread', 0)
            ->where('items.data.1.is_new', false));
});

test('penanda yang hilang dari cache dimulai ulang tanpa membanjiri notifikasi', function () {
    $this->actingAs(mpcUser())->get(route('dashboard'));
    createOrders(salesUser());

    Cache::forget(OrderNotifications::key(mpcUser()));

    $this->actingAs(mpcUser())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 0));
});

test('sales tidak menerima notifikasi PO baru', function () {
    createOrder(mpcUser(), ['salesman_id' => SALES_DIAN]);

    $this->actingAs(salesUser())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 0));

    expect(OrderNotifications::lastSeen(salesUser()))->toBeNull();

    $this->actingAs(salesUser())->get(route('notifications.index'))->assertForbidden();
});
