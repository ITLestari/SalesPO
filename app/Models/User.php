<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Tabel `user` milik pengguna: ID, SW (username), Password (teks biasa, varchar 20), Permission.
 *
 * - ID tidak auto-increment: diisi admin atau MAX(ID) + 1.
 * - Peran diturunkan dari permission.Type (Permission::role()); tanpa peran = tanpa akses.
 * - Tidak ada kolom remember token, 2FA, email, nama, atau status aktif (ADR-0007).
 *
 * Nama relasi sengaja berbeda dari nama kolom (bukan `permission()`), karena nama method PHP
 * tidak membedakan huruf besar/kecil sehingga dapat tertukar dengan kolom `Permission`.
 *
 * @property int $ID
 * @property string $SW
 * @property string $Password
 * @property int $Permission
 * @property-read string $username
 * @property-read Permission|null $permissionRecord
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $table = 'user';

    protected $primaryKey = 'ID';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    /**
     * Kolom kata sandi (dipakai Authenticatable::getAuthPassword()).
     */
    protected $authPasswordName = 'Password';

    /**
     * Tidak ada kolom remember token: fitur "Ingat saya" dimatikan.
     */
    protected $rememberTokenName = '';

    /**
     * @var list<string>
     */
    protected $fillable = ['ID', 'SW', 'Password', 'Permission'];

    /**
     * @var list<string>
     */
    protected $hidden = ['Password'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ID' => 'integer',
            'Permission' => 'integer',
        ];
    }

    /**
     * Alias `username` (= SW) untuk Fortify dan tampilan.
     *
     * @return Attribute<string, never>
     */
    protected function username(): Attribute
    {
        return Attribute::get(fn (): string => (string) $this->SW);
    }

    /**
     * @return BelongsTo<Permission, $this>
     */
    public function permissionRecord(): BelongsTo
    {
        return $this->belongsTo(Permission::class, 'Permission', 'ID');
    }

    public function role(): ?UserRole
    {
        return $this->permissionRecord?->role();
    }

    public function hasAccess(): bool
    {
        return $this->role() !== null;
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role(), $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->role() === UserRole::Admin;
    }

    public function isSales(): bool
    {
        return $this->role() === UserRole::Sales;
    }

    public function canManageAllOrders(): bool
    {
        return $this->role()?->canManageAllOrders() ?? false;
    }

    /**
     * Kata sandi teks biasa dibandingkan dengan waktu konstan (tanpa hash, ADR-0007).
     */
    public function passwordMatches(string $password): bool
    {
        return $password !== '' && hash_equals((string) $this->Password, $password);
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeWithRole(Builder $query, UserRole ...$roles): void
    {
        $query->whereHas('permissionRecord', fn (Builder $permission) => $permission->granting(...$roles));
    }

    /**
     * ID baru = MAX(ID) + 1 (tabel tidak auto-increment).
     */
    public static function nextId(): int
    {
        return (int) static::query()->max('ID') + 1;
    }
}
