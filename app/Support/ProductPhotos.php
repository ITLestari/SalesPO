<?php

namespace App\Support;

use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Lokasi & URL foto produk (disk privat, disajikan lewat route ber-auth).
 */
final class ProductPhotos
{
    public static function isValidName(string $file): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,119}$/', $file) === 1 && ! str_contains($file, '..');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('salespo.photos.disk', 'local'));
    }

    public static function path(string $file): string
    {
        return trim((string) config('salespo.photos.directory', 'product-photos'), '/').'/'.$file;
    }

    /**
     * URL relatif ber-versi agar cache perangkat (service worker) ikut diperbarui saat foto berubah.
     */
    public static function url(?string $file, int|string|null $version = null): ?string
    {
        if ($file === null || $file === '' || ! self::isValidName($file)) {
            return null;
        }

        $url = route('product-photos.show', ['photo' => $file], false);

        return $version !== null ? $url.'?v='.substr(sha1($file.'|'.$version), 0, 10) : $url;
    }

    /**
     * Data URI untuk PDF (dompdf tanpa akses remote).
     */
    public static function dataUri(?string $file): ?string
    {
        if ($file === null || ! self::isValidName($file)) {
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
