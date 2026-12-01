<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Request;

use App\Modules\Inventory\Domain\Enum\InventoryStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Query parameters for the ingredient list. */
final class ListIngredientsRequest extends FormRequest
{
    private const int DEFAULT_LIMIT = 50;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'array', 'max:2'],
            'status.*' => ['string', Rule::in(array_column(InventoryStatus::cases(), 'value'))],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:64'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Defaults to the ingredients a shop is still using.
     *
     * An archived ingredient is kept so old receipts read correctly, not so
     * it clutters the list someone is shopping from.
     *
     * @return list<string>
     */
    public function statuses(): array
    {
        /** @var list<string>|null $statuses */
        $statuses = $this->validated('status');

        return $statuses === null || $statuses === []
            ? [InventoryStatus::Active->value]
            : array_values($statuses);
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
}
