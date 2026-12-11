<?php

use App\Models\User;
use App\Support\SchemaGuard;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Perintah artisan SalesPO (hanya SQLite lokal di test)
|--------------------------------------------------------------------------
*/

beforeEach(fn () => seedErp());

test('salespo:check-db memeriksa 6 tabel tanpa mengubah data', function () {
    $this->artisan('salespo:check-db')
        ->expectsOutputToContain('✓ `user`: 5 baris')
        ->expectsOutputToContain('✓ `productorderitem`: 0 baris')
        ->expectsOutputToContain('Pengguna berperan SalesPO: Sales 2, MPC 1, Admin 1.')
        ->expectsOutputToContain('Struktur database sesuai kebutuhan SalesPO.')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(5);
});

test('salespo:check-db gagal bila kolom yang dibutuhkan tidak ada', function () {
    Schema::table('productorderitem', fn ($table) => $table->dropColumn('Carat17K'));

    $this->artisan('salespo:check-db')
        ->expectsOutputToContain('tidak punya kolom: Carat17K')
        ->assertFailed();
});

test('salespo:create-user membuat akun dengan kata sandi sementara 16 karakter', function () {
    $this->artisan('salespo:create-user', ['username' => 'RINA', '--permission' => PERMISSION_SALES])
        ->expectsOutputToContain('Akun RINA (ID '.(USER_NO_ACCESS + 1).', peran Sales) dibuat.')
        ->expectsOutputToContain('Kata sandi sementara (tampil sekali)')
        ->assertSuccessful();

    $user = User::query()->where('SW', 'RINA')->firstOrFail();

    expect($user->ID)->toBe(USER_NO_ACCESS + 1)
        ->and(strlen($user->Password))->toBe(16)
        ->and($user->Permission)->toBe(PERMISSION_SALES);
});

test('salespo:create-user menolak username ganda, ID ganda, dan permission yang tidak ada', function (array $arguments) {
    $this->artisan('salespo:create-user', $arguments)->assertFailed();

    expect(User::query()->count())->toBe(5);
})->with([
    'username ganda' => [['username' => 'dian', '--permission' => PERMISSION_SALES]],
    'ID ganda' => [['username' => 'RINA', '--permission' => PERMISSION_SALES, '--id' => SALES_DIAN]],
    'permission tidak ada' => [['username' => 'RINA', '--permission' => 99]],
    'username terlalu panjang' => [['username' => 'SALESBARU123', '--permission' => PERMISSION_SALES]],
]);

test('salespo:prune-cache tidak berjalan bila cache bukan driver file', function () {
    $this->artisan('salespo:prune-cache')
        ->expectsOutputToContain('tidak ada yang dipangkas')
        ->assertSuccessful();
});

test('migrate & db:seed tetap dapat dipakai untuk SQLite lokal', function () {
    expect(fn () => SchemaGuard::assertAllowed('migrate'))->not->toThrow(RuntimeException::class)
        ->and(config('database.default'))->toBe('sqlite');
});

test('composer dev tidak menjalankan worker antrean karena antrean memakai driver sync', function () {
    $processes = array_column(DevCommands::commands(), 'name');

    expect(config('queue.default'))->toBe('sync')
        ->and($processes)->toContain('server')
        ->and($processes)->not->toContain('queue');
});
