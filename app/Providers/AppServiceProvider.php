<?php

namespace App\Providers;

use App\Models\User;
use App\Rules\FitsPasswordHashLimit;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Pola ULID (route key publik; ID internal tidak pernah muncul di URL).
     */
    private const ULID_PATTERN = '[0-7][0-9a-hjkmnp-tv-zA-HJKMNP-TV-Z]{25}';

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
        $this->configureDefaults();
        $this->configureSecurity();
        $this->configureRateLimiting();
        $this->configureRoutes();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Di luar production: gagal cepat untuk lazy loading (N+1), atribut hilang, dan
        // mass assignment yang tidak terdaftar.
        Model::shouldBeStrict(! app()->isProduction());

        // Kebijakan kata sandi ASVS 5.0: panjang minimal, tanpa aturan komposisi (V6.2.5),
        // boleh ≥ 64 karakter (V6.2.9), tidak terpotong oleh batas 72 byte bcrypt (V6.2.8),
        // dan dicek terhadap kata sandi yang bocor di production (V6.2.12).
        Password::defaults(function (): Password {
            $rule = Password::min(app()->isProduction() ? 12 : 8)
                ->max(64)
                ->rules([new FitsPasswordHashLimit]);

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }

    protected function configureSecurity(): void
    {
        if (app()->isProduction()) {
            // 2FA untuk MPC & Admin tidak dapat dimatikan di production.
            config(['security.enforce_two_factor' => true]);
        }

        if (config('security.force_https')) {
            URL::forceHttps();
        }
    }

    protected function configureRateLimiting(): void
    {
        // Kirim/ubah/setujui PO: cukup longgar untuk sinkron antrean offline, tetap membatasi abuse.
        RateLimiter::for('order-submit', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute(30)->by($user instanceof User ? 'user:'.$user->id : 'ip:'.$request->ip());
        });

        // API integrasi: per key id (header) + IP.
        RateLimiter::for('integration', function (Request $request) {
            return Limit::perMinute((int) config('integration.rate_limit_per_minute', 120))
                ->by((string) $request->header('X-SalesPO-Key-Id', 'none').'|'.$request->ip());
        });
    }

    protected function configureRoutes(): void
    {
        Route::pattern('order', self::ULID_PATTERN);
        Route::pattern('user', self::ULID_PATTERN);
    }
}
