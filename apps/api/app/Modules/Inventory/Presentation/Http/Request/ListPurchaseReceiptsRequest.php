<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Request;

use App\Modules\Inventory\Domain\Enum\ReceiptStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Query parameters for the goods receipt list. */
final class ListPurchaseReceiptsRequest extends FormRequest
{
    private const int DEFAULT_LIMIT = 25;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'array', 'max:3'],
            'status.*' => ['string', Rule::in(array_column(ReceiptStatus::cases(), 'value'))],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:64'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Every status by default.
     *
     * Unlike ingredients, a draft receipt is exactly what someone opening
     * this screen is usually looking for - the delivery they typed in and
     * have not committed yet.
     *
     * @return list<string>
     */
    public function statuses(): array
    {
        /** @var list<string>|null $statuses */
        $statuses = $this->validated('status');

        return $statuses === null ? [] : array_values($statuses);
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
