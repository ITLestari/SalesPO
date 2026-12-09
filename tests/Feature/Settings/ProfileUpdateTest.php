<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('halaman profil dapat ditampilkan', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Profile'));
});

test('nama dan email dapat diperbarui (email disimpan huruf kecil)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Dian Lestari',
            'email' => 'Dian.Lestari@Example.com',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Dian Lestari')
        ->and($user->email)->toBe('dian.lestari@example.com');
});

test('email boleh dikosongkan', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => '',
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBeNull();
});

test('email harus unik tanpa memandang huruf besar/kecil', function () {
    User::factory()->create(['email' => 'terpakai@example.com']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'Terpakai@Example.com',
        ])
        ->assertSessionHasErrors('email')
        ->assertRedirect(route('profile.edit'));
});

test('username dan peran tidak dapat diubah dari halaman profil', function () {
    $user = User::factory()->create(['username' => 'dian.sales']);

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Dian',
            'email' => null,
            'username' => 'admin.palsu',
            'role' => 'admin',
        ])
        ->assertSessionHasNoErrors();

    $user->refresh();

    expect($user->username)->toBe('dian.sales')
        ->and($user->role->value)->toBe('sales');
});
