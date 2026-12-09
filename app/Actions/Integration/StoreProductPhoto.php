<?php

namespace App\Actions\Integration;

use App\Models\CatalogItem;
use App\Support\AuditTrail;
use App\Support\ProductPhotos;
use finfo;
use GdImage;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan foto produk dari konektor ERP ke disk privat (di luar public/).
 * Gambar divalidasi (ukuran, MIME dari isi file), lalu di-encode ulang dengan GD:
 * metadata (EXIF) terbuang, isi non-gambar tersembunyi ikut hilang, dan dimensi
 * diperkecil agar ringan di jaringan seluler.
 */
final class StoreProductPhoto
{
    private const MAX_DIMENSION = 1000;

    /**
     * @return array{file: string, size: int, mime: string, sha256: string}
     */
    public function handle(string $filename, string $contents, string $keyId): array
    {
        // Aturan nama sama dengan sisi penyajian (ProductPhotoController): tanpa '..' / pemisah path.
        if (! ProductPhotos::isValidName($filename)) {
            throw ValidationException::withMessages([
                'file' => 'Nama berkas foto tidak valid.',
            ]);
        }

        $maxBytes = (int) config('salespo.photos.max_kb', 2048) * 1024;

        if ($contents === '' || strlen($contents) > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => 'Ukuran foto harus antara 1 byte dan '.config('salespo.photos.max_kb').' KB.',
            ]);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        $allowed = (array) config('salespo.photos.mimes', []);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $expectedMime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => null,
        };

        if (! is_string($mime) || ! in_array($mime, $allowed, true) || $expectedMime === null || getimagesizefromstring($contents) === false) {
            throw ValidationException::withMessages([
                'file' => 'Foto harus berupa gambar JPEG, PNG, atau WebP yang valid.',
            ]);
        }

        $stored = $this->reencode($contents, $expectedMime) ?? $contents;

        ProductPhotos::disk()->put(ProductPhotos::path($filename), $stored);

        // Ubah updated_at kartu katalog pemakai foto ini agar URL foto (ber-versi) diperbarui di perangkat.
        CatalogItem::query()->where('photo', $filename)->update(['updated_at' => now()]);

        $result = [
            'file' => $filename,
            'size' => strlen($stored),
            'mime' => $expectedMime,
            'sha256' => hash('sha256', $stored),
        ];

        AuditTrail::record('master_data.photo_stored', metadata: [...$result, 'key_id' => $keyId]);

        return $result;
    }

    private function reencode(string $contents, string $mime): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring($contents);

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['file' => 'Foto tidak dapat dibaca sebagai gambar.']);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_DIMENSION / max($width, $height));

        if ($scale < 1) {
            $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

            if ($resized instanceof GdImage) {
                $image = $resized;
            }
        }

        ob_start();

        $ok = match ($mime) {
            'image/png' => imagesavealpha($image, true) && imagepng($image, null, 6),
            'image/webp' => function_exists('imagewebp') && imagewebp($image, null, 80),
            default => imagejpeg($image, null, 82),
        };

        $output = (string) ob_get_clean();

        return $ok && $output !== '' ? $output : null;
    }
}
