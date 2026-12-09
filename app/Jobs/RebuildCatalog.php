<?php

namespace App\Jobs;

use App\Actions\MasterData\RebuildCatalogItems;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Membangun ulang kartu katalog setelah sinkronisasi master (atau penuh bila tanpa argumen).
 *
 * Hanya satu rebuild berjalan pada satu waktu (antar worker): job lain menunggu giliran,
 * tidak dibuang, karena tiap job membawa cakupan kunci produk yang berbeda.
 * `retry_after` antrean harus lebih besar dari $timeout (lihat config/queue.php).
 */
class RebuildCatalog implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    /** Gagal permanen setelah 3 exception; menunggu giliran (release) tidak dihitung. */
    public int $maxExceptions = 3;

    /**
     * @param  list<array{0: int, 1: int, 2: int}>|null  $keys
     * @param  list<int>  $models
     * @param  list<int>  $sizes
     */
    public function __construct(
        public ?array $keys = null,
        public array $models = [],
        public array $sizes = [],
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('catalog-rebuild'))->releaseAfter(30)->expireAfter($this->timeout + 300)];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(RebuildCatalogItems $rebuild): void
    {
        $rebuild->handle($this->keys, $this->models, $this->sizes);
    }
}
