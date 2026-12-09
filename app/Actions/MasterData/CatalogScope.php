<?php

namespace App\Actions\MasterData;

/**
 * Kumpulan kartu katalog yang perlu dibangun ulang setelah sinkronisasi master.
 */
final class CatalogScope
{
    /** @var array<string, array{0: int, 1: int, 2: int}> */
    private array $keys = [];

    /** @var array<int, true> */
    private array $models = [];

    /** @var array<int, true> */
    private array $sizes = [];

    public function addKey(int $model, int $serialNo, int $varSize): void
    {
        $this->keys["$model-$serialNo-$varSize"] = [$model, $serialNo, $varSize];
    }

    public function addModel(int $model): void
    {
        $this->models[$model] = true;
    }

    public function addSize(int $size): void
    {
        $this->sizes[$size] = true;
    }

    public function isEmpty(): bool
    {
        return $this->keys === [] && $this->models === [] && $this->sizes === [];
    }

    /**
     * @return list<array{0: int, 1: int, 2: int}>
     */
    public function keys(): array
    {
        return array_values($this->keys);
    }

    /**
     * @return list<int>
     */
    public function models(): array
    {
        return array_keys($this->models);
    }

    /**
     * @return list<int>
     */
    public function sizes(): array
    {
        return array_keys($this->sizes);
    }
}
