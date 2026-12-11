<?php

namespace App\Support;

use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Foto produk = berkas {product.ID}.jpg|jpeg|png|webp di disk privat (tabel product tidak punya
 * kolom foto, ADR-0007). Disajikan lewat route ber-auth; URL diberi versi agar cache perangkat
 * ikut diperbarui saat foto berubah.
 */
final class ProductPhotos
{
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const INDEX_CACHE_KEY = 'salespo:product-photos';

    public static function isValidName(string $file): bool
    {
        return preg_match('/^[1-9][0-9]{0,9}\.(jpg|jpeg|png|webp)$/', $file) === 1;
    }

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('salespo.photos.disk', 'local'));
    }

    public static function directory(): string
    {
        return trim((string) config('salespo.photos.directory', 'product-photos'), '/');
    }

    public static function path(string $file): string
    {
        return self::directory().'/'.$file;
    }

    /**
     * Peta product.ID → berkas foto + versi (waktu ubah berkas). Di-cache singkat.
     *
     * @return array<int, array{file: string, version: int}>
     */
    public static function index(): array
    {
        /** @var array<int, array{file: string, version: int}> */
        return Cache::remember(self::INDEX_CACHE_KEY, (int) config('salespo.catalog.version_ttl_seconds', 300), function (): array {
            $disk = self::disk();
            $index = [];

            foreach ($disk->files(self::directory()) as $path) {
                $file = basename($path);

                if (! self::isValidName($file)) {
                    continue;
                }

                $productId = (int) pathinfo($file, PATHINFO_FILENAME);
                $version = (int) $disk->lastModified($path);

                if (! isset($index[$productId]) || $index[$productId]['version'] < $version) {
                    $index[$productId] = ['file' => $file, 'version' => $version];
                }
            }

            ksort($index);

            return $index;
        });
    }

    public static function forget(): void
    {
        Cache::forget(self::INDEX_CACHE_KEY);
    }

    public static function fileFor(int $productId): ?string
    {
        return self::index()[$productId]['file'] ?? null;
    }

    /**
     * URL relatif ber-versi, atau null bila produk belum punya foto.
     */
    public static function urlFor(int $productId): ?string
    {
        $photo = self::index()[$productId] ?? null;

        if ($photo === null) {
            return null;
        }

        return route('product-photos.show', ['photo' => $photo['file']], false)
            .'?v='.substr(sha1($photo['file'].'|'.$photo['version']), 0, 10);
    }

    /**
     * Simpan foto produk; berkas lama dengan ekstensi lain untuk produk yang sama dihapus.
     */
    public static function store(int $productId, string $extension, string $contents): string
    {
        $disk = self::disk();
        $file = $productId.'.'.$extension;

        foreach (self::EXTENSIONS as $other) {
            if ($other !== $extension) {
                $disk->delete(self::path($productId.'.'.$other));
            }
        }

        $disk->put(self::path($file), $contents);
        self::forget();

        return $file;
    }

    /**
     * Data URI untuk PDF (dompdf tanpa akses remote).
     */
    public static function dataUriFor(int $productId): ?string
    {
        $file = self::fileFor($productId);

        if ($file === null) {
            return null;
        }

        $disk = self::disk();
        $path = self::path($file);

        if (! $disk->exists($path)) {
            return null;
        }

        $contents = (string) $disk->get($path);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        if (! is_string($mime) || ! str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }
}
