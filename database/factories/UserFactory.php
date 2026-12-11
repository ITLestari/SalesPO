<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Akun tabel `user` (ID, SW, Password teks biasa, Permission). Baris permission yang
 * dibutuhkan dibuat otomatis (Module "SalesPO", Type sesuai peran).
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ID' => fn (): int => self::nextId(),
            'SW' => strtoupper(fake()->unique()->lexify('????????')),
            'Password' => 'password',
            'Permission' => fn (): int => self::permissionId(UserRole::Sales->permissionType()),
        ];
    }

    public function sales(): static
    {
        return $this->state(fn (array $attributes) => ['Permission' => self::permissionId(UserRole::Sales->permissionType())]);
    }

    public function mpc(): static
    {
        return $this->state(fn (array $attributes) => ['Permission' => self::permissionId(UserRole::Mpc->permissionType())]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['Permission' => self::permissionId(UserRole::Admin->permissionType())]);
    }

    /**
     * Akun dengan permission yang tidak memberi peran SalesPO.
     */
    public function withoutAccess(): static
    {
        return $this->state(fn (array $attributes) => ['Permission' => self::permissionId('X', 'Lain')]);
    }

    /**
     * ID terakhir yang dibagikan factory. count(n)->create() membuat semua model sebelum
     * menyimpannya, sehingga MAX(ID) + 1 saja akan menghasilkan ID yang sama.
     */
    private static int $lastId = 0;

    private static function nextId(): int
    {
        return self::$lastId = max(self::$lastId, User::nextId() - 1) + 1;
    }

    public static function permissionId(string $type, string $module = 'SalesPO'): int
    {
        $permission = Permission::query()->where('Type', $type)->where('Module', $module)->first();

        if ($permission === null) {
            $permission = Permission::query()->create([
                'ID' => (int) Permission::query()->max('ID') + 1,
                'Module' => $module,
                'Type' => $type,
            ]);
        }

        return $permission->ID;
    }
}
