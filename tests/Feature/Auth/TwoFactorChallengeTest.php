<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('tantangan 2FA mengarah ke login bila belum login', function () {
    $this->get(route('two-factor.login'))->assertRedirect(route('login'));
});

test('halaman tantangan 2FA tampil setelah username & kata sandi benar', function () {
    $user = User::factory()->mpc()->withTwoFactor()->create();

    $this->post(route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ]);

    $this->get(route('two-factor.login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/TwoFactorChallenge'));
});
