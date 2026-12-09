<?php

use App\Models\CatalogItem;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    seedErp();
    $this->sales = salesUser();
    // Katalog yang baru dibangun ditahan sync_margin_seconds; majukan waktu.
    $this->travel(1)->minutes();
});

test('unduhan awal katalog hanya berisi kartu produk aktif', function () {
    CatalogItem::query()->where('key', '503-3105-180')->update(['is_active' => false]);

    $response = $this->actingAs($this->sales)
        ->getJson(route('data.catalog'))
        ->assertOk()
        ->assertJsonPath('full', true)
        ->assertJsonPath('has_more', false);

    $keys = collect($response->json('data'))->pluck('key');

    expect($keys)->toContain(PRODUCT_KEY)
        ->and($keys)->not->toContain('503-3105-180')
        ->and($response->json('next_cursor'))->toBeString();

    $product = collect($response->json('data'))->firstWhere('key', PRODUCT_KEY);

    expect($product['label'])->toBe('GRKT - 10417 (P175)')
        ->and($product['is_dc'])->toBeTrue()
        ->and($product['platform_tray'])->toBe(14)
        ->and($product['carat_ids'])->toEqualCanonicalizing([1, 3, 13, 4, 5, 6]);

    expect($response->headers->get('Cache-Control'))->toContain('private');
});

test('sinkron delta dengan kursor mengirim perubahan termasuk kartu nonaktif', function () {
    $cursor = $this->actingAs($this->sales)->getJson(route('data.catalog'))->json('next_cursor');

    CatalogItem::query()->where('key', PRODUCT_KEY_LIMITED)->update(['is_active' => false, 'updated_at' => now()]);
    $this->travel(1)->minutes();

    $response = $this->actingAs($this->sales)
        ->getJson(route('data.catalog', ['cursor' => $cursor]))
        ->assertOk()
        ->assertJsonPath('full', false)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.key', PRODUCT_KEY_LIMITED)
        ->assertJsonPath('data.0.is_active', false);

    // Tanpa perubahan baru: kosong, kursor tetap.
    $this->actingAs($this->sales)
        ->getJson(route('data.catalog', ['cursor' => $response->json('next_cursor')]))
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('next_cursor', $response->json('next_cursor'));
});

test('kursor rusak ditolak 422 agar perangkat sinkron ulang dari awal', function () {
    $this->actingAs($this->sales)
        ->getJson(route('data.catalog', ['cursor' => 'bukan-kursor']))
        ->assertUnprocessable();
});

test('data referensi memakai ETag (304 bila tidak berubah)', function () {
    $response = $this->actingAs($this->sales)
        ->getJson(route('data.reference'))
        ->assertOk();

    $etag = $response->headers->get('ETag');
    expect($etag)->not->toBeEmpty();

    $customerCodes = collect($response->json('customers'))->pluck('code');
    expect($customerCodes)->toContain('BMJ')
        ->and($customerCodes)->not->toContain('MRK');

    $this->actingAs($this->sales)
        ->getJson(route('data.reference'), ['If-None-Match' => $etag])
        ->assertStatus(304);
});

test('endpoint data offline butuh login', function () {
    $this->getJson(route('data.catalog'))->assertUnauthorized();
    $this->getJson(route('data.reference'))->assertUnauthorized();
});

test('foto produk disajikan lewat controller ber-auth, bukan folder publik', function () {
    $this->get(route('product-photos.show', 'GRKT-10417.jpg'))->assertRedirect(route('login'));

    $response = $this->actingAs($this->sales)->get(route('product-photos.show', 'GRKT-10417.jpg'));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        // Foto boleh di-cache privat (tidak tertimpa no-store dari SecurityHeaders).
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=604800')->toContain('private')->not->toContain('no-store');

    $this->actingAs($this->sales)->get(route('product-photos.show', 'tidak-ada.jpg'))->assertNotFound();
});

test('disk privat tidak memiliki route unduh/unggah langsung (storage/{path})', function () {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();

    $this->actingAs($this->sales)->get('/storage/product-photos/GRKT-10417.jpg')->assertNotFound();
});
