<?php

namespace App\Actions\MasterData;

use App\Models\CatalogItem;
use App\Models\Erp\DesignSize;
use App\Models\Erp\MasterTray3dp;
use App\Models\Erp\Product;
use App\Models\Erp\ProductCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Membangun read model catalog_items ("kartu produk") dari tabel cermin ERP:
 * label "{SubKategori} - {NoSeri} ({Ukuran})", foto, berat min–maks, DC, Platform (Tray),
 * Min Order, dan daftar kadar beserta varian product.ID.
 *
 * Hanya baris yang benar-benar berubah yang disimpan, sehingga updated_at aman dipakai
 * sebagai kursor sinkronisasi delta ke perangkat.
 */
final class RebuildCatalogItems
{
    private const CHUNK = 200;

    /**
     * @param  list<array{0: int, 1: int, 2: int}>|null  $keys  null + tanpa models/sizes = bangun ulang penuh
     * @param  list<int>  $models
     * @param  list<int>  $sizes
     * @return int jumlah kartu yang berubah
     */
    public function handle(?array $keys = null, array $models = [], array $sizes = []): int
    {
        $triples = ($keys === null && $models === [] && $sizes === [])
            ? $this->allKeys()
            : $this->expand($keys ?? [], $models, $sizes);

        $changed = 0;

        foreach (array_chunk($triples, self::CHUNK) as $chunk) {
            $changed += DB::transaction(fn (): int => $this->rebuildChunk($chunk));
        }

        return $changed;
    }

    /**
     * @return list<array{0: int, 1: int, 2: int}>
     */
    private function allKeys(): array
    {
        $keys = [];

        foreach (DB::table('product')->select(['Model', 'SerialNo', 'VarSize'])->distinct()->get() as $row) {
            $triple = [(int) $row->Model, (int) $row->SerialNo, (int) ($row->VarSize ?? 0)];
            $keys[implode('-', $triple)] = $triple;
        }

        foreach (DB::table('catalog_items')->select(['product_model', 'serial_no', 'var_size'])->get() as $row) {
            $triple = [(int) $row->product_model, (int) $row->serial_no, (int) $row->var_size];
            $keys[implode('-', $triple)] = $triple;
        }

        return array_values($keys);
    }

    /**
     * @param  list<array{0: int, 1: int, 2: int}>  $keys
     * @param  list<int>  $models
     * @param  list<int>  $sizes
     * @return list<array{0: int, 1: int, 2: int}>
     */
    private function expand(array $keys, array $models, array $sizes): array
    {
        $result = [];

        foreach ($keys as $triple) {
            $result[implode('-', $triple)] = $triple;
        }

        $collect = function (iterable $rows, string $model, string $serial, string $size) use (&$result): void {
            foreach ($rows as $row) {
                $triple = [(int) $row->{$model}, (int) $row->{$serial}, (int) ($row->{$size} ?? 0)];
                $result[implode('-', $triple)] = $triple;
            }
        };

        if ($models !== []) {
            $collect(DB::table('product')->whereIn('Model', $models)->select(['Model', 'SerialNo', 'VarSize'])->distinct()->get(), 'Model', 'SerialNo', 'VarSize');
            $collect(DB::table('catalog_items')->whereIn('product_model', $models)->get(['product_model', 'serial_no', 'var_size']), 'product_model', 'serial_no', 'var_size');
        }

        if ($sizes !== []) {
            $collect(
                DB::table('product')
                    ->where(fn ($query) => $query->whereIn('VarSize', $sizes)->when(in_array(0, $sizes, true), fn ($query) => $query->orWhereNull('VarSize')))
                    ->select(['Model', 'SerialNo', 'VarSize'])->distinct()->get(),
                'Model', 'SerialNo', 'VarSize',
            );
            $collect(DB::table('catalog_items')->whereIn('var_size', $sizes)->get(['product_model', 'serial_no', 'var_size']), 'product_model', 'serial_no', 'var_size');
        }

        return array_values($result);
    }

    /**
     * @param  list<array{0: int, 1: int, 2: int}>  $chunk
     */
    private function rebuildChunk(array $chunk): int
    {
        $models = array_values(array_unique(array_column($chunk, 0)));
        $serials = array_values(array_unique(array_column($chunk, 1)));
        $sizeIds = array_values(array_unique(array_column($chunk, 2)));
        $chunkKeys = array_map(fn (array $triple): string => CatalogItem::makeKey(...$triple), $chunk);

        $keyOf = fn (Product|MasterTray3dp $row): string => CatalogItem::makeKey((int) $row->Model, (int) $row->SerialNo, (int) ($row->VarSize ?? 0));

        $products = Product::query()
            ->whereIn('Model', $models)
            ->whereIn('SerialNo', $serials)
            ->where('Active', 'Y')
            ->where('Type', 'F')
            ->orderBy('ID')
            ->get(['ID', 'Description', 'Model', 'SerialNo', 'VarCarat', 'VarSize', 'VarSepuh', 'Photo', 'Weight', 'IsDC'])
            ->groupBy($keyOf);

        $trays = MasterTray3dp::query()
            ->whereIn('Model', $models)
            ->whereIn('SerialNo', $serials)
            ->orderBy('ID')
            ->get()
            ->groupBy($keyOf);

        $categories = ProductCategory::query()->whereIn('ProductID', $models)->get()->keyBy('ProductID');
        $sizes = DesignSize::query()->whereIn('ID', $sizeIds)->get()->keyBy('ID');
        $existing = CatalogItem::query()->whereIn('key', $chunkKeys)->get()->keyBy('key');

        $caratOrder = array_flip(array_map('intval', (array) config('salespo.order.carat_ids', [])));
        $noSizeCodes = (array) config('salespo.catalog.no_size_codes', ['000', '']);
        $changed = 0;

        foreach ($chunk as [$model, $serialNo, $varSize]) {
            $key = CatalogItem::makeKey($model, $serialNo, $varSize);
            /** @var Collection<int, Product> $variants */
            $variants = $products->get($key, collect());
            $category = $categories->get($model);
            $item = $existing->get($key);

            if ($variants->isEmpty() || $category === null || (int) $category->Active !== 1) {
                if ($item !== null && $item->is_active) {
                    $item->is_active = false;
                    $item->save();
                    $changed++;
                }

                continue;
            }

            $sizeCode = trim((string) $sizes->get($varSize)?->SW);
            $sizeCode = in_array($sizeCode, $noSizeCodes, true) ? null : $sizeCode;
            $label = $category->SW.' - '.$serialNo.($sizeCode !== null ? " ({$sizeCode})" : '');

            $weights = $variants->map(fn (Product $product): float => (float) $product->Weight)->filter(fn (float $weight): bool => $weight > 0);
            /** @var Collection<int, MasterTray3dp> $trayRows */
            $trayRows = $trays->get($key, collect());
            $tray = $trayRows->firstWhere('VarCarat', MasterTray3dp::ALL_CARATS) ?? $trayRows->first();
            $description = $variants->pluck('Description')->filter()->first();

            $carats = $variants
                ->groupBy(fn (Product $product): int => (int) $product->VarCarat)
                ->map(fn (Collection $group, int $caratId): array => [
                    'carat_id' => $caratId,
                    'weight' => ($max = $group->map(fn (Product $product): float => (float) $product->Weight)->max()) > 0 ? round((float) $max, 3) : null,
                    'variants' => $group->map(fn (Product $product): array => [
                        'product_id' => (int) $product->ID,
                        'sepuh_id' => $product->VarSepuh !== null ? (int) $product->VarSepuh : null,
                    ])->values()->all(),
                ])
                ->sortBy(fn (array $carat): int => $caratOrder[$carat['carat_id']] ?? 1000 + $carat['carat_id'])
                ->values()
                ->all();

            $data = [
                'product_model' => $model,
                'serial_no' => $serialNo,
                'var_size' => $varSize,
                'sub_category_code' => $category->SW,
                'size_code' => $sizeCode,
                'label' => Str::limit($label, 100, ''),
                'description' => $description !== null ? Str::limit((string) $description, 150, '') : null,
                'photo' => $variants->pluck('Photo')->filter()->first(),
                'weight_min' => $weights->isEmpty() ? null : round((float) $weights->min(), 3),
                'weight_max' => $weights->isEmpty() ? null : round((float) $weights->max(), 3),
                'is_dc' => $variants->contains(fn (Product $product): bool => $product->IsDC === 'Y'),
                'platform_tray' => $tray?->Tray,
                'min_order' => $tray?->MinimumPrintType,
                'is_packing' => (int) $category->IsPacking === 1,
                'carats' => $carats,
                'search_text' => Str::limit(mb_strtolower(implode(' ', array_filter([
                    $category->SW, (string) $serialNo, $sizeCode, $category->SW.'-'.$serialNo, $description,
                ]))), 255, ''),
                'is_active' => true,
            ];

            if ($item === null) {
                CatalogItem::query()->create(['key' => $key, ...$data]);
                $changed++;

                continue;
            }

            $item->fill($data);

            if ($item->isDirty()) {
                $item->save();
                $changed++;
            }
        }

        return $changed;
    }
}
