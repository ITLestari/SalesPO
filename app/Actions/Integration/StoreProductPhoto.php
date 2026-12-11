<?php

namespace App\Actions\Integration;

use App\Models\Product;
use App\Support\AuditTrail;
use App\Support\Catalog;
use App\Support\ProductPhotos;
use finfo;
use GdImage;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan foto produk dari konektor ERP ke disk privat (di luar public/) dengan nama
 * {product.ID}.{ext} (tabel product tidak punya kolom foto, ADR-0007).
 *
 * Gambar divalidasi (ukuran, MIME dari isi file), lalu di-encode ulang dengan GD: metadata
 * (EXIF) terbuang, isi non-gambar tersembunyi ikut hilang, dan dimensi diperkecil agar ringan
 * di jaringan seluler.
 */
final class StoreProductPhoto
{
    private const MAX_DIMENSION = 1000;

    /**
     * @return array{file: string, product_id: int, size: int, mime: string, sha256: string}
     */
    public function handle(string $filename, string $contents, string $keyId): array
    {
        $filename = strtolower($filename);

        if (! ProductPhotos::isValidName($filename)) {
            throw ValidationException::withMessages([
                'file' => 'Nama berkas foto harus {ID produk}.jpg|jpeg|png|webp.',
            ]);
        }

        $productId = (int) pathinfo($filename, PATHINFO_FILENAME);
        $extension = pathinfo($filename, PATHINFO_EXTENSION);

        if (! Product::query()->whereKey($productId)->exists()) {
            throw ValidationException::withMessages([
                'file' => "Produk dengan ID {$productId} belum ada. Kirim master product terlebih dahulu.",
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
        $file = ProductPhotos::store($productId, $extension, $stored);

        // URL foto ber-versi berubah → perangkat mengunduh ulang katalog.
        Catalog::forget();

        $result = [
            'file' => $file,
            'product_id' => $productId,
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
