<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers untuk semua respons + Content Security Policy ber-nonce untuk dokumen HTML.
 *
 * - script-src hanya 'self' + nonce per request (inline script Blade & tag @vite memakai nonce).
 * - style-src mengizinkan inline style (dipakai komponen UI untuk posisi popover); tidak ada nonce
 *   pada style-src karena nonce membuat 'unsafe-inline' diabaikan browser.
 * - HSTS hanya dikirim lewat HTTPS.
 * - Respons dinamis (halaman, JSON, PDF) `Cache-Control: no-store` (ASVS V14.3.2) agar data PO /
 *   customer tidak tertinggal di cache HTTP browser atau proxy. Respons yang menetapkan kebijakan
 *   cache sendiri (foto produk ber-max-age) tidak diubah. Cache halaman offline dikelola service
 *   worker (Cache Storage, dihapus saat logout), bukan cache HTTP.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        // PHP sendiri menambahkan X-Powered-By (expose_php=On) di luar header bag Symfony.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        if (! $headers->hasCacheControlDirective('max-age')
            && ! $headers->hasCacheControlDirective('s-maxage')
            && ! $headers->hasCacheControlDirective('public')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        if ($request->isSecure() && config('security.hsts.enabled', true)) {
            $headers->set('Strict-Transport-Security', $this->hsts());
        }

        $isHtml = str_contains((string) $headers->get('Content-Type', 'text/html'), 'text/html');

        if ($isHtml && config('security.csp.enabled', true)) {
            $header = config('security.csp.report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $headers->set($header, $this->policy($request, $nonce));
        }

        return $response;
    }

    private function hsts(): string
    {
        $value = 'max-age='.(int) config('security.hsts.max_age', 31536000);

        if (config('security.hsts.include_subdomains', true)) {
            $value .= '; includeSubDomains';
        }

        if (config('security.hsts.preload', false)) {
            $value .= '; preload';
        }

        return $value;
    }

    private function policy(Request $request, string $nonce): string
    {
        $dev = $this->devServerOrigins();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", ...$dev['http']],
            'style-src' => ["'self'", "'unsafe-inline'", ...$dev['http']],
            'img-src' => ["'self'", 'data:', 'blob:', ...$dev['http']],
            'font-src' => ["'self'", 'data:', ...$dev['http']],
            'connect-src' => ["'self'", ...$dev['http'], ...$dev['ws']],
            'worker-src' => ["'self'"],
            'manifest-src' => ["'self'"],
            'frame-src' => ["'self'"],
            'frame-ancestors' => ["'none'"],
            'form-action' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
        ];

        $policy = [];

        foreach ($directives as $name => $values) {
            $policy[] = $name.' '.implode(' ', array_unique($values));
        }

        if ($request->isSecure()) {
            $policy[] = 'upgrade-insecure-requests';
        }

        if ($reportUri = config('security.csp.report_uri')) {
            $policy[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $policy);
    }

    /**
     * Origin Vite dev server (hanya saat `npm run dev` / file public/hot ada).
     *
     * Sintaks host-source CSP tidak mendukung alamat IPv6 (`[::1]` diabaikan browser), sehingga
     * vite.config.ts memakai `server.host: 'localhost'`. Untuk host loopback, alias localhost dan
     * 127.0.0.1 diizinkan karena Vite dapat menulis URL aset dengan alias yang berbeda dari isi
     * public/hot (mis. CSS dari node_modules). Host IPv6 lain tidak dapat dinyatakan di CSP.
     *
     * @return array{http: list<string>, ws: list<string>}
     */
    private function devServerOrigins(): array
    {
        if (! Vite::isRunningHot()) {
            return ['http' => [], 'ws' => []];
        }

        $url = trim((string) file_get_contents(Vite::hotFile()));
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return ['http' => [], 'ws' => []];
        }

        // parse_url() mengembalikan host IPv6 lengkap dengan kurung, mis. "[::1]".
        $host = strtolower(trim($parts['host'], '[]'));
        $loopback = ['localhost', '127.0.0.1', '::1'];

        if (in_array($host, $loopback, true)) {
            $hosts = ['localhost', '127.0.0.1'];
        } elseif (str_contains($host, ':')) {
            return ['http' => [], 'ws' => []];
        } else {
            $hosts = [$host];
        }
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $secure = ($parts['scheme'] ?? 'http') === 'https';

        return [
            'http' => array_map(fn (string $h): string => ($secure ? 'https://' : 'http://').$h.$port, $hosts),
            'ws' => array_map(fn (string $h): string => ($secure ? 'wss://' : 'ws://').$h.$port, $hosts),
        ];
    }
}
