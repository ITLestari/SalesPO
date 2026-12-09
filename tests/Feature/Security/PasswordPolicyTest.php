<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\Rules\Password;

function changePassword(User $user, string $password): TestResponse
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
    $user = User::factory()->create();

    changePassword($user, 'kuda lari di sawah pagi hari')->assertSessionHasNoErrors();

    expect(Hash::check('kuda lari di sawah pagi hari', $user->refresh()->password))->toBeTrue();
});

test('kata sandi 64 karakter diizinkan (ASVS V6.2.9)', function () {
    $user = User::factory()->create();

    changePassword($user, str_repeat('ab', 32))->assertSessionHasNoErrors();
});

test('kata sandi yang melebihi batas bcrypt ditolak, tidak dipotong diam-diam (ASVS V6.2.8)', function () {
    $user = User::factory()->create();

    // 40 karakter "é" = 80 byte (> 72 byte batas bcrypt) walau ≤ 64 karakter.
    changePassword($user, str_repeat('é', 40))->assertSessionHasErrors('password');

    changePassword($user, str_repeat('a', 65))->assertSessionHasErrors('password');

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

test('kebijakan production: minimal 12 karakter dan cek kata sandi bocor', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $rule = Password::default();

    expect($rule->appliedRules())->toMatchArray([
        'min' => 12,
        'max' => 64,
        'mixedCase' => false,
        'letters' => false,
        'numbers' => false,
        'symbols' => false,
        'uncompromised' => true,
    ]);
});

test('"Ingat saya" dibatasi 30 hari (batas mutlak sesi, ASVS V7.3.2)', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
        'remember' => 'on',
    ]);

    $cookie = collect($response->headers->getCookies())
        ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBeBetween(now()->addDays(30)->subMinute()->getTimestamp(), now()->addDays(30)->addMinute()->getTimestamp())
        ->and($cookie->isHttpOnly())->toBeTrue();
});
