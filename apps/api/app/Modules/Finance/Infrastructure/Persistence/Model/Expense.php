<?php

declare(strict_types=1);

namespace App\Modules\Finance\Infrastructure\Persistence\Model;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Row mapper for `expenses`.
 *
 * The three date columns are `immutable_date`, not datetime: they are civil
 * dates in the store's own calendar and carry no time of day. Casting them as
 * datetimes would attach the application timezone to them and shift a date
 * across midnight for a store in another zone.
 *
 * @property string $id
 * @property string $store_id
 * @property string|null $category_id
 * @property string $description
 * @property int $total_amount
 * @property string $currency
 * @property CarbonImmutable $incurred_on
 * @property CarbonImmutable|null $period_start
 * @property CarbonImmutable|null $period_end
 * @property string|null $note
 * @property string|null $recorded_by
 * @property-read ExpenseCategory|null $category
 */
final class Expense extends Model
{
    use HasUuids;

    protected $table = 'expenses';

    protected $fillable = [
        'store_id',
        'category_id',
        'description',
        'total_amount',
        'currency',
        'incurred_on',
        'period_start',
        'period_end',
        'note',
        'recorded_by',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'total_amount' => 'integer',
            'incurred_on' => 'immutable_date',
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
