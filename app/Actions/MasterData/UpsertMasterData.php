<?php

namespace App\Actions\MasterData;

use App\Jobs\RebuildCatalog;
use App\Models\Erp\DesignSize;
use App\Models\Erp\ErpMirrorModel;
use App\Models\Erp\MasterTray3dp;
use App\Models\Erp\Product;
use App\Models\Erp\ProductCarat;
use App\Models\Erp\ProductCategory;
use App\Models\IntegrationBatch;
use App\Support\AuditTrail;
use App\Support\OrderCarats;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Menyimpan batch master data dari konektor ERP ke tabel cermin.
 *
 * - Idempoten per batch_id (kirim ulang batch yang sama = tidak ada perubahan; batch_id sama
 *   dengan isi berbeda = 409).
 * - Hanya kolom whitelist (syncColumns) yang disimpan; deteksi perubahan dengan row_hash.
 * - Hapus keras opsional lewat deleted_ids; penonaktifan normal lewat kolom Active (tombstone).
 * - Kartu katalog yang terdampak dibangun ulang oleh job RebuildCatalog.
 */
final class UpsertMasterData
{
    private const CHUNK = 500;

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<int>  $deletedIds
     * @return array{batch_id: string, entity: string, received: int, changed: int, deleted: int, replayed: bool}
     */
    public function handle(string $entity, string $batchId, array $items, array $deletedIds, string $keyId): array
    {
        $payloadHash = hash('sha256', (string) json_encode([$entity, $items, $deletedIds]));

        if ($replay = $this->replay($batchId, $entity, $payloadHash)) {
            return $replay;
        }

        $class = MasterEntities::modelFor($entity);
        $scope = new CatalogScope;

        try {
            $result = DB::transaction(function () use ($class, $entity, $batchId, $items, $deletedIds, $keyId, $payloadHash, $scope): array {
                $changed = $this->upsertRows($class, $items, $scope);
                $deleted = $this->deleteRows($class, $deletedIds, $scope);

                IntegrationBatch::query()->create([
                    'batch_id' => $batchId,
                    'key_id' => $keyId,
                    'entity' => $entity,
                    'received' => count($items),
                    'changed' => $changed + $deleted,
                    'payload_hash' => $payloadHash,
                ]);

                AuditTrail::record('master_data.synced', metadata: [
                    'entity' => $entity,
                    'batch_id' => $batchId,
                    'key_id' => $keyId,
                    'received' => count($items),
                    'changed' => $changed,
                    'deleted' => $deleted,
                ]);

                return [
                    'batch_id' => $batchId,
                    'entity' => $entity,
                    'received' => count($items),
                    'changed' => $changed,
                    'deleted' => $deleted,
                    'replayed' => false,
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Batch yang sama dikirim bersamaan: perlakukan sebagai kiriman ulang.
            if ($replay = $this->replay($batchId, $entity, $payloadHash)) {
                return $replay;
            }

            throw $exception;
        }

        if ($class === ProductCarat::class) {
            OrderCarats::forget();
        }

        if (! $scope->isEmpty()) {
            RebuildCatalog::dispatch($scope->keys(), $scope->models(), $scope->sizes());
        }

        return $result;
    }

    /**
     * @return array{batch_id: string, entity: string, received: int, changed: int, deleted: int, replayed: bool}|null
     */
    private function replay(string $batchId, string $entity, string $payloadHash): ?array
    {
        $batch = IntegrationBatch::query()->where('batch_id', $batchId)->first();

        if ($batch === null) {
            return null;
        }

        if ($batch->payload_hash !== $payloadHash || $batch->entity !== $entity) {
            throw new ConflictHttpException('batch_id sudah dipakai untuk data yang berbeda. Gunakan batch_id baru.');
        }

        return [
            'batch_id' => $batch->batch_id,
            'entity' => $batch->entity,
            'received' => $batch->received,
            'changed' => 0,
            'deleted' => 0,
            'replayed' => true,
        ];
    }

    /**
     * @param  class-string<ErpMirrorModel>  $class
     * @param  list<array<string, mixed>>  $items
     */
    private function upsertRows(string $class, array $items, CatalogScope $scope): int
    {
        $model = new $class;
        $primaryKey = $model->getKeyName();
        $columns = $class::syncColumns();
        $defaults = $class::syncDefaults();
        $updateColumns = [...array_values(array_diff($columns, [$primaryKey])), 'row_hash', 'synced_at'];
        $now = now();
        $changed = 0;

        foreach (array_chunk($items, self::CHUNK) as $chunk) {
            $rows = [];

            foreach ($chunk as $item) {
                $row = [];

                foreach ($columns as $column) {
                    $row[$column] = $item[$column] ?? $defaults[$column] ?? null;
                }

                $row['row_hash'] = sha1((string) json_encode(array_values($row)));
                $rows[(string) $row[$primaryKey]] = $row;
            }

            /** @var Collection<string, ErpMirrorModel> $existing */
            $existing = $class::query()->whereKey(array_keys($rows))->get()->keyBy(fn (ErpMirrorModel $row): string => (string) $row->getKey());

            $toWrite = [];

            foreach ($rows as $key => $row) {
                $old = $existing->get($key);

                if ($old !== null && $old->getAttribute('row_hash') === $row['row_hash']) {
                    continue;
                }

                $row['synced_at'] = $now;
                $toWrite[] = $row;

                $this->trackScope($class, $row, $scope);

                if ($old !== null) {
                    $this->trackScope($class, $old->getAttributes(), $scope);
                }
            }

            if ($toWrite !== []) {
                $class::query()->upsert($toWrite, [$primaryKey], $updateColumns);
                $changed += count($toWrite);
            }
        }

        return $changed;
    }

    /**
     * @param  class-string<ErpMirrorModel>  $class
     * @param  list<int>  $ids
     */
    private function deleteRows(string $class, array $ids, CatalogScope $scope): int
    {
        if ($ids === []) {
            return 0;
        }

        $rows = $class::query()->whereKey($ids)->get();

        foreach ($rows as $row) {
            $this->trackScope($class, $row->getAttributes(), $scope);
        }

        return (int) $class::query()->whereKey($ids)->delete();
    }

    /**
     * @param  class-string<ErpMirrorModel>  $class
     * @param  array<string, mixed>  $row
     */
    private function trackScope(string $class, array $row, CatalogScope $scope): void
    {
        match ($class) {
            Product::class, MasterTray3dp::class => $scope->addKey(
                (int) $row['Model'],
                (int) $row['SerialNo'],
                (int) ($row['VarSize'] ?? 0),
            ),
            ProductCategory::class => $scope->addModel((int) $row['ProductID']),
            DesignSize::class => $scope->addSize((int) $row['ID']),
            default => null,
        };
    }
}
