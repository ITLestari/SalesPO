<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabel `permission` milik pengguna: ID, Module, Type.
 *
 * Peran SalesPO diturunkan dari Type (S = Sales, M = MPC, A = Admin; dapat diubah lewat .env).
 * Bila salespo.roles.module diisi, hanya baris dengan Module tersebut yang memberi akses.
 *
 * @property int $ID
 * @property string $Module
 * @property string $Type
 */
class Permission extends Model
{
    protected $table = 'permission';

    protected $primaryKey = 'ID';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['ID', 'Module', 'Type'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ID' => 'integer'];
    }

    public function role(): ?UserRole
    {
        $module = self::requiredModule();

        if ($module !== null && strcasecmp(trim((string) $this->Module), $module) !== 0) {
            return null;
        }

        return UserRole::fromPermissionType($this->Type);
    }

    /**
     * Baris permission yang memberi salah satu peran SalesPO.
     *
     * @param  Builder<Permission>  $query
     */
    public function scopeGranting(Builder $query, UserRole ...$roles): void
    {
        $roles = $roles === [] ? UserRole::cases() : $roles;
        $types = [];

        foreach ($roles as $role) {
            $type = trim($role->permissionType());
            array_push($types, strtoupper($type), strtolower($type));
        }

        $query->whereIn('Type', array_values(array_unique($types)));

        if (($module = self::requiredModule()) !== null) {
            $query->whereRaw('LOWER(Module) = ?', [strtolower($module)]);
        }
    }

    public static function requiredModule(): ?string
    {
        $module = config('salespo.roles.module');

        return is_string($module) && trim($module) !== '' ? trim($module) : null;
    }
}
