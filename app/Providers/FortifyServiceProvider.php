<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Login dengan user.SW + kata sandi teks biasa (ADR-0007). Pengguna tanpa peran SalesPO
     * (permission.Type bukan kode Sales/MPC/Admin) ditolak setelah kata sandi terbukti benar;
     * bila salah, pesannya generik agar tidak membocorkan keberadaan akun.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $username = trim((string) $request->input(Fortify::username()));
            $password = (string) $request->input('password');

            if ($username === '' || mb_strlen($username) > 10 || $password === '' || mb_strlen($password) > 255) {
                return null;
            }

            $user = User::query()->with('permissionRecord')->where('SW', $username)->first();

            // Pesan sama untuk username tidak dikenal dan kata sandi salah (mitigasi user enumeration).
            if ($user === null || ! $user->passwordMatches($password)) {
                return null;
            }

            if (! $user->hasAccess()) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'Akun Anda tidak memiliki akses ke SalesPO. Hubungi admin.',
                ]);
            }

            // Tabel user tidak punya kolom remember token: abaikan "Ingat saya" agar tidak ada
            // cookie remember yang tidak dapat dipakai (Fortify membaca nilai ini setelah callback).
            $request->merge(['remember' => false]);

            return $user;
        });

        Fortify::confirmPasswordsUsing(
            fn (User $user, ?string $password): bool => $user->passwordMatches((string) $password),
        );
    }

    /**
     * Configure Fortify views. Registrasi, reset kata sandi, 2FA, dan passkey tidak dipakai
     * (tabel user tidak punya kolomnya; ADR-0007).
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return [
                Limit::perMinute(5)->by($throttleKey),
                // Batas per IP untuk percobaan ke banyak username (credential stuffing).
                Limit::perMinute(30)->by('login-ip|'.$request->ip()),
            ];
        });
    }
}
