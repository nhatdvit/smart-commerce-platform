<?php

declare(strict_types=1);

namespace App\Modules\Finance\Infrastructure\Persistence\Model;

use App\Modules\Finance\Domain\Enum\ExpenseCategoryStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Row mapper for `expense_categories`.
 *
 * @property string $id
 * @property string $store_id
 * @property string $name
 * @property string $name_key
 * @property int $sort_order
 * @property ExpenseCategoryStatus $status
 */
final class ExpenseCategory extends Model
{
    use HasUuids;

    protected $table = 'expense_categories';

    protected $fillable = [
        'store_id',
        'name',
        'name_key',
        'sort_order',
        'status',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'status' => ExpenseCategoryStatus::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
