<?php

use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedErp();
    $this->mpc = mpcUser();
    $this->order = createOrder(salesUser());
});

test('MPC menerima notifikasi PO baru dan jumlah belum dibaca dibagikan ke halaman', function () {
    expect($this->mpc->unreadNotifications()->count())->toBe(1);

    $this->actingAs($this->mpc)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('notifications/Index')
            ->has('items.data', 1)
            ->where('items.data.0.data.number', $this->order->number)
            // Shared prop lonceng header tidak boleh tertimpa prop halaman.
            ->where('notifications.unread', 1));
});

test('notifikasi dapat ditandai dibaca satu per satu atau sekaligus', function () {
    $notification = $this->mpc->notifications()->sole();

    $this->actingAs($this->mpc)
        ->post(route('notifications.read', $notification->id))
        ->assertRedirect();

    expect($this->mpc->unreadNotifications()->count())->toBe(0);

    createOrder(salesUser());
    createOrder(salesUser());
    expect($this->mpc->unreadNotifications()->count())->toBe(2);

    $this->actingAs($this->mpc)->post(route('notifications.read-all'))->assertRedirect();

    expect($this->mpc->unreadNotifications()->count())->toBe(0);
});

test('pengguna tidak dapat menandai notifikasi milik orang lain', function () {
    $notification = $this->mpc->notifications()->sole();

    $this->actingAs(mpcUser())
        ->post(route('notifications.read', $notification->id))
        ->assertNotFound();

    expect($notification->refresh()->read_at)->toBeNull();
});
