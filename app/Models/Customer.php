<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `customer` milik pengguna: ID, Description, Salesman (= user.ID salesman pemilik customer).
 *
 * @property int $ID
 * @property string $Description
 * @property int $Salesman
 * @property-read User|null $salesmanUser
 */
class Customer extends Model
{
    protected $table = 'customer';

    protected $primaryKey = 'ID';

    public $incrementing = false;

    protected $keyType = 'int';

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['ID', 'Description', 'Salesman'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ID' => 'integer',
            'Salesman' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function salesmanUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'Salesman', 'ID');
    }

    /**
     * @return array{id: int, code: string, name: string, salesman_id: int}
     */
    public function toReferenceArray(): array
    {
        return [
            'id' => $this->ID,
            'code' => $this->Description,
            'name' => $this->Description,
            'salesman_id' => $this->Salesman,
        ];
    }
}
