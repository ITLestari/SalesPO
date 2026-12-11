<?php

namespace App\Http\Controllers;

use App\Support\ProductPhotos;
use Illuminate\Filesystem\FilesystemAdapter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menyajikan foto produk ({product.ID}.{ext}) dari disk privat untuk pengguna yang login.
 */
class ProductPhotoController extends Controller
{
    public function __invoke(string $photo): Response
    {
        abort_unless(ProductPhotos::isValidName($photo), 404);

        $disk = ProductPhotos::disk();
        $path = ProductPhotos::path($photo);

        abort_unless($disk->exists($path), 404);

        /** @var FilesystemAdapter $disk */
        return $disk->response($path, $photo, [
            'Cache-Control' => 'private, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
