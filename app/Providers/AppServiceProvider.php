<?php

namespace App\Providers;

use App\Auth\PlainTextUserProvider;
use App\Models\User;
use App\Support\SchemaGuard;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * ID tabel pengguna berupa int (tidak ada kolom ULID; ADR-0007).
     */
    private const ID_PATTERN = '[1-9][0-9]{0,9}';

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
        $this->configureAuthentication();
        $this->configureSecurity();
        $this->configureRateLimiting();
        $this->configureRoutes();
        $this->configureSchemaGuard();
        $this->configureDevCommands();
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

        // Kata sandi disimpan TEKS BIASA di user.Password varchar(20) (keputusan pemilik, ADR-0007):
        // panjang minimal dari config, maksimal 20 (panjang kolom), tanpa aturan komposisi,
        // dan dicek terhadap kata sandi yang bocor di production.
        Password::defaults(function (): Password {
            $rule = Password::min((int) config('salespo.password.min', 8))
                ->max((int) config('salespo.password.max', 20));

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }

    /**
     * Provider autentikasi untuk tabel `user` (login SW + kata sandi teks biasa).
     */
    protected function configureAuthentication(): void
    {
        Auth::provider('salespo', function (Application $app, array $config): PlainTextUserProvider {
            /** @var class-string<User> $model */
            $model = $config['model'] ?? User::class;

            return new PlainTextUserProvider($app->make(Hasher::class), $model);
        });
    }

    protected function configureSecurity(): void
    {
        if (config('security.force_https')) {
            URL::forceHttps();
        }
    }

    protected function configureRateLimiting(): void
    {
        // Kirim/ubah/hapus PO: cukup longgar untuk sinkron antrean offline, tetap membatasi abuse.
        RateLimiter::for('order-submit', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute(30)->by($user instanceof User ? 'user:'.$user->ID : 'ip:'.$request->ip());
        });

        // API integrasi: per key id (header) + IP.
        RateLimiter::for('integration', function (Request $request) {
            return Limit::perMinute((int) config('integration.rate_limit_per_minute', 120))
                ->by((string) $request->header('X-SalesPO-Key-Id', 'none').'|'.$request->ip());
        });
    }

    protected function configureRoutes(): void
    {
        Route::pattern('order', self::ID_PATTERN);
        Route::pattern('user', self::ID_PATTERN);
    }

    /**
     * migrate*, db:seed, db:wipe, schema:dump hanya untuk SQLite lokal (tanpa DDL di database pengguna).
     */
    protected function configureSchemaGuard(): void
    {
        Event::listen(CommandStarting::class, [SchemaGuard::class, 'handle']);
    }

    /**
     * `composer dev` (php artisan dev): antrean memakai driver sync (ADR-0007), jadi proses
     * queue:listen bawaan framework tidak dibutuhkan.
     */
    protected function configureDevCommands(): void
    {
        if ($this->app->runningInConsole() && config('queue.default') === 'sync') {
            DevCommands::except('queue');
        }
    }
}
