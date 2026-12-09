<?php

use App\Jobs\RebuildCatalog;
use Illuminate\Queue\Middleware\WithoutOverlapping;

test('rebuild katalog berjalan satu per satu dan job yang menunggu tidak dibuang', function () {
    $middleware = (new RebuildCatalog)->middleware();

    expect($middleware)->toHaveCount(1)
        ->and($middleware[0])->toBeInstanceOf(WithoutOverlapping::class)
        ->and($middleware[0]->key)->toBe('catalog-rebuild')
        ->and($middleware[0]->releaseAfter)->toBeGreaterThan(0)
        ->and($middleware[0]->expiresAfter)->toBeGreaterThan((new RebuildCatalog)->timeout);
});

test('retry_after antrean lebih besar dari timeout job terpanjang', function (string $connection) {
    expect((int) config("queue.connections.{$connection}.retry_after"))
        ->toBeGreaterThan((new RebuildCatalog)->timeout);
})->with(['database', 'redis']);

test('kegagalan permanen dibatasi jumlah exception, bukan jumlah giliran menunggu', function () {
    $job = new RebuildCatalog;

    expect($job->maxExceptions)->toBe(3)
        ->and($job->retryUntil()->getTimestamp())->toBeGreaterThan(now()->addHour()->getTimestamp());
});
