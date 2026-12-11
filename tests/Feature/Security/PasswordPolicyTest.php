<?php

use App\Auth\PlainTextUserProvider;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\Rules\Password;

/*
|--------------------------------------------------------------------------
| Kebijakan kata sandi (user.Password varchar(20), teks biasa — ADR-0007)
|--------------------------------------------------------------------------
*/

beforeEach(fn () => seedErp());

function updatePassword(User $user, string $password): TestResponse
{
    return test()->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => $password,
            'password_confirmation' => $password,
        ]);
}

test('kata sandi tanpa aturan komposisi diterima (ASVS V6.2.5)', function () {
    updatePassword(salesUser(), 'kuda lari di sawah')->assertSessionHasNoErrors();

    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe('kuda lari di sawah');
});

test('kata sandi 20 karakter (panjang kolom user.Password) diterima', function () {
    updatePassword(salesUser(), str_repeat('ab', 10))->assertSessionHasNoErrors();

    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe(str_repeat('ab', 10));
});

test('kata sandi lebih dari 20 karakter ditolak, tidak dipotong diam-diam', function () {
    updatePassword(salesUser(), str_repeat('a', 21))->assertSessionHasErrors('password');

    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe('password');
});

test('kata sandi multibyte dihitung per karakter dan disimpan utuh', function () {
    updatePassword(salesUser(), 'sandiku-éèêë')->assertSessionHasNoErrors();

    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe('sandiku-éèêë');
});

test('kata sandi kurang dari panjang minimal ditolak', function () {
    updatePassword(salesUser(), 'pendek1')->assertSessionHasErrors('password');
});

test('kebijakan default: minimal 8, maksimal 20, tanpa aturan komposisi', function () {
    expect(Password::default()->appliedRules())->toMatchArray([
        'min' => 8,
        'max' => 20,
        'mixedCase' => false,
        'letters' => false,
        'numbers' => false,
        'symbols' => false,
        'uncompromised' => false,
    ]);
});

test('kebijakan production: cek kata sandi bocor dan panjang minimal dari konfigurasi', function () {
    $this->app->detectEnvironment(fn () => 'production');
    config(['salespo.password.min' => 10]);

    expect(Password::default()->appliedRules())->toMatchArray([
        'min' => 10,
        'max' => 20,
        'uncompromised' => true,
    ]);
});

test('provider autentikasi membandingkan teks biasa dengan waktu konstan dan tidak pernah meng-hash ulang', function () {
    $provider = Auth::createUserProvider('users');
    $user = salesUser();

    expect($provider)->toBeInstanceOf(PlainTextUserProvider::class)
        ->and($provider->retrieveByCredentials(['username' => 'dian']))->toBeInstanceOf(User::class)
        ->and($provider->retrieveByCredentials(['username' => str_repeat('A', 11)]))->toBeNull()
        ->and($provider->validateCredentials($user, ['password' => 'password']))->toBeTrue()
        ->and($provider->validateCredentials($user, ['password' => 'Password']))->toBeFalse()
        ->and($provider->validateCredentials($user, ['password' => '']))->toBeFalse()
        ->and($provider->validateCredentials($user, []))->toBeFalse()
        ->and($provider->retrieveByToken(SALES_DIAN, 'token'))->toBeNull();

    $provider->rehashPasswordIfRequired($user, ['password' => 'password'], force: true);

    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe('password');
});

test('kata sandi kosong di database tidak pernah cocok', function () {
    User::query()->whereKey(SALES_DIAN)->update(['Password' => '']);

    expect(salesUser()->passwordMatches(''))->toBeFalse();

    $this->post(route('login.store'), ['username' => 'DIAN', 'password' => ''])->assertSessionHasErrors();
    $this->assertGuest();
});
