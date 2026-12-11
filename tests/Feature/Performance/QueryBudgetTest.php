<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| Anggaran query (anti N+1)
|--------------------------------------------------------------------------
|
| Jumlah query sebuah halaman tidak boleh tumbuh mengikuti jumlah baris.
| Model::shouldBeStrict() sudah menangkap lazy loading; test ini juga
| menangkap query per baris yang eksplisit (count/exists di dalam loop).
|
*/

beforeEach(function () {
    seedErp();
    $this->sales = salesUser();
    $this->mpc = mpcUser();
});

/**
 * Jumlah query satu request GET (setelah satu request pemanasan cache).
 */
function queriesFor(User $user, string $uri): int
{
    test()->actingAs($user)->get($uri)->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();

    test()->actingAs($user)->get($uri)->assertOk();

    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

test('jumlah query halaman tidak bergantung jumlah PO', function (string $role, string $uri) {
    $user = $role === 'mpc' ? $this->mpc : $this->sales;

    createOrder($this->sales);
    $few = queriesFor($user, $uri);

    foreach (range(1, 10) as $ignored) {
        createOrder($this->sales);
    }

    $many = queriesFor($user, $uri);

    expect($few)->toBeGreaterThan(0)
        ->and($many)->toBe($few);
})->with([
    'daftar PO (sales)' => ['sales', '/orders'],
    'daftar PO (MPC)' => ['mpc', '/orders'],
    'dashboard (MPC)' => ['mpc', '/dashboard'],
    'dashboard (sales)' => ['sales', '/dashboard'],
    'notifikasi (MPC)' => ['mpc', '/notifications'],
    'rekap per produk (MPC)' => ['mpc', '/recap?product='.PRODUCT_GRKT],
    'data referensi (MPC)' => ['mpc', '/data/reference'],
]);

test('jumlah query daftar pengguna tidak bergantung jumlah akun', function () {
    $admin = adminUser();
    $few = queriesFor($admin, '/admin/users');

    User::factory()->count(10)->create();
    User::factory()->count(3)->withoutAccess()->create();

    expect(queriesFor($admin, '/admin/users'))->toBe($few);
});
