<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedErp();
    $this->admin = adminUser();
});

/** Sesi aktif pengguna di tabel sessions (driver database production). */
function storeSessionFor(User $user): void
{
    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '10.0.0.5',
        'user_agent' => 'Pest',
        'payload' => '',
        'last_activity' => time(),
    ]);
}

test('admin membuat akun sales yang tertaut salesman ERP', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.users.store'), [
            'name' => 'Rina Sales',
            'username' => 'rina.sales',
            'email' => null,
            'password' => 'KataSandiAman#2026',
            'password_confirmation' => 'KataSandiAman#2026',
            'role' => 'sales',
            'employee_id' => SALESMAN_DIAN,
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.users.index'));

    $user = User::query()->where('username', 'rina.sales')->sole();

    expect($user->role)->toBe(UserRole::Sales)
        ->and($user->employee_id)->toBe(SALESMAN_DIAN)
        ->and($user->email)->toBeNull()
        ->and(Hash::check('KataSandiAman#2026', $user->password))->toBeTrue();

    $this->assertDatabaseHas('audit_logs', ['event' => 'user.created', 'auditable_id' => $user->id]);
});

test('akun sales wajib ditautkan ke salesman ERP yang ada', function () {
    $base = [
        'name' => 'Tanpa Salesman',
        'username' => 'tanpa.salesman',
        'password' => 'KataSandiAman#2026',
        'password_confirmation' => 'KataSandiAman#2026',
        'role' => 'sales',
    ];

    $this->actingAs($this->admin)
        ->post(route('admin.users.store'), [...$base, 'employee_id' => null])
        ->assertSessionHasErrors('employee_id');

    $this->actingAs($this->admin)
        ->post(route('admin.users.store'), [...$base, 'employee_id' => 999999])
        ->assertSessionHasErrors('employee_id');
});

test('username unik, huruf kecil, dan tidak dapat diubah setelah dibuat', function () {
    $existing = User::factory()->create(['username' => 'dian.sales']);

    $this->actingAs($this->admin)
        ->post(route('admin.users.store'), [
            'name' => 'Duplikat',
            'username' => 'dian.sales',
            'password' => 'KataSandiAman#2026',
            'password_confirmation' => 'KataSandiAman#2026',
            'role' => 'mpc',
        ])
        ->assertSessionHasErrors('username');

    $this->actingAs($this->admin)
        ->put(route('admin.users.update', $existing), [
            'name' => 'Dian',
            'username' => 'ganti.username',
            'role' => 'sales',
            'employee_id' => SALESMAN_DIAN,
        ])
        ->assertSessionHasErrors('username');

    expect($existing->refresh()->username)->toBe('dian.sales');
});

test('admin dapat menonaktifkan akun dan sesinya langsung dihapus', function () {
    $user = User::factory()->sales(SALESMAN_DIAN)->create();
    storeSessionFor($user);

    $this->actingAs($this->admin)
        ->put(route('admin.users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'sales',
            'employee_id' => SALESMAN_DIAN,
            'is_active' => false,
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->is_active)->toBeFalse();
    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
});

test('admin dapat mereset 2FA pengguna yang kehilangan perangkat (semua sesinya dihapus)', function () {
    $mpc = mpcUser();
    storeSessionFor($mpc);

    $this->actingAs($this->admin)
        ->post(route('admin.users.reset-two-factor', $mpc))
        ->assertRedirect();

    $mpc->refresh();

    expect($mpc->two_factor_secret)->toBeNull()
        ->and($mpc->two_factor_confirmed_at)->toBeNull();

    $this->assertDatabaseHas('audit_logs', ['event' => 'user.two_factor_reset', 'auditable_id' => $mpc->id]);
    $this->assertDatabaseMissing('sessions', ['user_id' => $mpc->id]);
});

test('daftar pengguna untuk admin', function () {
    User::factory()->count(3)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/Index')
            ->has('users.data', 4));
});
