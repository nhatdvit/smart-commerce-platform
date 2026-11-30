<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Model;

use App\Modules\Inventory\Domain\Enum\InventoryStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Row mapper for `suppliers`.
 *
 * @property string $id
 * @property string $store_id
 * @property string $code
 * @property string $name
 * @property string $name_key
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $contact_name
 * @property string|null $note
 * @property InventoryStatus $status
 */
final class Supplier extends Model
{
    use HasUuids;

    protected $table = 'suppliers';

    protected $fillable = [
        'store_id', 'code', 'name', 'name_key', 'phone', 'email',
        'address', 'contact_name', 'note', 'status',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => InventoryStatus::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
