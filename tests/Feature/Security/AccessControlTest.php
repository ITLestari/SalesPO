<?php

use App\Models\User;
use Illuminate\Support\Facades\Vite;
use Inertia\Testing\AssertableInertia as Assert;

/*
|--------------------------------------------------------------------------
| Wajib 2FA untuk MPC & Admin
|--------------------------------------------------------------------------
*/

test('MPC & admin tanpa 2FA diarahkan ke halaman keamanan', function (string $role) {
    $user = User::factory()->{$role}()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('security.edit'));

    $this->actingAs($user)
        ->getJson(route('data.reference'))
        ->assertForbidden();
})->with(['mpc', 'admin']);

test('halaman keamanan tetap dapat dibuka (setelah konfirmasi kata sandi) untuk mengaktifkan 2FA', function () {
    $user = User::factory()->mpc()->create();

    $this->actingAs($user)
        ->get(route('security.edit'))
        ->assertRedirect(route('password.confirm'));

    $this->actingAs($user)->get(route('password.confirm'))->assertOk();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Security')
            ->where('twoFactorEnabled', false));
});

test('MPC dengan 2FA aktif dapat memakai aplikasi', function () {
    $this->actingAs(mpcUser())->get(route('dashboard'))->assertOk();
});

test('sales tidak wajib 2FA', function () {
    $this->actingAs(User::factory()->sales(SALESMAN_DIAN)->create())
        ->get(route('dashboard'))
        ->assertOk();
});

test('2FA yang belum dikonfirmasi belum dianggap aktif', function () {
    $user = User::factory()->mpc()->create([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => null,
    ]);

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('security.edit'));
});

/*
|--------------------------------------------------------------------------
| Akun nonaktif & hak akses admin
|--------------------------------------------------------------------------
*/

test('sesi akun yang dinonaktifkan langsung diakhiri', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('halaman admin hanya untuk admin', function () {
    $this->actingAs(User::factory()->sales(SALESMAN_DIAN)->create())
        ->get(route('admin.users.index'))
        ->assertForbidden();

    $this->actingAs(mpcUser())->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs(mpcUser())->get(route('admin.sync.index'))->assertForbidden();

    $this->actingAs(adminUser())
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/users/Index'));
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

test('cookie sesi production: Secure, HttpOnly, prefix __Host- (ASVS V3.3.1/V3.3.3)', function () {
    // Evaluasi ulang config/session.php seolah APP_ENV=production ($_SERVER dibaca lebih dulu oleh env()).
    $previous = $_SERVER['APP_ENV'] ?? null;
    $_SERVER['APP_ENV'] = 'production';

    try {
        $config = require config_path('session.php');
    } finally {
        if ($previous === null) {
            unset($_SERVER['APP_ENV']);
        } else {
            $_SERVER['APP_ENV'] = $previous;
        }
    }

    expect($config['secure'])->toBeTrue()
        ->and($config['http_only'])->toBeTrue()
        ->and($config['cookie'])->toStartWith('__Host-')
        ->and($config['path'])->toBe('/')
        ->and($config['domain'])->toBeNull();
});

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
