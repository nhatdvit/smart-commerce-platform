<?php

declare(strict_types=1);

namespace App\Modules\Finance\Presentation\Http\Request;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** Query parameters for the expense list. */
final class ListExpensesRequest extends FormRequest
{
    private const int DEFAULT_LIMIT = 50;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category_id' => ['sometimes', 'array', 'max:20'],
            'category_id.*' => ['uuid'],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:64'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function from(): ?CarbonImmutable
    {
        return $this->civilDate('from');
    }

    public function to(): ?CarbonImmutable
    {
        return $this->civilDate('to');
    }

    /** @return list<string> */
    public function categoryIds(): array
    {
        /** @var list<string>|null $ids */
        $ids = $this->validated('category_id');

        return $ids === null ? [] : array_values($ids);
    }

    public function search(): ?string
    {
        $value = $this->validated('q');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function cursor(): ?string
    {
        $value = $this->validated('cursor');

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function limit(): int
    {
        $value = $this->validated('limit');

        return is_int($value) ? $value : self::DEFAULT_LIMIT;
    }

    private function civilDate(string $key): ?CarbonImmutable
    {
        $value = $this->validated($key);

        return is_string($value) && $value !== ''
            ? CarbonImmutable::parse($value, 'UTC')->startOfDay()
            : null;
    }
}
