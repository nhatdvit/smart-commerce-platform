<?php

declare(strict_types=1);

namespace App\Modules\Finance\Presentation\Http\Request;

use App\Modules\Finance\Application\DTO\ExpenseCategoryInput;
use App\Modules\Finance\Domain\Enum\ExpenseCategoryStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validates the expense-category payload for both create and update. */
final class SaveExpenseCategoryRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'status' => [
                'sometimes',
                'string',
                Rule::in(array_column(ExpenseCategoryStatus::cases(), 'value')),
            ],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên nhóm chi phí.',
        ];
    }

    public function toInput(): ExpenseCategoryInput
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return new ExpenseCategoryInput(
            name: (string) $data['name'],
            status: isset($data['status'])
                ? ExpenseCategoryStatus::from((string) $data['status'])
                : ExpenseCategoryStatus::Active,
            sortOrder: (int) ($data['sort_order'] ?? 0),
        );
    }
}
