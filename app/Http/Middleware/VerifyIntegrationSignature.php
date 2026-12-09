<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi API integrasi ERP dengan HMAC-SHA256 (tanpa sesi/cookie).
 *
 * Header wajib:
 *   X-SalesPO-Key-Id     : ID kunci (rotasi: dua kunci dapat aktif bersamaan)
 *   X-SalesPO-Timestamp  : Unix time (detik), toleransi ± integration.tolerance_seconds
 *   X-SalesPO-Nonce      : 16–64 karakter [A-Za-z0-9_-], sekali pakai
 *   X-SalesPO-Signature  : hex(HMAC-SHA256(secret, canonical))
 *
 * canonical = TIMESTAMP + "\n" + NONCE + "\n" + METHOD + "\n" + REQUEST_URI (path + query apa adanya)
 *             + "\n" + hex(SHA256(body))
 */
class VerifyIntegrationSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('integration.enabled', true)) {
            return $this->reject('Integrasi ERP sedang dinonaktifkan.', 503);
        }

        $allowedIps = (array) config('integration.allowed_ips', []);

        if ($allowedIps !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowedIps)) {
            return $this->reject('Alamat IP tidak diizinkan.', 403);
        }

        $keyId = (string) $request->header('X-SalesPO-Key-Id', '');
        $timestamp = (string) $request->header('X-SalesPO-Timestamp', '');
        $nonce = (string) $request->header('X-SalesPO-Nonce', '');
        $signature = strtolower((string) $request->header('X-SalesPO-Signature', ''));

        if ($keyId === '' || $signature === '' || ! ctype_digit($timestamp) || preg_match('/^[A-Za-z0-9_-]{16,64}$/', $nonce) !== 1) {
            return $this->reject('Header autentikasi integrasi tidak lengkap atau tidak valid.');
        }

        /** @var array<string, string> $keys */
        $keys = (array) config('integration.keys', []);
        $secret = $keys[$keyId] ?? null;

        if ($secret === null) {
            return $this->reject('Kunci integrasi tidak dikenal.');
        }

        $tolerance = (int) config('integration.tolerance_seconds', 300);

        if (abs(time() - (int) $timestamp) > $tolerance) {
            return $this->reject('Timestamp di luar toleransi. Periksa jam server konektor (NTP).');
        }

        $canonical = implode("\n", [
            $timestamp,
            $nonce,
            strtoupper($request->getMethod()),
            $request->getRequestUri(),
            hash('sha256', (string) $request->getContent()),
        ]);

        if (! hash_equals(hash_hmac('sha256', $canonical, $secret), $signature)) {
            return $this->reject('Tanda tangan tidak valid.');
        }

        // Nonce sekali pakai selama jendela toleransi (anti-replay).
        if (! Cache::add("integration:nonce:{$keyId}:{$nonce}", true, now()->addSeconds($tolerance * 2))) {
            return $this->reject('Nonce sudah pernah dipakai (replay).');
        }

        $request->attributes->set('integration_key_id', $keyId);

        return $next($request);
    }

    private function reject(string $message, int $status = 401): Response
    {
        return response()->json(['message' => $message], $status);
    }
}
