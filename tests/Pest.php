<?php

use App\Actions\Orders\ApprovePurchaseOrder;
use App\Actions\Orders\CreatePurchaseOrder;
use App\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\ErpSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Konfigurasi Pest
|--------------------------------------------------------------------------
|
| Test Feature memakai SQLite in-memory (phpunit.xml) + RefreshDatabase:
| tidak pernah menyentuh database MySQL pengguna maupun database ERP.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Data uji (lihat Database\Seeders\ErpSampleSeeder)
|--------------------------------------------------------------------------
|
| Salesman DIAN (101) memiliki customer BMJ (1001) & BMS (1002);
| salesman JEJE (102) memiliki customer MRK (1010).
| Produk "GRKT - 10417 (P175)" tersedia di kadar 6K, 8K, 8KP, 16K, 17K, 17KP.
|
*/

const SALESMAN_DIAN = 101;
const SALESMAN_JEJE = 102;
const CUSTOMER_BMJ = 1001;
const CUSTOMER_BMS = 1002;
const CUSTOMER_MRK = 1010;
const CARAT_6K = 1;
const CARAT_8K = 3;
const CARAT_17K = 5;
const CARAT_20K = 7;
const SEPUH_KUNING = 701;
const PRODUCT_KEY = '501-10417-175';
const PRODUCT_KEY_LIMITED = '501-10418-160';

const INTEGRATION_KEY_ID = 'erp-test';
const INTEGRATION_SECRET = 'test-secret-0123456789-abcdefghijklmnop';

/**
 * Isi tabel cermin ERP dengan data contoh formulir kertas + bangun katalog.
 * Foto contoh ditulis ke disk palsu, bukan ke storage proyek.
 */
function seedErp(): void
{
    Storage::fake((string) config('salespo.photos.disk'));

    test()->seed(ErpSampleSeeder::class);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function salesUser(int $employeeId = SALESMAN_DIAN, array $attributes = []): User
{
    return User::factory()->sales($employeeId)->create($attributes);
}

function mpcUser(): User
{
    return User::factory()->mpc()->withTwoFactor()->create();
}

function adminUser(): User
{
    return User::factory()->admin()->withTwoFactor()->create();
}

/**
 * Payload PO valid untuk salesman DIAN:
 * BMJ → 6K = 2, 8K = 1 (sepuh Kuning) dan STOK → 17K = 3. Total 6.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function orderPayload(array $overrides = []): array
{
    return array_replace([
        'client_key' => (string) Str::uuid(),
        'catalog_key' => PRODUCT_KEY,
        'trans_date' => today()->toDateString(),
        'require_date' => today()->addMonth()->toDateString(),
        'is_urgent' => false,
        'note' => null,
        'lines' => [
            ['customer_id' => CUSTOMER_BMJ, 'sepuh_id' => SEPUH_KUNING, 'note' => 'Kirim cepat', 'qty' => [CARAT_6K => 2, CARAT_8K => 1]],
            ['customer_id' => 0, 'sepuh_id' => null, 'note' => null, 'qty' => [CARAT_17K => 3]],
        ],
    ], $overrides);
}

/**
 * Payload ubah PO (tanpa client_key/catalog_key; salesman & produk tidak dapat diganti).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function orderUpdatePayload(int $version, array $overrides = []): array
{
    $payload = orderPayload($overrides);
    unset($payload['client_key'], $payload['catalog_key']);

    return [...$payload, 'version' => $version];
}

/**
 * Buat PO berstatus A lewat Action (alur sama dengan endpoint).
 *
 * @param  array<string, mixed>  $overrides
 */
function createOrder(User $sales, array $overrides = []): PurchaseOrder
{
    return app(CreatePurchaseOrder::class)->handle($sales, orderPayload($overrides))['order'];
}

/**
 * Buat PO lalu setujui (status P, event outbox `purchase_order.posted`).
 */
function createPostedOrder(User $sales, User $approver): PurchaseOrder
{
    $order = createOrder($sales);

    return app(ApprovePurchaseOrder::class)->handle($approver, $order, $order->version);
}

/**
 * Header server untuk request API integrasi bertanda tangan HMAC-SHA256.
 *
 * @param  array<string, string>  $overrides  timestamp / nonce / key_id / signature
 * @return array<string, string>
 */
function integrationServer(string $method, string $uri, string $content = '', array $overrides = []): array
{
    config(['integration.keys' => [INTEGRATION_KEY_ID => INTEGRATION_SECRET]]);

    $timestamp = $overrides['timestamp'] ?? (string) time();
    $nonce = $overrides['nonce'] ?? Str::random(32);
    $canonical = implode("\n", [$timestamp, $nonce, strtoupper($method), $uri, hash('sha256', $content)]);

    return [
        'HTTP_X_SALESPO_KEY_ID' => $overrides['key_id'] ?? INTEGRATION_KEY_ID,
        'HTTP_X_SALESPO_TIMESTAMP' => $timestamp,
        'HTTP_X_SALESPO_NONCE' => $nonce,
        'HTTP_X_SALESPO_SIGNATURE' => $overrides['signature'] ?? hash_hmac('sha256', $canonical, INTEGRATION_SECRET),
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
    ];
}

/**
 * Kirim request API integrasi bertanda tangan.
 *
 * @param  array<string, mixed>|null  $body
 * @param  array<string, string>  $overrides
 */
function integrationCall(string $method, string $uri, ?array $body = null, array $overrides = []): TestResponse
{
    $content = $body !== null ? (string) json_encode($body) : '';

    return test()->call($method, $uri, [], [], [], integrationServer($method, $uri, $content, $overrides), $content);
}
