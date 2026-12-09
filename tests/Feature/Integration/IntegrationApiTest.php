<?php

use App\Enums\ErpSyncStatus;
use App\Models\Erp\Employee;
use App\Models\IntegrationBatch;
use App\Models\OutboxEvent;
use App\Notifications\PurchaseOrderErpUpdated;
use App\Support\ProductPhotos;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

const PING = '/api/integration/v1/ping';
const OUTBOX = '/api/integration/v1/orders/outbox';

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
    $uri = '/api/integration/v1/master/employee';

    $this->call('PUT', $uri, [], [], [], integrationServer('PUT', $uri, $signedFor), $tampered)
        ->assertUnauthorized();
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
| Master data (push dari ERP)
|--------------------------------------------------------------------------
*/

test('upsert master employee idempoten per batch_id', function () {
    $uri = '/api/integration/v1/master/employee';
    $body = [
        'batch_id' => 'employee-20261209-0001',
        'items' => [['ID' => 201, 'SW' => 'RINA', 'Description' => 'Rina (Sales)', 'Department' => 3, 'Active' => 'Y']],
    ];

    integrationCall('PUT', $uri, $body)
        ->assertOk()
        ->assertJsonPath('received', 1)
        ->assertJsonPath('changed', 1)
        ->assertJsonPath('replayed', false);

    expect(Employee::query()->find(201)?->SW)->toBe('RINA');

    integrationCall('PUT', $uri, $body)
        ->assertOk()
        ->assertJsonPath('replayed', true);

    expect(IntegrationBatch::query()->count())->toBe(1);
});

test('batch_id yang sama dengan isi berbeda ditolak 409', function () {
    $uri = '/api/integration/v1/master/employee';
    $item = ['ID' => 201, 'SW' => 'RINA', 'Description' => 'Rina (Sales)', 'Department' => 3, 'Active' => 'Y'];

    integrationCall('PUT', $uri, ['batch_id' => 'employee-batch-0002', 'items' => [$item]])->assertOk();

    integrationCall('PUT', $uri, ['batch_id' => 'employee-batch-0002', 'items' => [[...$item, 'SW' => 'LAIN']]])
        ->assertConflict();
});

test('data master divalidasi sesuai kolom ERP', function () {
    integrationCall('PUT', '/api/integration/v1/master/employee', [
        'batch_id' => 'employee-batch-0003',
        'items' => [['ID' => 0, 'SW' => '', 'Description' => 'Tanpa kode', 'Active' => 'X']],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.ID', 'items.0.SW', 'items.0.Active']);
});

test('entitas master yang tidak dikenal tidak tersedia', function () {
    integrationCall('PUT', '/api/integration/v1/master/users', ['batch_id' => 'batch-xyz-0001', 'items' => []])
        ->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| Outbox PO posting (pull oleh konektor ERP)
|--------------------------------------------------------------------------
*/

test('konektor mengambil PO posting lalu mengonfirmasi diterima ERP', function () {
    seedErp();
    $sales = salesUser();
    $order = createPostedOrder($sales, mpcUser());
    Notification::fake();

    $pull = integrationCall('GET', OUTBOX)
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('data.0.event_type', 'purchase_order.posted')
        ->assertJsonPath('data.0.attempts', 1)
        ->assertJsonPath('data.0.payload.order.number', $order->number);

    expect($order->refresh()->erp_status)->toBe(ErpSyncStatus::Delivered);

    // Event yang sudah diambil tidak dikirim lagi sebelum batas redelivery.
    integrationCall('GET', OUTBOX)->assertJsonPath('count', 0);

    $eventId = $pull->json('data.0.event_id');

    integrationCall('POST', OUTBOX."/{$eventId}/ack", ['status' => 'accepted', 'reference' => '26120001'])
        ->assertOk()
        ->assertJsonPath('status', OutboxEvent::STATUS_ACKED)
        ->assertJsonPath('ack_status', 'accepted');

    $order->refresh();

    expect($order->erp_status)->toBe(ErpSyncStatus::Accepted)
        ->and($order->erp_reference)->toBe('26120001')
        ->and($order->erp_synced_at)->not->toBeNull();

    $this->assertDatabaseHas('audit_logs', ['event' => 'purchase_order.erp_accepted', 'auditable_id' => $order->id]);
    Notification::assertSentTo($sales, PurchaseOrderErpUpdated::class);

    // Ack ulang dengan status sama: idempoten. Status berbeda: konflik.
    integrationCall('POST', OUTBOX."/{$eventId}/ack", ['status' => 'accepted', 'reference' => '26120001'])->assertOk();
    integrationCall('POST', OUTBOX."/{$eventId}/ack", ['status' => 'rejected', 'message' => 'Terlambat'])->assertConflict();
});

test('event yang tidak di-ack dikirim ulang setelah batas redelivery (at-least-once)', function () {
    seedErp();
    createPostedOrder(salesUser(), mpcUser());

    integrationCall('GET', OUTBOX)->assertJsonPath('count', 1);

    $this->travel((int) config('integration.redelivery_seconds') + 1)->seconds();

    integrationCall('GET', OUTBOX)
        ->assertJsonPath('count', 1)
        ->assertJsonPath('data.0.attempts', 2);
});

test('penolakan ERP wajib menyertakan alasan dan tercatat di PO', function () {
    seedErp();
    $order = createPostedOrder(salesUser(), mpcUser());
    $eventId = integrationCall('GET', OUTBOX)->json('data.0.event_id');

    integrationCall('POST', OUTBOX."/{$eventId}/ack", ['status' => 'rejected'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message']);

    integrationCall('POST', OUTBOX."/{$eventId}/ack", ['status' => 'rejected', 'message' => 'Customer BMJ tidak aktif di ERP'])
        ->assertOk();

    expect($order->refresh()->erp_status)->toBe(ErpSyncStatus::Rejected)
        ->and($order->erp_message)->toBe('Customer BMJ tidak aktif di ERP');
});

test('ack untuk event yang tidak ada mengembalikan 404', function () {
    integrationCall('POST', OUTBOX.'/01JBX0000000000000000000ZZ/ack', ['status' => 'accepted'])
        ->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| Foto produk (unggah biner dari konektor)
|--------------------------------------------------------------------------
*/

function uploadProductPhoto(string $file, string $contents): TestResponse
{
    $uri = '/api/integration/v1/master/product-photos/'.$file;
    $server = ['CONTENT_TYPE' => 'image/jpeg'] + integrationServer('PUT', $uri, $contents);

    return test()->call('PUT', $uri, [], [], [], $server, $contents);
}

function fakeJpeg(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 212, 175, 55));

    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

test('foto produk di-encode ulang, diperkecil, dan disimpan di disk privat', function () {
    Storage::fake((string) config('salespo.photos.disk'));

    $response = uploadProductPhoto('GRKT-20001.jpg', fakeJpeg(1600, 800))
        ->assertOk()
        ->assertJsonPath('file', 'GRKT-20001.jpg')
        ->assertJsonPath('mime', 'image/jpeg');

    $stored = (string) ProductPhotos::disk()->get(ProductPhotos::path('GRKT-20001.jpg'));
    $size = getimagesizefromstring($stored);

    expect($size)->not->toBeFalse()
        ->and([$size[0], $size[1]])->toBe([1000, 500])
        ->and($response->json('sha256'))->toBe(hash('sha256', $stored));

    $this->assertDatabaseHas('audit_logs', ['event' => 'master_data.photo_stored']);
});

test('berkas bukan gambar ditolak walau berekstensi .jpg', function () {
    Storage::fake((string) config('salespo.photos.disk'));

    uploadProductPhoto('palsu.jpg', "<?php echo 'x'; ?>")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(ProductPhotos::disk()->allFiles())->toBe([]);
});

test('foto melebihi batas ukuran ditolak', function () {
    Storage::fake((string) config('salespo.photos.disk'));
    config(['salespo.photos.max_kb' => 1]);

    uploadProductPhoto('besar.jpg', str_repeat('a', 2048))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(ProductPhotos::disk()->allFiles())->toBe([]);
});

test('nama berkas foto yang tidak aman ditolak', function (string $file, int $status) {
    Storage::fake((string) config('salespo.photos.disk'));

    uploadProductPhoto($file, fakeJpeg(10, 10))->assertStatus($status);

    expect(ProductPhotos::disk()->allFiles())->toBe([]);
})->with([
    'path traversal' => ['..%2F..%2Fpublic.jpg', 404],
    'titik ganda' => ['foto..jpg', 422],
    'bukan ekstensi gambar' => ['shell.php', 404],
]);
