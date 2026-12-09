<?php

/*
|--------------------------------------------------------------------------
| Security headers & Content Security Policy
|--------------------------------------------------------------------------
|
| Diterapkan oleh App\Http\Middleware\SecurityHeaders. HSTS hanya dikirim
| pada request HTTPS. CSP memakai nonce per request (Vite::useCspNonce()).
|
*/

return [

    // Wajibkan 2FA untuk peran MPC & Admin. Di production selalu aktif (dipaksa AppServiceProvider).
    'enforce_two_factor' => (bool) env('SECURITY_ENFORCE_2FA', true),

    // Paksa URL https:// (aktifkan di production bila TLS diterminasi di proxy).
    'force_https' => (bool) env('SECURITY_FORCE_HTTPS', false),

    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS', true),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => (bool) env('SECURITY_HSTS_SUBDOMAINS', true),
        'preload' => (bool) env('SECURITY_HSTS_PRELOAD', false),
    ],

    'csp' => [
        'enabled' => (bool) env('SECURITY_CSP', true),
        'report_only' => (bool) env('SECURITY_CSP_REPORT_ONLY', false),
        'report_uri' => env('SECURITY_CSP_REPORT_URI'),
    ],

];
