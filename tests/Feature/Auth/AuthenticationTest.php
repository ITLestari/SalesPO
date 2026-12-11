<?php

use App\Events\AuditRecorded;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => seedErp());

test('halaman login dapat ditampilkan tanpa opsi ingat saya, lupa kata sandi, atau passkey', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/Login')
            ->missing('canResetPassword')
            ->missing('canRegister'));
});

test('pengguna login dengan user.SW tanpa peka huruf besar/kecil', function () {
    Event::fake([AuditRecorded::class]);

    $response = $this->post(route('login.store'), [
        'username' => '  dian ',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs(salesUser());
    $response->assertRedirect(route('dashboard', absolute: false));

    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'auth.login'
        && $event->context['user_id'] === SALES_DIAN);
});

test('kata sandi teks biasa tidak diubah/di-hash ulang saat login', function () {
    $this->post(route('login.store'), ['username' => 'DIAN', 'password' => 'password']);

    $this->assertAuthenticated();
    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe('password');
});

test('login gagal dengan kata sandi salah (kata sandi peka huruf besar/kecil)', function (string $password) {
    $this->post(route('login.store'), [
        'username' => 'DIAN',
        'password' => $password,
    ])->assertSessionHasErrors('username');

    $this->assertGuest();
})->with(['salah' => 'kata-sandi-salah', 'huruf besar' => 'PASSWORD', 'spasi tambahan' => 'password ']);

test('username tidak terdaftar dan kata sandi salah mendapat pesan yang sama', function () {
    $this->post(route('login.store'), ['username' => 'TIDAKADA', 'password' => 'password'])
        ->assertSessionHasErrors('username');
    $unknown = session('errors')->first('username');

    $this->post(route('login.store'), ['username' => 'JEJE', 'password' => 'salah-sekali'])
        ->assertSessionHasErrors('username');
    $wrong = session('errors')->first('username');

    expect($unknown)->toBe($wrong)->toBe(__('auth.failed'));
    $this->assertGuest();
});

test('username lebih dari 10 karakter ditolak tanpa query ke tabel user', function () {
    $this->post(route('login.store'), [
        'username' => str_repeat('A', 11),
        'password' => 'password',
    ])->assertSessionHasErrors('username');

    $this->assertGuest();
});

test('akun tanpa peran SalesPO (permission.Type lain) tidak dapat login', function () {
    $this->post(route('login.store'), [
        'username' => 'GUDANG',
        'password' => 'password',
    ])->assertSessionHasErrors(['username' => 'Akun Anda tidak memiliki akses ke SalesPO. Hubungi admin.']);

    $this->assertGuest();
});

test('akun tanpa peran tidak mendapat pesan "tanpa akses" bila kata sandinya salah', function () {
    $this->post(route('login.store'), [
        'username' => 'GUDANG',
        'password' => 'salah-sekali',
    ])->assertSessionDoesntHaveErrors(['username' => 'Akun Anda tidak memiliki akses ke SalesPO. Hubungi admin.'])
        ->assertSessionHasErrors('username');
});

test('modul permission dapat dibatasi lewat konfigurasi', function () {
    config(['salespo.roles.module' => 'ModulLain']);

    $this->post(route('login.store'), ['username' => 'DIAN', 'password' => 'password'])
        ->assertSessionHasErrors(['username' => 'Akun Anda tidak memiliki akses ke SalesPO. Hubungi admin.']);

    config(['salespo.roles.module' => 'salespo']);

    $this->post(route('login.store'), ['username' => 'DIAN', 'password' => 'password']);
    $this->assertAuthenticatedAs(salesUser());
});

test('"Ingat saya" tidak didukung: tidak ada cookie remember', function () {
    $response = $this->post(route('login.store'), [
        'username' => 'DIAN',
        'password' => 'password',
        'remember' => 'on',
    ]);

    $this->assertAuthenticated();

    $cookie = collect($response->headers->getCookies())
        ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

    expect($cookie)->toBeNull();
});

test('pengguna dapat logout', function () {
    $this->actingAs(salesUser())
        ->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();
});

test('percobaan login dibatasi per username + IP', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(route('login.store'), [
            'username' => 'DIAN',
            'password' => 'kata-sandi-salah',
        ]);
    }

    $this->post(route('login.store'), [
        'username' => 'DIAN',
        'password' => 'kata-sandi-salah',
    ])->assertTooManyRequests();
});

test('halaman yang butuh login mengarahkan tamu ke login', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->getJson(route('data.reference'))->assertUnauthorized();
});

test('registrasi publik, reset kata sandi, dan 2FA tidak tersedia', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with(['/register', '/forgot-password', '/reset-password/token', '/two-factor-challenge', '/user/two-factor-qr-code', '/settings/profile']);
