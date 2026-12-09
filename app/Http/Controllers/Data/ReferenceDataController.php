<?php

namespace App\Http\Controllers\Data;

use App\Http\Controllers\Controller;
use App\Support\ReferenceData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Data referensi form order untuk disimpan di IndexedDB (dipakai offline).
 * Mendukung ETag sehingga perangkat tidak mengunduh ulang bila tidak berubah.
 */
class ReferenceDataController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = ReferenceData::for($request->user());

        $response = response()->json($data)
            ->setEtag(sha1((string) json_encode(Arr::except($data, ['generated_at']))))
            ->setPrivate();

        $response->headers->addCacheControlDirective('no-cache');
        $response->isNotModified($request);

        return $response;
    }
}
