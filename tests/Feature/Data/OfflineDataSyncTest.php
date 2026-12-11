<?php

use App\Models\Customer;
use App\Models\Product;
use App\Support\Catalog;
use App\Support\ProductPhotos;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Data untuk mode offline (IndexedDB)
|--------------------------------------------------------------------------
*/

beforeEach(fn () => seedErp());

/**
 * @param  list<int>  $ids
 */
function makeActiveProducts(array $ids): void
{
    foreach ($ids as $id) {
        Product::query()->create([
            'ID' => $id, 'Model' => 1, 'SerialNo' => null, 'Description' => 'TEST - '.$id,
            'UploadDate' => null, 'Active' => 'Y', 'Platform' => null,
        ]);
    }
}

test('unduhan awal katalog hanya berisi produk aktif', function () {
    ProductPhotos::disk()->put(ProductPhotos::path(PRODUCT_GRKT.'.jpg'), fakeJpeg(10, 10));

    $response = $this->actingAs(salesUser())
        ->getJson(route('data.catalog'))
        ->assertOk()
        ->assertJsonPath('full', true)
        ->assertJsonPath('has_more', false)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', PRODUCT_GRKT)
        ->assertJsonPath('data.0.label', 'GRKT - 10417 (P175)')
        ->assertJsonPath('data.0.model', 104)
        ->assertJsonPath('data.0.serial_no', 17)
        ->assertJsonPath('data.0.platform', 14)
        ->assertJsonPath('data.0.upload_date', '2026-10-01')
        ->assertJsonPath('data.0.is_active', true)
        ->assertJsonPath('data.1.id', PRODUCT_CNTG)
        ->assertJsonPath('data.1.photo_url', null);

    $version = (string) $response->json('version');

    expect($response->json('data.0.photo_url'))->toStartWith('/product-photos/'.PRODUCT_GRKT.'.jpg?v=')
        ->and($version)->toMatch('/^[0-9a-f]{16}$/')
        ->and(Catalog::decodeCursor((string) $response->json('next_cursor')))->toBe([$version, PRODUCT_CNTG])
        ->and(collect($response->json('data'))->pluck('id'))->not->toContain(PRODUCT_INACTIVE);
});

test('katalog diunduh bertahap dengan kursor versi + ID terakhir', function () {
    makeActiveProducts(range(6001, 6012)); // total 14 produk aktif

    $first = $this->actingAs(salesUser())
        ->getJson(route('data.catalog', ['limit' => 10]))
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('has_more', true);

    $second = $this->actingAs(salesUser())
        ->getJson(route('data.catalog', ['limit' => 10, 'cursor' => $first->json('next_cursor')]))
        ->assertOk()
        ->assertJsonPath('full', false)
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.id', 6009) // halaman 1: 5001, 5002, 6001–6008
        ->assertJsonPath('has_more', false);

    // Sudah lengkap: kursor terakhir mengembalikan halaman kosong.
    $this->actingAs(salesUser())
        ->getJson(route('data.catalog', ['cursor' => $second->json('next_cursor')]))
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('next_cursor', $second->json('next_cursor'));
});

test('katalog yang berubah di tengah unduhan ditolak 422 agar perangkat mengunduh ulang', function () {
    makeActiveProducts(range(6001, 6012));

    $first = $this->actingAs(salesUser())->getJson(route('data.catalog', ['limit' => 10]))->assertOk();

    Product::query()->whereKey(PRODUCT_CNTG)->update(['Description' => 'CNTG - 2201 (baru)']);
    Catalog::forget();

    $this->actingAs(salesUser())
        ->getJson(route('data.catalog', ['limit' => 10, 'cursor' => $first->json('next_cursor')]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Katalog produk berubah. Sinkronkan ulang katalog dari awal.');
});

test('foto produk baru mengubah versi katalog', function () {
    $before = $this->actingAs(salesUser())->getJson(route('data.catalog'))->json('version');

    ProductPhotos::store(PRODUCT_CNTG, 'png', 'isi-gambar');
    Catalog::forget();

    $after = $this->actingAs(salesUser())->getJson(route('data.catalog'))->json('version');

    expect($after)->not->toBe($before);
});

test('kursor rusak ditolak 422', function (string $cursor) {
    $this->actingAs(salesUser())
        ->getJson(route('data.catalog', ['cursor' => $cursor]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Kursor sinkronisasi tidak valid. Sinkronkan ulang katalog dari awal.');
})->with([
    'bukan base64' => '!!!',
    'format lama' => rtrim(base64_encode('2026-01-01T00:00:00Z|5001'), '='),
    'ID bukan angka' => rtrim(base64_encode('0123456789abcdef|abc'), '='),
]);

test('data referensi sales hanya berisi salesman & customer miliknya', function () {
    $this->actingAs(salesUser())
        ->getJson(route('data.reference'))
        ->assertOk()
        ->assertJsonPath('user', (string) SALES_DIAN)
        ->assertJsonPath('salesmen', [['id' => SALES_DIAN, 'code' => 'DIAN', 'name' => 'DIAN']])
        ->assertJsonPath('customers', [
            ['id' => CUSTOMER_BMJ, 'code' => 'BMJ', 'name' => 'BMJ', 'salesman_id' => SALES_DIAN],
            ['id' => CUSTOMER_BMS, 'code' => 'BMS', 'name' => 'BMS', 'salesman_id' => SALES_DIAN],
        ])
        ->assertJsonPath('carats.0', ['id' => 6, 'code' => '6K', 'color' => '#0000FF', 'column' => 'Carat6K'])
        ->assertJsonPath('carats.3.column', 'Carat17K')
        ->assertJsonPath('settings', ['max_qty_per_cell' => 9999, 'max_lines' => 200, 'stock_code' => 'STOK']);
});

test('data referensi MPC berisi semua salesman berperan Sales dan semua customer', function () {
    $this->actingAs(mpcUser())
        ->getJson(route('data.reference'))
        ->assertOk()
        ->assertJsonPath('salesmen.*.code', ['DIAN', 'JEJE'])
        ->assertJsonCount(3, 'customers')
        ->assertJsonPath('customers.2.salesman_id', SALES_JEJE);
});

test('data referensi memakai ETag (304 bila tidak berubah)', function () {
    $response = $this->actingAs(salesUser())->getJson(route('data.reference'))->assertOk();
    $etag = (string) $response->headers->get('ETag');

    expect($etag)->not->toBe('')
        ->and((string) $response->headers->get('Cache-Control'))->toContain('private');

    $this->actingAs(salesUser())
        ->getJson(route('data.reference'), ['If-None-Match' => $etag])
        ->assertStatus(304);

    // Customer baru → ETag berubah.
    Customer::query()->create(['ID' => 1003, 'Description' => 'BMX', 'Salesman' => SALES_DIAN]);

    $this->actingAs(salesUser())
        ->getJson(route('data.reference'), ['If-None-Match' => $etag])
        ->assertOk()
        ->assertJsonCount(3, 'customers');
});

test('endpoint data offline butuh login', function () {
    $this->getJson(route('data.catalog'))->assertUnauthorized();
    $this->getJson(route('data.reference'))->assertUnauthorized();
});

test('foto produk disajikan lewat controller ber-auth, bukan folder publik', function () {
    $file = PRODUCT_GRKT.'.jpg';
    ProductPhotos::disk()->put(ProductPhotos::path($file), fakeJpeg(10, 10));

    $this->get(route('product-photos.show', $file))->assertRedirect(route('login'));

    $response = $this->actingAs(salesUser())->get(route('product-photos.show', $file));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        // Foto boleh di-cache privat (tidak tertimpa no-store dari SecurityHeaders).
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=604800')->toContain('private')->not->toContain('no-store');

    $this->actingAs(salesUser())->get(route('product-photos.show', PRODUCT_CNTG.'.jpg'))->assertNotFound();
    $this->actingAs(salesUser())->get('/product-photos/GRKT-10417.jpg')->assertNotFound();
    $this->actingAs(salesUser())->get('/product-photos/..%2F.env')->assertNotFound();
});

test('disk privat tidak memiliki route unduh/unggah langsung (storage/{path})', function () {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();

    $this->actingAs(salesUser())->get('/storage/product-photos/'.PRODUCT_GRKT.'.jpg')->assertNotFound();
});
