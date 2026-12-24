<?php

use App\Models\Permission;
use App\Models\ProductOrder;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => seedErp());

/*
|--------------------------------------------------------------------------
| Hak akses dari permission.Type (ADR-0007)
|--------------------------------------------------------------------------
*/

test('peran diturunkan dari permission.Type: S = Sales, M = MPC, A = Admin', function (int $id, ?string $role) {
    expect(User::query()->findOrFail($id)->role()?->value)->toBe($role);
})->with([
    'admin' => [USER_ADMIN, 'admin'],
    'mpc' => [USER_MPC, 'mpc'],
    'sales' => [SALES_DIAN, 'sales'],
    'lain' => [USER_NO_ACCESS, null],
]);

test('kode permission.Type dapat diatur lewat konfigurasi', function () {
    config(['salespo.roles.sales' => 'X']);

    expect(salesUser()->role())->toBeNull()
        ->and(noAccessUser()->role()?->value)->toBe('sales');
});

test('sesi pengguna yang hak aksesnya dicabut langsung diakhiri', function () {
    $user = salesUser();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->forceFill(['Permission' => PERMISSION_NO_ACCESS])->save();
    $user->unsetRelation('permissionRecord');

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertInertiaFlash('toast.message', 'Akun Anda tidak memiliki akses ke SalesPO. Hubungi admin.');
    $this->assertGuest();
});

test('permintaan JSON dari akun tanpa hak akses mendapat 401', function () {
    $this->actingAs(noAccessUser())
        ->getJson(route('data.reference'))
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Akun Anda tidak memiliki akses ke SalesPO. Hubungi admin.');

    $this->assertGuest();

    $this->actingAs(noAccessUser())
        ->postJson(route('orders.store'), orderPayload())
        ->assertUnauthorized();

    expect(ProductOrder::query()->count())->toBe(0);
});

test('baris permission yang dihapus mencabut akses', function () {
    $user = salesUser();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    Permission::query()->whereKey(PERMISSION_SALES)->delete();
    $user->unsetRelation('permissionRecord');

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('halaman admin hanya untuk admin', function () {
    $this->actingAs(salesUser())->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs(mpcUser())->get(route('admin.users.index'))->assertForbidden();

    $this->actingAs(adminUser())
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users/Index'));
});

test('halaman error 403 berbahasa Indonesia (di luar mode debug)', function () {
    config(['app.debug' => false]);

    $this->actingAs(salesUser())
        ->get(route('recap.index'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ErrorPage')
            ->where('status', 403)
            ->where('message', 'Anda tidak memiliki akses ke halaman ini.'));
});

/*
|--------------------------------------------------------------------------
| Security headers
|--------------------------------------------------------------------------
*/

test('security headers & CSP ber-nonce dikirim pada halaman HTML', function () {
    $response = $this->get(route('login'))->assertOk();

    $csp = (string) $response->headers->get('Content-Security-Policy');

    expect($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($response->headers->get('Cross-Origin-Opener-Policy'))->toBe('same-origin')
        ->and($response->headers->has('Strict-Transport-Security'))->toBeFalse()
        ->and($csp)->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9+\\/=]+'/")
        ->and($csp)->toContain("frame-ancestors 'none'")
        ->and($csp)->toContain("object-src 'none'")
        ->and($csp)->not->toContain("'unsafe-eval'");

    preg_match("/'nonce-([^']+)'/", $csp, $matches);
    expect($response->getContent())->toContain('nonce="'.$matches[1].'"');
});

test('CSP mode dev hanya memuat origin Vite yang sah (tanpa alamat IPv6, alias loopback diizinkan)', function (string $hot, array $expected) {
    $hotFile = storage_path('framework/testing-vite.hot');
    file_put_contents($hotFile, $hot);
    Vite::useHotFile($hotFile);

    try {
        $csp = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');
    } finally {
        @unlink($hotFile);
        Vite::useHotFile(public_path('hot'));
    }

    expect($csp)->not->toContain('[');

    foreach ($expected as $source) {
        expect($csp)->toContain($source);
    }
})->with([
    'localhost' => ['http://localhost:5173', ["style-src 'self' 'unsafe-inline' http://localhost:5173 http://127.0.0.1:5173;", "font-src 'self' data: http://localhost:5173 http://127.0.0.1:5173;", 'ws://localhost:5173 ws://127.0.0.1:5173']],
    'IPv6 loopback' => ['http://[::1]:5173', ["style-src 'self' 'unsafe-inline' http://localhost:5173 http://127.0.0.1:5173;"]],
    'host LAN' => ['http://192.168.1.10:5173', ["style-src 'self' 'unsafe-inline' http://192.168.1.10:5173;"]],
]);

test('halaman dirender di klien tanpa SSR (sama di dev & production)', function () {
    expect(config('inertia.ssr.enabled'))->toBeFalse();

    $this->get(route('login'))->assertOk()->assertDontSee('data-server-rendered', false);
});

test('server Vite dev memakai nama host agar origin-nya sah di CSP', function () {
    expect(file_get_contents(base_path('vite.config.ts')))->toContain("host: 'localhost'");
});

test('HSTS dikirim pada koneksi HTTPS', function () {
    $response = $this->get('https://localhost/login');

    expect($response->headers->get('Strict-Transport-Security'))->toStartWith('max-age=31536000');
});

test('cookie sesi bersifat HttpOnly & SameSite', function () {
    $cookie = collect($this->get(route('login'))->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

    expect($cookie)->not->toBeNull()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax');
});

/**
 * Evaluasi ulang config/session.php dengan variabel lingkungan tertentu ($_SERVER dibaca lebih
 * dulu oleh env()), lalu kembalikan nilai sebelumnya.
 *
 * @param  array<string, string>  $env
 * @return array<string, mixed>
 */
function sessionConfigFor(array $env): array
{
    $previous = [];

    foreach ($env as $key => $value) {
        $previous[$key] = $_SERVER[$key] ?? null;
        $_SERVER[$key] = $value;
    }

    try {
        return require config_path('session.php');
    } finally {
        foreach ($previous as $key => $value) {
            if ($value === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $value;
            }
        }
    }
}

test('cookie sesi production: Secure, HttpOnly, prefix __Host- (ASVS V3.3.1/V3.3.3)', function () {
    $config = sessionConfigFor(['APP_ENV' => 'production']);

    expect($config['secure'])->toBeTrue()
        ->and($config['http_only'])->toBeTrue()
        ->and($config['cookie'])->toStartWith('__Host-')
        ->and($config['path'])->toBe('/')
        ->and($config['domain'])->toBeNull();
});

test('production lewat HTTP sementara: SESSION_SECURE_COOKIE=false mematikan Secure dan prefix __Host-, HttpOnly tetap', function () {
    $config = sessionConfigFor(['APP_ENV' => 'production', 'SESSION_SECURE_COOKIE' => 'false']);

    expect($config['secure'])->toBeFalse()
        ->and($config['cookie'])->not->toStartWith('__Host-')
        ->and($config['http_only'])->toBeTrue()
        ->and($config['path'])->toBe('/')
        ->and($config['domain'])->toBeNull();
});

test('production: nilai SESSION_SECURE_COOKIE selain false tetap Secure', function (string $value) {
    $config = sessionConfigFor(['APP_ENV' => 'production', 'SESSION_SECURE_COOKIE' => $value]);

    expect($config['secure'])->toBeTrue()
        ->and($config['cookie'])->toStartWith('__Host-');
})->with(['true' => 'true', 'nol' => '0', 'kosong' => '', 'null' => 'null']);

test('respons dinamis tidak disimpan cache browser (ASVS V14.3.2)', function () {
    $responses = [
        $this->get(route('login')),
        $this->actingAs(salesUser())->get(route('dashboard')),
        $this->actingAs(salesUser())->getJson(route('data.catalog')),
    ];

    foreach ($responses as $response) {
        expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    }
});

/*
|--------------------------------------------------------------------------
| Audit log (berkas JSON harian, tanpa tabel — ADR-0007)
|--------------------------------------------------------------------------
*/

test('audit log ditulis ke channel yang dikonfigurasi, tanpa kata sandi', function () {
    // LOG_AUDIT_CHANNEL=null (phpunit.xml) dibaca env() sebagai null → channel "null",
    // bukan nama channel kosong yang membuat Laravel jatuh ke logger darurat (laravel.log).
    expect(config('logging.audit_channel'))->toBeNull()
        ->and(config('logging.channels.audit.driver'))->toBe('daily');

    Log::shouldReceive('channel')->once()->with('null')->andReturnSelf();
    Log::shouldReceive('info')->once()->with('auth.password_changed', Mockery::on(
        fn (array $context): bool => $context['user'] === 'DIAN'
            && $context['subject_type'] === 'user'
            && ! str_contains((string) json_encode($context), 'kuda-lari-pagi'),
    ));

    $this->actingAs(salesUser())
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'kuda-lari-pagi',
            'password_confirmation' => 'kuda-lari-pagi',
        ])
        ->assertSessionHasNoErrors();
});

test('nama channel audit yang kosong tetap mencatat ke channel audit', function () {
    config(['logging.audit_channel' => ' ']);

    Log::shouldReceive('channel')->once()->with('audit')->andReturnSelf();
    Log::shouldReceive('info')->once()->with('user.updated', Mockery::type('array'));

    AuditTrail::record('user.updated', adminUser());
});
