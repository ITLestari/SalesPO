<?php

namespace App\Actions\MasterData;

use App\Models\Customer;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Master data yang boleh dikirim konektor ERP: nama entitas = nama tabel pengguna,
 * kolom = kolom tabel tersebut (Doc/StrukturDB.md).
 */
final class MasterEntities
{
    /**
     * @var array<string, class-string<Model>>
     */
    private const MAP = [
        'customer' => Customer::class,
        'product' => Product::class,
    ];

    private const INT = ['integer', 'min:0', 'max:2147483647'];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::MAP);
    }

    /**
     * @return class-string<Model>
     */
    public static function modelFor(string $entity): string
    {
        return self::MAP[$entity] ?? throw new InvalidArgumentException("Entitas master tidak dikenal: {$entity}");
    }

    /**
     * @return list<string>
     */
    public static function columns(string $entity): array
    {
        return array_keys(self::rules($entity));
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rules(string $entity): array
    {
        return match ($entity) {
            'customer' => [
                'ID' => ['required', 'integer', 'min:1', 'max:2147483647'],
                'Description' => ['required', 'string', 'max:100'],
                'Salesman' => ['required', ...self::INT],
            ],
            'product' => [
                'ID' => ['required', 'integer', 'min:1', 'max:2147483647'],
                'Model' => ['required', ...self::INT],
                'SerialNo' => ['nullable', ...self::INT],
                'Description' => ['required', 'string', 'max:100'],
                'UploadDate' => ['nullable', 'date_format:Y-m-d'],
                'Active' => ['required', 'string', 'size:1'],
                'Platform' => ['nullable', ...self::INT],
            ],
            default => throw new InvalidArgumentException("Entitas master tidak dikenal: {$entity}"),
        };
    }
}
