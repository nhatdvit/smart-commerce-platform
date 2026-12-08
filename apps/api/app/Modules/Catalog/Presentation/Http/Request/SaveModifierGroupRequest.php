<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Http\Request;

use App\Modules\Catalog\Application\DTO\ModifierGroupInput;
use App\Modules\Catalog\Application\DTO\ModifierOptionInput;
use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Shared\Domain\ValueObject\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a modifier-group write, for both create and update.
 *
 * One class for both, like {@see SaveProductRequest}: a rule that holds on
 * create but not on update is not a rule.
 *
 * Shape only. Whether the numbers describe a choice somebody can make - a
 * minimum above the number of options, say - is the domain entity's rule,
 * because it has to hold for a seeder and an import too (CLAUDE.md section 3).
 */
final class SaveModifierGroupRequest extends FormRequest
{
    /** The same ceiling a variant price has: 100,000,000 dong. */
    public const int MAX_PRICE_AMOUNT = SaveProductRequest::MAX_PRICE_AMOUNT;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $statuses = array_column(CatalogStatus::cases(), 'value');

        return [
            'name' => ['required', 'string', 'max:120'],
            'help_text' => ['sometimes', 'nullable', 'string', 'max:160'],
            'status' => ['required', 'string', Rule::in($statuses)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],

            // How many may be chosen. A null maximum means no ceiling; the
            // relationship between the two is checked in the domain, where it
            // can also see how many options there actually are.
            'min_select' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'max_select' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:50'],

            'options' => ['required', 'array', 'min:1', 'max:50'],
            'options.*.id' => ['sometimes', 'nullable', 'uuid'],
            'options.*.name' => ['required', 'string', 'max:120'],
            // Digits only, as a string: a JSON number cannot carry 64-bit
            // dong safely, and the pattern rejects a negative delta, "1e3"
            // and "12.50" in one rule (CLAUDE.md section 6).
            'options.*.price_delta_amount' => [
                'required',
                'string',
                'regex:/^[0-9]+$/',
                'numeric',
                'max:'.self::MAX_PRICE_AMOUNT,
            ],
            // Giá vốn của tuỳ chọn. Optional, and null is meaningful:
            // "nobody has said" is not "free".
            'options.*.cost_price_amount' => [
                'sometimes',
                'nullable',
                'string',
                'regex:/^[0-9]+$/',
                'numeric',
                'max:'.self::MAX_PRICE_AMOUNT,
            ],
            'options.*.is_available' => ['sometimes', 'boolean'],
            'options.*.status' => ['required', 'string', Rule::in($statuses)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên nhóm tuỳ chọn.',
            'options.required' => 'Nhóm tuỳ chọn cần ít nhất một lựa chọn.',
            'options.min' => 'Nhóm tuỳ chọn cần ít nhất một lựa chọn.',
            'options.*.name.required' => 'Vui lòng nhập tên lựa chọn.',
            'options.*.price_delta_amount.regex' => 'Giá tuỳ chọn phải là số nguyên đồng, không âm.',
            'options.*.price_delta_amount.max' => 'Giá tuỳ chọn vượt mức cho phép.',
            'options.*.cost_price_amount.regex' => 'Giá vốn tuỳ chọn phải là số nguyên đồng, không âm.',
            'max_select.min' => 'Số lựa chọn tối đa phải từ 1 trở lên.',
        ];
    }

    /** The validated payload as the use case wants it: enums, Money, no transport types. */
    public function toInput(): ModifierGroupInput
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return new ModifierGroupInput(
            name: (string) $data['name'],
            status: CatalogStatus::from((string) $data['status']),
            options: $this->options($data['options']),
            helpText: is_string($data['help_text'] ?? null) && trim((string) $data['help_text']) !== ''
                ? (string) $data['help_text']
                : null,
            minSelect: (int) ($data['min_select'] ?? 0),
            // array_key_exists, not ??: an explicit null means "no ceiling",
            // and an absent key means the same thing, but reading it with ??
            // would turn a sent 0 into null too.
            maxSelect: array_key_exists('max_select', $data) && $data['max_select'] !== null
                ? (int) $data['max_select']
                : null,
            sortOrder: (int) ($data['sort_order'] ?? 0),
        );
    }

    /** @return list<ModifierOptionInput> */
    private function options(mixed $options): array
    {
        $parsed = [];
        /** @var array<int, array<string, mixed>> $rows */
        $rows = array_values((array) $options);

        foreach ($rows as $index => $option) {
            $cost = $option['cost_price_amount'] ?? null;
            $cost = is_string($cost) && trim($cost) !== '' ? $cost : null;

            $parsed[] = new ModifierOptionInput(
                id: is_string($option['id'] ?? null) && $option['id'] !== '' ? (string) $option['id'] : null,
                name: (string) $option['name'],
                priceDelta: Money::fromString((string) $option['price_delta_amount']),
                status: CatalogStatus::from((string) $option['status']),
                isAvailable: (bool) ($option['is_available'] ?? true),
                sortOrder: $index,
                costPrice: $cost === null ? null : Money::fromString($cost),
                // Absent means "this edit has nothing to say about cost", so
                // the stored one is kept. Sending null clears it.
                keepCostPrice: ! array_key_exists('cost_price_amount', $option),
            );
        }

        return $parsed;
    }
}
