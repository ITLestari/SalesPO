<?php

/*
|--------------------------------------------------------------------------
| Trusted proxies
|--------------------------------------------------------------------------
|
| Isi bila SalesPO berada di belakang reverse proxy / load balancer / CDN
| (mis. Nginx terpisah, Cloudflare) agar IP klien (rate limit, audit log) dan
| skema HTTPS (HSTS, cookie Secure) terbaca benar. Pisahkan dengan koma,
| atau "*" untuk mempercayai proxy pemanggil langsung.
|
*/

return [
    'proxies' => env('TRUSTED_PROXIES'),
];
