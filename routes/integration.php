<?php

use App\Actions\MasterData\MasterEntities;
use App\Http\Controllers\Integration\IntegrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API integrasi ERP — prefix /api/integration/v1
|--------------------------------------------------------------------------
|
| Dipanggil konektor di sisi ERP (HTTPS keluar). Tanpa sesi/cookie/CSRF;
| autentikasi HMAC (VerifyIntegrationSignature). Lihat docs/05-integration.md.
|
*/

Route::get('ping', [IntegrationController::class, 'ping'])->name('ping');

Route::put('master/product-photos/{file}', [IntegrationController::class, 'storePhoto'])
    ->where('file', '[A-Za-z0-9][A-Za-z0-9._-]{0,119}\.(jpg|jpeg|png|webp|JPG|JPEG|PNG|WEBP)')
    ->name('master.photos.store');

Route::put('master/{entity}', [IntegrationController::class, 'upsertMaster'])
    ->whereIn('entity', MasterEntities::names())
    ->name('master.upsert');

Route::get('orders/outbox', [IntegrationController::class, 'pullOutbox'])->name('outbox.index');
Route::post('orders/outbox/{event}/ack', [IntegrationController::class, 'acknowledge'])
    ->whereUlid('event')
    ->name('outbox.ack');
