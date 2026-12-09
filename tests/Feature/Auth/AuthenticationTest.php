<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('halaman login dapat ditampilkan', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/Login'));
});

test('pengguna login dengan username tanpa peka huruf besar/kecil', function () {
    $user = User::factory()->create(['username' => 'dian.sales']);

    $response = $this->post(route('login.store'), [
        'username' => '  Dian.Sales ',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('dashboard', absolute: false));
    expect($user->refresh()->last_login_at)->not->toBeNull();
});

test('login gagal dengan kata sandi salah', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'kata-sandi-salah',
    ])->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('login gagal untuk username yang tidak terdaftar', function () {
    $this->post(route('login.store'), [
        'username' => 'tidak.ada',
        'password' => 'password',
    ])->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('akun nonaktif tidak dapat login', function () {
    $user = User::factory()->inactive()->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ])->assertSessionHasErrors(['username' => 'Akun Anda dinonaktifkan. Hubungi admin.']);

    $this->assertGuest();
});

test('pengguna dengan 2FA diarahkan ke tantangan 2FA', function () {
    $user = User::factory()->mpc()->withTwoFactor()->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ])
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->id);

    $this->assertGuest();
});

test('pengguna dapat logout', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();
});

test('percobaan login dibatasi per username + IP', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'username' => $user->username,
            'password' => 'kata-sandi-salah',
        ]);
    }

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'kata-sandi-salah',
    ])->assertTooManyRequests();
});

test('registrasi publik tidak tersedia', function () {
    $this->get('/register')->assertNotFound();
});
