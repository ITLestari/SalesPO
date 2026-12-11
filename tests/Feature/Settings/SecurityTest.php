<?php

use App\Events\AuditRecorded;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
|--------------------------------------------------------------------------
| Pengaturan keamanan akun: ganti kata sandi (teks biasa, ADR-0007)
|--------------------------------------------------------------------------
*/

beforeEach(fn () => seedErp());

function changeOwnPassword(User $user, string $password, string $current = 'password'): TestResponse
{
    return test()->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => $current,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
}

test('halaman keamanan dapat dibuka tanpa 2FA/passkey', function () {
    $this->actingAs(salesUser())
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Security')
            ->where('passwordMax', 20)
            ->has('passwordRules')
            ->missing('twoFactorEnabled')
            ->missing('canManageTwoFactor'));

    $this->actingAs(salesUser())->get('/settings')->assertRedirect('/settings/security');
});

test('kata sandi dapat diganti dan disimpan teks biasa di user.Password', function () {
    Event::fake([AuditRecorded::class]);

    changeOwnPassword(salesUser(), 'kuda-lari-pagi')
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe('kuda-lari-pagi');

    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'auth.password_changed'
        && $event->context['subject_id'] === SALES_DIAN
        && ! str_contains((string) json_encode($event->context), 'kuda-lari-pagi'));
});

test('kata sandi saat ini wajib benar', function () {
    changeOwnPassword(salesUser(), 'kuda-lari-pagi', current: 'salah-sekali')
        ->assertSessionHasErrors(['current_password' => 'Kata sandi saat ini salah.']);

    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe('password');
});

test('kata sandi baru harus berbeda dari kata sandi saat ini', function () {
    changeOwnPassword(salesUser(), 'password')
        ->assertSessionHasErrors(['password' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.']);
});

test('sesi saat ini tetap aktif setelah ganti kata sandi, sesi lain berakhir', function () {
    $this->post(route('login.store'), ['username' => 'DIAN', 'password' => 'password']);
    $this->get(route('dashboard'))->assertOk();
    $otherDevice = session()->all();

    $this->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'kuda-lari-pagi',
            'password_confirmation' => 'kuda-lari-pagi',
        ])
        ->assertSessionHasNoErrors();

    // Perangkat ini tetap login.
    auth()->forgetGuards();
    $this->get(route('dashboard'))->assertOk();
    $this->assertAuthenticatedAs(salesUser());

    // Perangkat lain masih membawa hash kata sandi lama di sesinya → logout.
    auth()->forgetGuards();
    $this->flushSession();
    $this->withSession($otherDevice)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('ganti kata sandi dibatasi rate limit', function () {
    foreach (range(1, 6) as $attempt) {
        changeOwnPassword(salesUser(), 'kuda-lari-pagi', current: 'salah-sekali');
    }

    changeOwnPassword(salesUser(), 'kuda-lari-pagi')->assertTooManyRequests();
});
