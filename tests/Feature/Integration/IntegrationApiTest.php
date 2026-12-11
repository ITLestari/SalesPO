<?php

use App\Events\AuditRecorded;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductOrder;
use App\Support\Catalog;
use App\Support\ProductPhotos;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

const PING = '/api/integration/v1/ping';
const MASTER_CUSTOMER = '/api/integration/v1/master/customer';
const MASTER_PRODUCT = '/api/integration/v1/master/product';
const ORDERS = '/api/integration/v1/orders';

beforeEach(fn () => seedErp());

/*
|--------------------------------------------------------------------------
| Autentikasi HMAC
|--------------------------------------------------------------------------
*/

test('ping dengan tanda tangan valid berhasil', function () {
    integrationCall('GET', PING)
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('key_id', INTEGRATION_KEY_ID);
});

test('request tanpa header autentikasi ditolak 401', function () {
    $this->getJson(PING)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Header autentikasi integrasi tidak lengkap atau tidak valid.');
});

test('tanda tangan salah ditolak', function () {
    integrationCall('GET', PING, overrides: ['signature' => str_repeat('a', 64)])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Tanda tangan tidak valid.');
});

test('body yang diubah setelah ditandatangani ditolak', function () {
    $signedFor = (string) json_encode(['batch_id' => 'batch-0001', 'items' => []]);
    $tampered = (string) json_encode(['batch_id' => 'batch-0001', 'items' => [['ID' => 1]]]);

    $this->call('PUT', MASTER_CUSTOMER, [], [], [], integrationServer('PUT', MASTER_CUSTOMER, $signedFor), $tampered)
        ->assertUnauthorized();
});

test('query string ikut ditandatangani', function () {
    $server = integrationServer('GET', ORDERS.'?after_id=0');

    $this->call('GET', ORDERS.'?after_id=5', [], [], [], $server)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Tanda tangan tidak valid.');
});

test('kunci tidak dikenal ditolak', function () {
    integrationCall('GET', PING, overrides: ['key_id' => 'kunci-lain'])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Kunci integrasi tidak dikenal.');
});

test('timestamp di luar toleransi ditolak', function () {
    integrationCall('GET', PING, overrides: ['timestamp' => (string) (time() - 3600)])
        ->assertUnauthorized();
});

test('nonce yang sama tidak dapat dipakai ulang (anti-replay)', function () {
    $server = integrationServer('GET', PING);

    $this->call('GET', PING, [], [], [], $server)->assertOk();

    $this->call('GET', PING, [], [], [], $server)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Nonce sudah pernah dipakai (replay).');
});

test('integrasi dapat dimatikan lewat konfigurasi', function () {
    config(['integration.enabled' => false]);

    integrationCall('GET', PING)->assertServiceUnavailable();
});

test('IP di luar daftar izin ditolak', function () {
    config(['integration.allowed_ips' => ['10.10.10.10']]);

    integrationCall('GET', PING)->assertForbidden();
});

test('API integrasi tidak menerima sesi login web', function () {
    $this->actingAs(adminUser())->getJson(PING)->assertUnauthorized();
});

/*
|--------------------------------------------------------------------------
| Master data (push dari ERP ke tabel customer & product)
|--------------------------------------------------------------------------
*/

test('upsert master customer idempoten per batch_id', function () {
    Event::fake([AuditRecorded::class]);

    $body = [
        'batch_id' => 'customer-20261209-0001',
        'items' => [
            ['ID' => 1020, 'Description' => 'TOKO BARU', 'Salesman' => SALES_JEJE],
            ['ID' => CUSTOMER_BMJ, 'Description' => 'BMJ', 'Salesman' => SALES_DIAN], // tidak berubah
        ],
    ];

    integrationCall('PUT', MASTER_CUSTOMER, $body)
        ->assertOk()
        ->assertJsonPath('entity', 'customer')
        ->assertJsonPath('received', 2)
        ->assertJsonPath('changed', 1)
        ->assertJsonPath('deleted', 0)
        ->assertJsonPath('replayed', false);

    expect(Customer::query()->find(1020)?->Description)->toBe('TOKO BARU');

    integrationCall('PUT', MASTER_CUSTOMER, $body)
        ->assertOk()
        ->assertJsonPath('changed', 0)
        ->assertJsonPath('replayed', true);

    Event::assertDispatchedTimes(AuditRecorded::class, 1);
    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'master_data.synced'
        && $event->context['metadata']['entity'] === 'customer'
        && $event->context['metadata']['key_id'] === INTEGRATION_KEY_ID);
});

test('customer dapat dipindah ke salesman lain dan dihapus lewat deleted_ids', function () {
    integrationCall('PUT', MASTER_CUSTOMER, [
        'batch_id' => 'customer-batch-0002',
        'items' => [['ID' => CUSTOMER_BMS, 'Description' => 'BMS', 'Salesman' => SALES_JEJE]],
        'deleted_ids' => [CUSTOMER_MRK],
    ])
        ->assertOk()
        ->assertJsonPath('changed', 1)
        ->assertJsonPath('deleted', 1);

    $this->assertDatabaseHas('customer', ['ID' => CUSTOMER_BMS, 'Salesman' => SALES_JEJE]);
    $this->assertDatabaseMissing('customer', ['ID' => CUSTOMER_MRK]);

    // BMS bukan lagi customer DIAN.
    $this->actingAs(salesUser())
        ->postJson(route('orders.store'), orderPayload(['lines' => [['customer_id' => CUSTOMER_BMS, 'qty' => [6 => 1]]]]))
        ->assertUnprocessable();
});

test('upsert master product memperbarui katalog (versi berubah)', function () {
    $before = Catalog::version();

    integrationCall('PUT', MASTER_PRODUCT, [
        'batch_id' => 'product-batch-0001',
        'items' => [
            ['ID' => 5010, 'Model' => 50, 'SerialNo' => 10, 'Description' => 'KLG - 5010', 'UploadDate' => '2026-12-01', 'Active' => 'Y', 'Platform' => 3],
            ['ID' => PRODUCT_CNTG, 'Model' => 22, 'SerialNo' => 1, 'Description' => 'CNTG - 2201', 'UploadDate' => '2026-10-01', 'Active' => 'N', 'Platform' => 12],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('changed', 2);

    $this->assertDatabaseHas('product', ['ID' => 5010, 'Description' => 'KLG - 5010', 'Active' => 'Y', 'SerialNo' => 10]);
    $this->assertDatabaseHas('product', ['ID' => PRODUCT_CNTG, 'Active' => 'N']);

    expect(Catalog::version())->not->toBe($before)
        ->and(Product::query()->active()->pluck('ID')->all())->toBe([PRODUCT_GRKT, 5010]);
});

test('batch_id yang sama dengan isi berbeda ditolak 409', function () {
    $item = ['ID' => 1020, 'Description' => 'TOKO BARU', 'Salesman' => SALES_JEJE];

    integrationCall('PUT', MASTER_CUSTOMER, ['batch_id' => 'customer-batch-0003', 'items' => [$item]])->assertOk();

    integrationCall('PUT', MASTER_CUSTOMER, ['batch_id' => 'customer-batch-0003', 'items' => [[...$item, 'Description' => 'LAIN']]])
        ->assertConflict();

    expect(Customer::query()->find(1020)?->Description)->toBe('TOKO BARU');
});

test('data master divalidasi sesuai kolom tabel', function (string $uri, array $item, array $errors) {
    integrationCall('PUT', $uri, ['batch_id' => 'batch-validasi-0001', 'items' => [$item]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errors);
})->with([
    'customer tanpa salesman' => [MASTER_CUSTOMER, ['ID' => 0, 'Description' => str_repeat('x', 101)], ['items.0.ID', 'items.0.Description', 'items.0.Salesman']],
    'kolom di luar tabel' => [MASTER_CUSTOMER, ['ID' => 1, 'Description' => 'A', 'Salesman' => 1, 'Alamat' => 'x'], ['items.0']],
    'product Active lebih dari 1 huruf' => [MASTER_PRODUCT, ['ID' => 1, 'Model' => 1, 'Description' => 'A', 'Active' => 'YES'], ['items.0.Active']],
    'product tanggal salah' => [MASTER_PRODUCT, ['ID' => 1, 'Model' => 1, 'Description' => 'A', 'Active' => 'Y', 'UploadDate' => '01-12-2026'], ['items.0.UploadDate']],
]);

test('batch_id wajib dan ID dalam satu batch tidak boleh ganda', function () {
    integrationCall('PUT', MASTER_CUSTOMER, ['items' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['batch_id']);

    integrationCall('PUT', MASTER_CUSTOMER, [
        'batch_id' => 'customer-batch-0004',
        'items' => [
            ['ID' => 1020, 'Description' => 'A', 'Salesman' => SALES_JEJE],
            ['ID' => 1020, 'Description' => 'B', 'Salesman' => SALES_JEJE],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.ID']);
});

test('entitas master selain customer & product tidak tersedia', function (string $entity) {
    integrationCall('PUT', '/api/integration/v1/master/'.$entity, ['batch_id' => 'batch-xyz-0001', 'items' => []])
        ->assertNotFound();
})->with(['user', 'permission', 'productorder']);

/*
|--------------------------------------------------------------------------
| Foto produk ({product.ID}.{ext})
|--------------------------------------------------------------------------
*/

function uploadProductPhoto(string $file, string $contents): TestResponse
{
    $uri = '/api/integration/v1/master/product-photos/'.$file;
    $server = ['CONTENT_TYPE' => 'image/jpeg'] + integrationServer('PUT', $uri, $contents);

    return test()->call('PUT', $uri, [], [], [], $server, $contents);
}

test('foto produk di-encode ulang, diperkecil, dan disimpan di disk privat', function () {
    Event::fake([AuditRecorded::class]);
    $file = PRODUCT_GRKT.'.jpg';

    $response = uploadProductPhoto($file, fakeJpeg(1600, 800))
        ->assertOk()
        ->assertJsonPath('file', $file)
        ->assertJsonPath('product_id', PRODUCT_GRKT)
        ->assertJsonPath('mime', 'image/jpeg');

    $stored = (string) ProductPhotos::disk()->get(ProductPhotos::path($file));
    $size = getimagesizefromstring($stored);

    expect($size)->not->toBeFalse()
        ->and([$size[0], $size[1]])->toBe([1000, 500])
        ->and($response->json('sha256'))->toBe(hash('sha256', $stored))
        ->and(ProductPhotos::urlFor(PRODUCT_GRKT))->toStartWith('/product-photos/'.$file.'?v=');

    Event::assertDispatched(AuditRecorded::class, fn (AuditRecorded $event) => $event->event === 'master_data.photo_stored');
});

test('foto baru dengan ekstensi lain menggantikan foto lama', function () {
    uploadProductPhoto(PRODUCT_GRKT.'.jpg', fakeJpeg(10, 10))->assertOk();

    $png = imagecreatetruecolor(10, 10);
    ob_start();
    imagepng($png);
    $contents = (string) ob_get_clean();

    $uri = '/api/integration/v1/master/product-photos/'.PRODUCT_GRKT.'.PNG';
    $this->call('PUT', $uri, [], [], [], ['CONTENT_TYPE' => 'image/png'] + integrationServer('PUT', $uri, $contents), $contents)
        ->assertOk()
        ->assertJsonPath('file', PRODUCT_GRKT.'.png');

    expect(ProductPhotos::disk()->files(ProductPhotos::directory()))->toBe([ProductPhotos::path(PRODUCT_GRKT.'.png')]);
});

test('foto untuk produk yang belum ada ditolak', function () {
    uploadProductPhoto('99999.jpg', fakeJpeg(10, 10))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'Produk dengan ID 99999 belum ada. Kirim master product terlebih dahulu.']);
});

test('berkas bukan gambar ditolak walau berekstensi .jpg', function () {
    uploadProductPhoto(PRODUCT_GRKT.'.jpg', "<?php echo 'x'; ?>")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(ProductPhotos::disk()->allFiles())->toBe([]);
});

test('gambar yang isinya berbeda dari ekstensi disimpan ulang sesuai ekstensi', function () {
    uploadProductPhoto(PRODUCT_GRKT.'.png', fakeJpeg(10, 10))
        ->assertOk()
        ->assertJsonPath('mime', 'image/png');

    $stored = (string) ProductPhotos::disk()->get(ProductPhotos::path(PRODUCT_GRKT.'.png'));

    expect(getimagesizefromstring($stored)['mime'] ?? null)->toBe('image/png');
});

test('foto melebihi batas ukuran ditolak', function () {
    config(['salespo.photos.max_kb' => 1]);

    uploadProductPhoto(PRODUCT_GRKT.'.jpg', str_repeat('a', 2048))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(ProductPhotos::disk()->allFiles())->toBe([]);
});

test('nama berkas foto yang tidak aman ditolak', function (string $file) {
    uploadProductPhoto($file, fakeJpeg(10, 10))->assertNotFound();

    expect(ProductPhotos::disk()->allFiles())->toBe([]);
})->with([
    'path traversal' => ['..%2F..%2F'.PRODUCT_GRKT.'.jpg'],
    'bukan ID angka' => ['GRKT-10417.jpg'],
    'bukan ekstensi gambar' => [PRODUCT_GRKT.'.php'],
    'ekstensi ganda' => [PRODUCT_GRKT.'.php.jpg'],
]);

/*
|--------------------------------------------------------------------------
| Penarikan PO oleh konektor ERP
|--------------------------------------------------------------------------
*/

test('konektor menarik PO dengan nama kolom tabel, bertahap per after_id', function () {
    $this->freezeSecond();
    createOrders(salesUser()); // ID 1 & 2
    createOrder(mpcUser(), ['salesman_id' => SALES_JEJE, 'lines' => [['customer_id' => CUSTOMER_MRK, 'qty' => [16 => 4]]]]); // ID 3

    integrationCall('GET', ORDERS.'?limit=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('has_more', true)
        ->assertJsonPath('next_after_id', 2)
        ->assertJsonPath('data.0', [
            'ID' => 1,
            'CreateDate' => now()->format('Y-m-d H:i:s'),
            'CreateBy' => 'DIAN',
            'Product' => PRODUCT_GRKT,
            'item' => [
                'IDM' => 1, 'Salesman' => SALES_DIAN, 'Customer' => CUSTOMER_BMJ,
                'Carat6K' => 2, 'Carat8K' => 1, 'Carat16K' => 0, 'Carat17K' => 0,
            ],
        ])
        ->assertJsonPath('data.1.item.Customer', STOCK_CUSTOMER);

    integrationCall('GET', ORDERS.'?after_id=2&limit=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.CreateBy', 'MPC')
        ->assertJsonPath('data.0.item.Salesman', SALES_JEJE)
        ->assertJsonPath('has_more', false)
        ->assertJsonPath('next_after_id', 3);

    integrationCall('GET', ORDERS.'?after_id=3')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('next_after_id', 3);
});

test('konektor dapat menarik PO per tanggal order untuk rekonsiliasi', function () {
    $this->travelTo(now()->subDays(3));
    createOrder(salesUser());
    $this->travelBack();
    createOrder(salesUser());

    $day = now()->subDays(3)->toDateString();

    integrationCall('GET', ORDERS.'?from='.$day.'&to='.$day)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.ID', 1);

    integrationCall('GET', ORDERS.'?from=2026-12-31&to=2026-01-01')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');
});

test('API integrasi tidak dapat mengubah PO', function () {
    $order = createOrder(salesUser());

    integrationCall('PUT', ORDERS, ['qty' => [6 => 9]])->assertMethodNotAllowed();
    integrationCall('DELETE', ORDERS)->assertMethodNotAllowed();
    integrationCall('PUT', ORDERS.'/'.$order->ID, ['qty' => [6 => 9]])->assertNotFound();

    expect(ProductOrder::query()->count())->toBe(1);
});

test('API integrasi di-rate-limit per kunci', function () {
    config(['integration.rate_limit_per_minute' => 2]);

    integrationCall('GET', PING)->assertOk();
    integrationCall('GET', PING)->assertOk();
    integrationCall('GET', PING)->assertTooManyRequests();
});
