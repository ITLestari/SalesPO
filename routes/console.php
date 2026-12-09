<?php

use App\Actions\MasterData\RebuildCatalogItems;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/*
|--------------------------------------------------------------------------
| Perintah SalesPO
|--------------------------------------------------------------------------
*/

Artisan::command('salespo:create-user
    {username : Username login (huruf kecil)}
    {--name= : Nama lengkap}
    {--role=admin : sales | mpc | admin}
    {--email= : Email (opsional, untuk reset kata sandi)}
    {--employee= : employee.ID ERP (wajib untuk sales)}', function (string $username) {
    $data = [
        'username' => mb_strtolower(trim($username)),
        'name' => $this->option('name') ?: $username,
        'role' => $this->option('role'),
        'email' => $this->option('email') ?: null,
        'employee_id' => $this->option('employee') !== null ? (int) $this->option('employee') : null,
    ];

    $validator = Validator::make($data, [
        'username' => ['required', 'min:3', 'max:30', 'regex:/^[a-z0-9._-]+$/', Rule::unique(User::class)],
        'name' => ['required', 'string', 'max:255'],
        'role' => ['required', Rule::enum(UserRole::class)],
        'email' => ['nullable', 'email', Rule::unique(User::class)],
        'employee_id' => [Rule::requiredIf($data['role'] === UserRole::Sales->value), 'nullable', 'integer'],
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    $password = Str::password(16);

    if (! Validator::make(['password' => $password], ['password' => [Password::default()]])->passes()) {
        $password = Str::password(20);
    }

    $user = User::query()->create([...$data, 'password' => $password, 'is_active' => true]);

    $this->info("Akun {$user->username} ({$user->role->label()}) dibuat.");
    $this->warn("Kata sandi sementara (tampil sekali): {$password}");
    $this->line('Minta pengguna mengganti kata sandi dan mengaktifkan 2FA setelah login pertama.');

    return 0;
})->purpose('Membuat akun SalesPO (mis. admin pertama di production)');

Artisan::command('salespo:rebuild-catalog', function (RebuildCatalogItems $rebuild) {
    $this->info('Membangun ulang katalog dari tabel cermin ERP...');
    $changed = $rebuild->handle();
    $this->info("Selesai. {$changed} kartu produk berubah.");
})->purpose('Membangun ulang read model katalog (catalog_items) secara penuh');

/*
|--------------------------------------------------------------------------
| Jadwal (jalankan `php artisan schedule:work` atau cron `schedule:run` tiap menit)
|--------------------------------------------------------------------------
*/

Schedule::command('model:prune')->dailyAt('02:00');
Schedule::command('auth:clear-resets')->everyFifteenMinutes();
Schedule::command('queue:prune-failed --hours=168')->daily();
