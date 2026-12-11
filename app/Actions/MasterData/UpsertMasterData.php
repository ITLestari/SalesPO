<?php

namespace App\Actions\MasterData;

use App\Support\AuditTrail;
use App\Support\Catalog;
use App\Support\TransactionRetry;
use DateTimeInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Menyimpan batch master data (customer / product) dari konektor ERP ke tabel pengguna.
 *
 * - Idempoten per batch_id: kirim ulang batch yang sama = tidak ada perubahan; batch_id sama
 *   dengan isi berbeda = 409. Catatan batch disimpan di cache (tanpa tabel, ADR-0007).
 * - Hanya kolom tabel pengguna yang disimpan; baris yang isinya sama tidak ditulis ulang.
 * - Hapus permanen lewat deleted_ids. Produk sebaiknya dinonaktifkan (Active) daripada dihapus,
 *   karena productorder lama tetap merujuk product.ID.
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
        $cacheKey = 'integration:batch:'.$batchId;

        if (($replay = $this->replay($cacheKey, $batchId, $entity, $payloadHash)) !== null) {
            return $replay;
        }

        try {
            return Cache::lock($cacheKey.':lock', 120)->block(30, function () use ($entity, $batchId, $items, $deletedIds, $keyId, $payloadHash, $cacheKey): array {
                if (($replay = $this->replay($cacheKey, $batchId, $entity, $payloadHash)) !== null) {
                    return $replay;
                }

                $class = MasterEntities::modelFor($entity);
                $columns = MasterEntities::columns($entity);

                [$changed, $deleted] = DB::transaction(fn (): array => [
                    $this->upsertRows($class, $columns, $items),
                    $deletedIds === [] ? 0 : (int) $class::query()->whereKey($deletedIds)->delete(),
                ], TransactionRetry::ATTEMPTS);

                Cache::put($cacheKey, [
                    'entity' => $entity,
                    'payload_hash' => $payloadHash,
                    'received' => count($items),
                ], now()->addDays((int) config('integration.batch_retention_days', 90)));

                if ($entity === 'product' && $changed + $deleted > 0) {
                    Catalog::forget();
                }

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
        } catch (LockTimeoutException) {
            throw new ServiceUnavailableHttpException(10, 'Batch yang sama sedang diproses. Coba lagi sebentar.');
        }
    }

    /**
     * @return array{batch_id: string, entity: string, received: int, changed: int, deleted: int, replayed: bool}|null
     */
    private function replay(string $cacheKey, string $batchId, string $entity, string $payloadHash): ?array
    {
        $batch = Cache::get($cacheKey);

        if (! is_array($batch)) {
            return null;
        }

        if (($batch['payload_hash'] ?? null) !== $payloadHash || ($batch['entity'] ?? null) !== $entity) {
            throw new ConflictHttpException('batch_id sudah dipakai untuk data yang berbeda. Gunakan batch_id baru.');
        }

        return [
            'batch_id' => $batchId,
            'entity' => $entity,
            'received' => (int) ($batch['received'] ?? 0),
            'changed' => 0,
            'deleted' => 0,
            'replayed' => true,
        ];
    }

    /**
     * @param  class-string<Model>  $class
     * @param  list<string>  $columns
     * @param  list<array<string, mixed>>  $items
     */
    private function upsertRows(string $class, array $columns, array $items): int
    {
        $changed = 0;

        foreach (array_chunk($items, self::CHUNK) as $chunk) {
            $rows = [];

            foreach ($chunk as $item) {
                $row = [];

                foreach ($columns as $column) {
                    $row[$column] = $item[$column] ?? null;
                }

                $rows[(int) $row['ID']] = $row;
            }

            $existing = $class::query()->whereKey(array_keys($rows))->get()->keyBy(fn (Model $model): int => (int) $model->getKey());
            $toWrite = [];

            foreach ($rows as $id => $row) {
                $current = $existing->get($id);

                if ($current === null || ! $this->same($current, $row)) {
                    $toWrite[] = $row;
                }
            }

            if ($toWrite !== []) {
                $class::query()->upsert($toWrite, ['ID'], array_values(array_diff($columns, ['ID'])));
                $changed += count($toWrite);
            }
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function same(Model $current, array $row): bool
    {
        foreach ($row as $column => $value) {
            $existing = $current->getAttribute($column);

            if ($existing instanceof DateTimeInterface) {
                $existing = $existing->format('Y-m-d');
            }

            if (($existing === null) !== ($value === null) || (string) $existing !== (string) $value) {
                return false;
            }
        }

        return true;
    }
}
