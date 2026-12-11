<?php

use App\Actions\Users\UpdateUser;
use App\Events\AuditRecorded;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

/*
|--------------------------------------------------------------------------
| Pengelolaan akun tabel `user` oleh Admin
|--------------------------------------------------------------------------
*/

beforeEach(fn () => seedErp());

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function accountPayload(array $overrides = []): array
{
    return array_replace([
        'username' => 'RINA',
        'permission_id' => PERMISSION_SALES,
        'password' => 'rahasia-rina-1',
        'password_confirmation' => 'rahasia-rina-1',
    ], $overrides);
}

test('daftar pengguna untuk admin berisi peran dari permission.Type', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/Index')
            ->has('users.data', 5)
            ->where('users.data.0.username', 'ADMIN')
            ->where('users.data.0.role', 'admin')
            ->where('users.data.0.permission', '1 — SalesPO (A)')
            ->has('roles', 4)
            ->etc());

    $this->actingAs(adminUser())
        ->get(route('admin.users.index', ['role' => 'none']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.username', 'GUDANG')
            ->where('users.data.0.role', null)
            ->where('users.data.0.role_label', 'Tanpa akses'));

    $this->actingAs(adminUser())
        ->get(route('admin.users.index', ['role' => 'sales', 'q' => 'je']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.id', SALES_JEJE));
});

test('data pengguna tidak pernah mengirim kata sandi ke halaman', function () {
    User::query()->whereKey(SALES_DIAN)->update(['Password' => 'Rahasia-Dian-77']);

    $this->actingAs(adminUser())
        ->get(route('admin.users.edit', SALES_DIAN))
        ->assertOk()
        ->assertDontSee('Rahasia-Dian-77', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/Form')
            ->where('account', ['id' => SALES_DIAN, 'username' => 'DIAN', 'permission_id' => PERMISSION_SALES])
            ->where('nextId', USER_NO_ACCESS + 1)
            ->where('passwordMax', 20)
            ->has('permissions', 4));
});

test('admin membuat akun dengan ID otomatis (MAX(ID) + 1) dan kata sandi teks biasa', function () {
    Event::fake([AuditRecorded::class]);

    $this->actingAs(adminUser())
        ->post(route('admin.users.store'), accountPayload(['username' => ' RINA ']))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('user', [
        'ID' => USER_NO_ACCESS + 1,
        'SW' => 'RINA',
        'Password' => 'rahasia-rina-1',
        'Permission' => PERMISSION_SALES,
    ]);

    // Audit tanpa kata sandi.
    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'user.created'
        && $event->context['new'] === ['ID' => USER_NO_ACCESS + 1, 'SW' => 'RINA', 'Permission' => PERMISSION_SALES]
        && ! str_contains((string) json_encode($event->context), 'rahasia-rina-1'));

    // Akun baru langsung dapat login.
    $this->post(route('logout'));
    $this->post(route('login.store'), ['username' => 'rina', 'password' => 'rahasia-rina-1']);
    $this->assertAuthenticatedAs(User::query()->findOrFail(USER_NO_ACCESS + 1));
});

test('admin dapat menentukan ID akun sendiri; ID & username harus unik', function () {
    $this->actingAs(adminUser())
        ->post(route('admin.users.store'), accountPayload(['user_id' => 150]))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('user', ['ID' => 150, 'SW' => 'RINA']);

    $this->actingAs(adminUser())
        ->post(route('admin.users.store'), accountPayload(['user_id' => 150, 'username' => 'dian']))
        ->assertSessionHasErrors([
            'user_id' => 'ID pengguna sudah dipakai.',
            'username' => 'Username sudah dipakai.',
        ]);
});

test('validasi akun mengikuti kolom tabel user', function (array $overrides, string $field) {
    $this->actingAs(adminUser())
        ->post(route('admin.users.store'), accountPayload($overrides))
        ->assertSessionHasErrors($field);

    expect(User::query()->count())->toBe(5);
})->with([
    'username lebih dari 10 karakter' => [['username' => 'SALESBARU123'], 'username'],
    'username berspasi' => [['username' => 'RI NA'], 'username'],
    'username kosong' => [['username' => ''], 'username'],
    'kata sandi lebih dari 20 karakter' => [['password' => str_repeat('a', 21), 'password_confirmation' => str_repeat('a', 21)], 'password'],
    'kata sandi kurang dari 8 karakter' => [['password' => 'pendek', 'password_confirmation' => 'pendek'], 'password'],
    'konfirmasi kata sandi berbeda' => [['password_confirmation' => 'lain-lagi-123'], 'password'],
    'permission tidak ada' => [['permission_id' => 99], 'permission_id'],
    'ID tidak valid' => [['user_id' => 0], 'user_id'],
]);

test('admin mengubah hak akses tanpa mengganti kata sandi; ID & username tidak dapat diubah', function () {
    $this->actingAs(adminUser())
        ->put(route('admin.users.update', SALES_DIAN), [
            'permission_id' => PERMISSION_NO_ACCESS,
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('user', ['ID' => SALES_DIAN, 'SW' => 'DIAN', 'Password' => 'password', 'Permission' => PERMISSION_NO_ACCESS]);

    $this->actingAs(adminUser())
        ->put(route('admin.users.update', SALES_DIAN), [
            'username' => 'DIANA',
            'user_id' => 999,
            'permission_id' => PERMISSION_SALES,
        ])
        ->assertSessionHasErrors([
            'username' => 'Username tidak dapat diubah.',
            'user_id' => 'ID pengguna tidak dapat diubah.',
        ]);
});

test('admin dapat mengganti kata sandi pengguna', function () {
    Event::fake([AuditRecorded::class]);

    $this->actingAs(adminUser())
        ->put(route('admin.users.update', SALES_DIAN), [
            'permission_id' => PERMISSION_SALES,
            'password' => 'sandi-baru-dian',
            'password_confirmation' => 'sandi-baru-dian',
        ])
        ->assertSessionHasNoErrors();

    expect(User::query()->whereKey(SALES_DIAN)->value('Password'))->toBe('sandi-baru-dian');

    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'user.updated'
        && $event->context['metadata'] === ['password_changed' => true]
        && ! str_contains((string) json_encode($event->context), 'sandi-baru-dian'));

    $this->post(route('logout'));
    $this->post(route('login.store'), ['username' => 'DIAN', 'password' => 'password'])->assertSessionHasErrors('username');
    $this->post(route('login.store'), ['username' => 'DIAN', 'password' => 'sandi-baru-dian']);
    $this->assertAuthenticatedAs(salesUser());
});

test('sesi pengguna berakhir bila admin mengganti kata sandinya atau mencabut hak aksesnya', function (array $change) {
    $this->post(route('login.store'), ['username' => 'DIAN', 'password' => 'password']);
    $this->get(route('dashboard'))->assertOk();

    // Admin mengubah akun DIAN dari perangkat lain.
    app(UpdateUser::class)->handle(adminUser(), salesUser(), $change);

    // Request berikutnya membaca ulang akun dari sesi.
    auth()->forgetGuards();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
})->with([
    'kata sandi diganti' => [['permission_id' => PERMISSION_SALES, 'password' => 'sandi-baru-dian']],
    'hak akses dicabut' => [['permission_id' => PERMISSION_NO_ACCESS]],
]);

test('admin tidak dapat mencabut peran Admin akunnya sendiri', function () {
    $this->actingAs(adminUser())
        ->put(route('admin.users.update', USER_ADMIN), ['permission_id' => PERMISSION_SALES])
        ->assertSessionHasErrors(['permission_id' => 'Anda tidak dapat mencabut peran Admin akun Anda sendiri.']);

    $this->assertDatabaseHas('user', ['ID' => USER_ADMIN, 'Permission' => 1]);
});

test('pengelolaan akun hanya untuk admin', function () {
    foreach ([salesUser(), mpcUser()] as $user) {
        $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.users.store'), accountPayload())->assertForbidden();
        $this->actingAs($user)->put(route('admin.users.update', SALES_DIAN), ['permission_id' => 1])->assertForbidden();
    }

    $this->assertDatabaseHas('user', ['ID' => SALES_DIAN, 'Permission' => PERMISSION_SALES]);
    expect(User::query()->count())->toBe(5);
});
