<?php

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\ProductOrderItem;
use App\Support\Catalog;
use App\Support\OrderCarats;
use App\Support\ProductPhotos;
use App\Support\SchemaGuard;
use Illuminate\Console\Events\CommandStarting;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

// Aplikasi di-boot (config), tanpa database.
uses(TestCase::class);

test('hanya MPC dan admin yang dapat mengelola semua PO', function (UserRole $role, bool $privileged) {
    expect($role->canManageAllOrders())->toBe($privileged);
})->with([
    'sales' => [UserRole::Sales, false],
    'mpc' => [UserRole::Mpc, true],
    'admin' => [UserRole::Admin, true],
]);

test('peran dari permission.Type tidak peka huruf besar/kecil dan spasi; kode lain = tanpa akses', function (?string $type, ?UserRole $role) {
    expect(UserRole::fromPermissionType($type))->toBe($role);
})->with([
    'S' => ['S', UserRole::Sales],
    'm kecil' => ['m', UserRole::Mpc],
    'A berspasi' => [' A ', UserRole::Admin],
    'kode lain' => ['X', null],
    'kosong' => ['', null],
    'null' => [null, null],
]);

test('modul permission diperiksa bila dikonfigurasi', function () {
    $permission = new Permission(['ID' => 9, 'Module' => 'SalesPO', 'Type' => 'S']);

    config(['salespo.roles.module' => null]);
    expect($permission->role())->toBe(UserRole::Sales);

    config(['salespo.roles.module' => 'salespo']);
    expect($permission->role())->toBe(UserRole::Sales);

    config(['salespo.roles.module' => 'Gudang']);
    expect($permission->role())->toBeNull();
});

test('kolom kadar sama dengan kolom productorderitem dan urut seperti formulir kertas', function () {
    expect(OrderCarats::ids())->toBe([6, 8, 16, 17])
        ->and(array_column(OrderCarats::all(), 'column'))->toBe(['Carat6K', 'Carat8K', 'Carat16K', 'Carat17K'])
        ->and(array_column(OrderCarats::all(), 'code'))->toBe(['6K', '8K', '16K', '17K'])
        ->and(ProductOrderItem::column(16))->toBe('Carat16K');
});

test('qty kosong (NULL) pada productorderitem dibaca 0', function () {
    $item = new ProductOrderItem(['IDM' => 1, 'Salesman' => 1, 'Customer' => 0, 'Carat6K' => 2, 'Carat8K' => 0, 'Carat16K' => 1, 'Carat17K' => null]);

    expect($item->quantities())->toBe([6 => 2, 8 => 0, 16 => 1, 17 => 0])
        ->and($item->total())->toBe(3)
        ->and($item->isStock())->toBeTrue()
        ->and($item->customerLabel())->toBe('STOK');
});

test('kursor katalog: versi + ID terakhir, menolak format lain', function () {
    $cursor = Catalog::encodeCursor('0123456789abcdef', 5002);

    expect($cursor)->toMatch('/^[A-Za-z0-9_-]+$/')
        ->and(Catalog::decodeCursor($cursor))->toBe(['0123456789abcdef', 5002])
        ->and(Catalog::decodeCursor('!!!'))->toBeNull()
        ->and(Catalog::decodeCursor(rtrim(base64_encode('XYZ|1'), '=')))->toBeNull()
        ->and(Catalog::decodeCursor(rtrim(base64_encode('0123456789abcdef|12345678901'), '=')))->toBeNull();
});

test('nama berkas foto hanya {ID produk}.jpg|jpeg|png|webp', function (string $file, bool $valid) {
    expect(ProductPhotos::isValidName($file))->toBe($valid);
})->with([
    ['5001.jpg', true],
    ['5001.webp', true],
    ['5001.JPG', false],
    ['0.jpg', false],
    ['05001.jpg', false],
    ['GRKT-10417.jpg', false],
    ['5001.php', false],
    ['5001.jpg.php', false],
    ['../5001.jpg', false],
]);

/*
|--------------------------------------------------------------------------
| SchemaGuard: tanpa DDL di database milik pengguna (ADR-0007)
|--------------------------------------------------------------------------
|
| Hanya memeriksa konfigurasi; tidak pernah terhubung ke database MySQL.
|
*/

test('migrate, db:seed, db:wipe, dan schema:dump hanya diizinkan untuk SQLite', function (string $command) {
    config(['database.connections.marketing' => ['driver' => 'mysql', 'database' => 'marketing']]);

    expect(fn () => SchemaGuard::assertAllowed($command, 'sqlite'))->not->toThrow(RuntimeException::class)
        ->and(fn () => SchemaGuard::assertAllowed($command, 'marketing'))->toThrow(RuntimeException::class, 'ADR-0007');
})->with(['migrate', 'migrate:fresh', 'migrate:rollback', 'migrate:status', 'db:seed', 'db:wipe', 'schema:dump']);

test('koneksi default MySQL ikut diblokir', function () {
    config(['database.default' => 'mysql']);

    expect(fn () => SchemaGuard::assertAllowed('migrate'))->toThrow(RuntimeException::class, 'diblokir');
});

test('perintah lain tidak dibatasi SchemaGuard', function (string $command) {
    config(['database.default' => 'mysql']);

    expect(fn () => SchemaGuard::assertAllowed($command))->not->toThrow(RuntimeException::class);
})->with(['salespo:check-db', 'salespo:create-user', 'route:list', 'queue:work', 'db:show']);

test('SchemaGuard terpasang pada event CommandStarting dan membaca opsi --database', function () {
    config(['database.connections.marketing' => ['driver' => 'mysql', 'database' => 'marketing']]);

    $definition = new InputDefinition([new InputOption('database', null, InputOption::VALUE_OPTIONAL)]);
    $toMysql = new ArrayInput(['--database' => 'marketing'], $definition);
    $toSqlite = new ArrayInput(['--database' => 'sqlite'], $definition);

    expect(fn () => event(new CommandStarting('migrate', $toMysql, new NullOutput)))->toThrow(RuntimeException::class, 'marketing')
        ->and(fn () => event(new CommandStarting('migrate', $toSqlite, new NullOutput)))->not->toThrow(RuntimeException::class);
});
