<?php

use App\Actions\Users\CreateUser;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/*
|--------------------------------------------------------------------------
| Perintah SalesPO
|--------------------------------------------------------------------------
|
| Tidak ada perintah yang menjalankan DDL. migrate/db:seed/db:wipe hanya boleh untuk SQLite
| lokal proyek (App\Support\SchemaGuard, ADR-0007).
|
*/

Artisan::command('salespo:check-db', function () {
    $expected = [
        'user' => ['ID', 'SW', 'Password', 'Permission'],
        'permission' => ['ID', 'Module', 'Type'],
        'customer' => ['ID', 'Description', 'Salesman'],
        'product' => ['ID', 'Model', 'SerialNo', 'Description', 'UploadDate', 'Active', 'Platform'],
        'productorder' => ['ID', 'CreateDate', 'CreateBy', 'Product'],
        'productorderitem' => ['IDM', 'Salesman', 'Customer', 'Carat6K', 'Carat8K', 'Carat16K', 'Carat17K'],
    ];

    $connection = (string) config('database.default');
    $this->info("Koneksi: {$connection} (".config("database.connections.{$connection}.driver").'), database: '.DB::connection()->getDatabaseName());
    $this->line('Pemeriksaan hanya membaca struktur & jumlah baris; tidak ada data yang diubah.');

    $ok = true;

    foreach ($expected as $table => $columns) {
        if (! Schema::hasTable($table)) {
            $this->error("✗ Tabel `{$table}` tidak ditemukan.");
            $ok = false;

            continue;
        }

        $actual = Schema::getColumnListing($table);
        $missing = array_values(array_diff($columns, $actual));

        if ($missing !== []) {
            $this->error("✗ Tabel `{$table}` tidak punya kolom: ".implode(', ', $missing));
            $ok = false;

            continue;
        }

        $this->line("✓ `{$table}`: ".DB::table($table)->count().' baris');
    }

    if ($ok) {
        $counts = array_map(fn (UserRole $role): string => $role->label().' '.User::query()->withRole($role)->count(), UserRole::cases());
        $this->line('Pengguna berperan SalesPO: '.implode(', ', $counts).'.');
        $this->info('Struktur database sesuai kebutuhan SalesPO.');
    }

    return $ok ? 0 : 1;
})->purpose('Memeriksa (hanya baca) 6 tabel SalesPO di database yang dikonfigurasi');

Artisan::command('salespo:create-user
    {username : Username login (user.SW, maks 10 karakter)}
    {--permission= : permission.ID untuk peran akun (lihat tabel permission)}
    {--id= : user.ID (kosong = MAX(ID) + 1)}', function (CreateUser $action, string $username) {
    $data = [
        'user_id' => $this->option('id') !== null ? (int) $this->option('id') : null,
        'username' => trim($username),
        'permission_id' => (int) $this->option('permission'),
    ];

    $validator = Validator::make($data, [
        'user_id' => ['nullable', 'integer', 'min:1', 'max:2147483647', Rule::unique(User::class, 'ID')],
        'username' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique(User::class, 'SW')],
        'permission_id' => ['required', 'integer', Rule::exists(Permission::class, 'ID')],
    ], attributes: ['user_id' => 'ID', 'username' => 'username', 'permission_id' => 'permission']);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    // Kata sandi teks biasa maks. 20 karakter (kolom user.Password varchar(20), ADR-0007).
    $password = Str::password(16, symbols: false);
    $user = $action->handle(null, [...$data, 'password' => $password]);
    $user->load('permissionRecord');

    $this->info("Akun {$user->SW} (ID {$user->ID}, peran ".($user->role()?->label() ?? 'tanpa akses').') dibuat.');
    $this->warn("Kata sandi sementara (tampil sekali): {$password}");
    $this->line('Minta pengguna mengganti kata sandi setelah login pertama (menu Pengaturan → Keamanan).');

    return 0;
})->purpose('Membuat akun SalesPO di tabel user (mis. admin pertama)');

Artisan::command('salespo:prune-cache', function () {
    if (config('cache.default') !== 'file') {
        $this->info('Cache tidak memakai driver file; tidak ada yang dipangkas.');

        return 0;
    }

    $directory = (string) config('cache.stores.file.path');
    $deleted = 0;

    foreach (File::isDirectory($directory) ? File::allFiles($directory) : [] as $file) {
        $handle = @fopen($file->getPathname(), 'rb');

        if ($handle === false) {
            continue;
        }

        $expiresAt = (int) fread($handle, 10);
        fclose($handle);

        // Format FileStore: 10 digit pertama = waktu kedaluwarsa (Unix time).
        if ($expiresAt > 0 && $expiresAt < time() && @unlink($file->getPathname())) {
            $deleted++;
        }
    }

    $this->info("{$deleted} berkas cache kedaluwarsa dihapus.");

    return 0;
})->purpose('Menghapus berkas cache kedaluwarsa (kunci idempotensi, rate limit) pada driver file');

/*
|--------------------------------------------------------------------------
| Jadwal (opsional: `php artisan schedule:work` atau cron `schedule:run` tiap menit)
|--------------------------------------------------------------------------
*/

Schedule::command('salespo:prune-cache')->dailyAt('02:30');
