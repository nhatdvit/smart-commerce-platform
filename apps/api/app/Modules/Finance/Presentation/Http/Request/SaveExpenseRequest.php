<?php

declare(strict_types=1);

namespace App\Modules\Finance\Presentation\Http\Request;

use App\Modules\Finance\Application\DTO\ExpenseInput;
use App\Shared\Domain\ValueObject\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the expense payload for both create and update.
 *
 * One class for both, because the designed contract has one schema for both
 * and a rule that holds on create but not on update is not a rule.
 */
final class SaveExpenseRequest extends FormRequest
{
    /** Ten billion dong. Far above any real monthly cost; a typo's ceiling. */
    public const int MAX_EXPENSE_AMOUNT = 10_000_000_000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id' => ['sometimes', 'nullable', 'uuid'],
            'description' => ['required', 'string', 'max:200'],
            // Digits only, as a string: a JSON number cannot carry 64-bit dong
            // safely, and the pattern rejects a negative amount, "1e3" and
            // "12.50" in one rule (CLAUDE.md section 6).
            'total_amount' => [
                'required',
                'string',
                'regex:/^[0-9]+$/',
                'numeric',
                'min:1',
                'max:'.self::MAX_EXPENSE_AMOUNT,
            ],
            // A civil date in the store's calendar, never an instant.
            'incurred_on' => ['required', 'date_format:Y-m-d'],
            // Both ends or neither: half a period has no number of days to
            // divide the amount by.
            'period_start' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'required_with:period_end'],
            'period_end' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                'required_with:period_start',
                'after_or_equal:period_start',
            ],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'description.required' => 'Vui lòng nhập nội dung khoản chi.',
            'total_amount.required' => 'Vui lòng nhập số tiền.',
            'total_amount.regex' => 'Số tiền phải là số nguyên đồng, không âm.',
            'total_amount.min' => 'Số tiền phải lớn hơn 0.',
            'total_amount.max' => 'Số tiền vượt mức cho phép.',
            'incurred_on.required' => 'Vui lòng chọn ngày chi.',
            'incurred_on.date_format' => 'Ngày chi không hợp lệ.',
            'period_start.required_with' => 'Vui lòng nhập ngày bắt đầu kỳ phân bổ.',
            'period_end.required_with' => 'Vui lòng nhập ngày kết thúc kỳ phân bổ.',
            'period_end.after_or_equal' => 'Ngày kết thúc phải sau ngày bắt đầu.',
        ];
    }

    /** The validated payload as the use case wants it: Money, dates, no transport types. */
    public function toInput(): ExpenseInput
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return new ExpenseInput(
            categoryId: $this->nullableString($data['category_id'] ?? null),
            description: (string) $data['description'],
            amount: Money::fromString((string) $data['total_amount']),
            incurredOn: $this->civilDate((string) $data['incurred_on']),
            periodStart: $this->nullableDate($data['period_start'] ?? null),
            periodEnd: $this->nullableDate($data['period_end'] ?? null),
            note: $this->nullableString($data['note'] ?? null),
        );
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function nullableDate(mixed $value): ?CarbonImmutable
    {
        $date = $this->nullableString($value);

        return $date === null ? null : $this->civilDate($date);
    }

    /**
     * UTC midnight, deliberately.
     *
     * These are dates in a calendar, not moments: parsing them in the
     * application timezone and then formatting them back could move a date
     * across midnight (see AllocationPeriod for the same reasoning).
     */
    private function civilDate(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, 'UTC')->startOfDay();
    }
}
