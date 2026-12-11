<?php

use App\Actions\Orders\CreatePurchaseOrder;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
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
| Test Feature memakai SQLite in-memory (phpunit.xml) + RefreshDatabase dengan
| struktur 6 tabel yang sama persis dengan database pengguna (ADR-0007):
| tidak pernah menyentuh database MySQL pengguna maupun database ERP.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Data uji (lihat seedErp())
|--------------------------------------------------------------------------
|
| permission: 1 SalesPO/A (Admin), 2 SalesPO/M (MPC), 3 SalesPO/S (Sales), 4 Gudang/X (tanpa akses)
| user      : ADMIN (1), MPC (2), DIAN (101, Sales), JEJE (102, Sales), GUDANG (200, tanpa akses)
| customer  : BMJ (1001) & BMS (1002) milik DIAN, MRK (1010) milik JEJE; 0 = STOK
| product   : 5001 "GRKT - 10417 (P175)" & 5002 "CNTG - 2201" aktif, 5004 "GLG - 3106" nonaktif
| Semua kata sandi: "password".
|
*/

const USER_ADMIN = 1;
const USER_MPC = 2;
const SALES_DIAN = 101;
const SALES_JEJE = 102;
const USER_NO_ACCESS = 200;
const PERMISSION_SALES = 3;
const PERMISSION_NO_ACCESS = 4;
const CUSTOMER_BMJ = 1001;
const CUSTOMER_BMS = 1002;
const CUSTOMER_MRK = 1010;
const STOCK_CUSTOMER = 0;
const PRODUCT_GRKT = 5001;
const PRODUCT_CNTG = 5002;
const PRODUCT_INACTIVE = 5004;

const INTEGRATION_KEY_ID = 'erp-test';
const INTEGRATION_SECRET = 'test-secret-0123456789-abcdefghijklmnop';

/**
 * Isi 6 tabel dengan data contoh formulir kertas. Foto ditulis ke disk palsu.
 */
function seedErp(): void
{
    Storage::fake((string) config('salespo.photos.disk'));

    foreach ([
        [1, 'SalesPO', 'A'],
        [2, 'SalesPO', 'M'],
        [3, 'SalesPO', 'S'],
        [4, 'Gudang', 'X'],
    ] as [$id, $module, $type]) {
        Permission::query()->create(['ID' => $id, 'Module' => $module, 'Type' => $type]);
    }

    foreach ([
        [USER_ADMIN, 'ADMIN', 1],
        [USER_MPC, 'MPC', 2],
        [SALES_DIAN, 'DIAN', 3],
        [SALES_JEJE, 'JEJE', 3],
        [USER_NO_ACCESS, 'GUDANG', 4],
    ] as [$id, $sw, $permission]) {
        User::query()->create(['ID' => $id, 'SW' => $sw, 'Password' => 'password', 'Permission' => $permission]);
    }

    foreach ([
        [CUSTOMER_BMJ, 'BMJ', SALES_DIAN],
        [CUSTOMER_BMS, 'BMS', SALES_DIAN],
        [CUSTOMER_MRK, 'MRK', SALES_JEJE],
    ] as [$id, $description, $salesman]) {
        Customer::query()->create(['ID' => $id, 'Description' => $description, 'Salesman' => $salesman]);
    }

    foreach ([
        [PRODUCT_GRKT, 104, 17, 'GRKT - 10417 (P175)', 'Y', 14],
        [PRODUCT_CNTG, 22, 1, 'CNTG - 2201', 'Y', 12],
        [PRODUCT_INACTIVE, 31, 6, 'GLG - 3106', 'N', 9],
    ] as [$id, $model, $serialNo, $description, $active, $platform]) {
        Product::query()->create([
            'ID' => $id,
            'Model' => $model,
            'SerialNo' => $serialNo,
            'Description' => $description,
            'UploadDate' => '2026-10-01',
            'Active' => $active,
            'Platform' => $platform,
        ]);
    }
}

function salesUser(int $id = SALES_DIAN): User
{
    return User::query()->findOrFail($id);
}

function mpcUser(): User
{
    return User::query()->findOrFail(USER_MPC);
}

function adminUser(): User
{
    return User::query()->findOrFail(USER_ADMIN);
}

function noAccessUser(): User
{
    return User::query()->findOrFail(USER_NO_ACCESS);
}

/**
 * Payload form PO valid untuk salesman DIAN (produk GRKT):
 * BMJ → 6K = 2, 8K = 1 dan STOK → 17K = 3. Menjadi 2 PO (satu per baris customer), total 6.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function orderPayload(array $overrides = []): array
{
    return array_replace([
        'client_key' => (string) Str::uuid(),
        'product_id' => PRODUCT_GRKT,
        'lines' => [
            ['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 2, 8 => 1]],
            ['customer_id' => STOCK_CUSTOMER, 'qty' => [17 => 3]],
        ],
    ], $overrides);
}

/**
 * Simpan PO lewat Action (alur sama dengan endpoint).
 *
 * @param  array<string, mixed>  $overrides
 * @return Collection<int, ProductOrder>
 */
function createOrders(User $actor, array $overrides = []): Collection
{
    return app(CreatePurchaseOrder::class)->handle($actor, orderPayload($overrides))['orders'];
}

/**
 * Satu PO: BMJ (DIAN) 6K = 2, 8K = 1, produk GRKT.
 *
 * @param  array<string, mixed>  $overrides
 */
function createOrder(User $actor, array $overrides = []): ProductOrder
{
    $orders = createOrders($actor, array_replace([
        'lines' => [['customer_id' => CUSTOMER_BMJ, 'qty' => [6 => 2, 8 => 1]]],
    ], $overrides));

    return $orders->firstOrFail();
}

/**
 * Gambar JPEG polos (untuk foto produk).
 */
function fakeJpeg(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 212, 175, 55));

    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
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
