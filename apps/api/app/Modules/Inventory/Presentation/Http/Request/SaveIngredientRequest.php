<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Request;

use App\Modules\Inventory\Application\DTO\IngredientInput;
use App\Modules\Inventory\Domain\Enum\IngredientType;
use App\Modules\Inventory\Domain\Enum\InventoryStatus;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates an ingredient, for both create and edit.
 *
 * Shape only. Whether the numbers make sense together - a maximum above its
 * minimum, a positive shelf life - is the entity's answer, because a seeder
 * and a future Excel import have to be held to the same rules (CLAUDE.md §3).
 *
 * Quantities arrive as strings, deliberately. A JSON number would be parsed
 * as a float by most clients and by PHP, and `0.1 + 0.2` would be back in the
 * stock ledger within a release.
 */
final class SaveIngredientRequest extends FormRequest
{
    private const string DECIMAL = '/^\d{1,14}(\.\d{1,4})?$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'min:2', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'type' => ['required', 'string', Rule::in(array_column(IngredientType::cases(), 'value'))],
            'base_unit_id' => ['required', 'uuid', 'exists:units,id'],
            'purchase_unit_id' => ['sometimes', 'nullable', 'uuid', 'exists:units,id'],
            'category_id' => ['sometimes', 'nullable', 'uuid'],
            'min_stock' => ['sometimes', 'nullable', 'string', 'regex:'.self::DECIMAL],
            'max_stock' => ['sometimes', 'nullable', 'string', 'regex:'.self::DECIMAL],
            'shelf_life_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'storage_condition' => ['sometimes', 'nullable', 'string', 'max:60'],
            'default_supplier_id' => ['sometimes', 'nullable', 'uuid'],
            'status' => ['required', 'string', Rule::in(array_column(InventoryStatus::cases(), 'value'))],

            // The shelf is the ledger's to report, never a form field: letting
            // a client post a quantity here would be a balance with no
            // movement behind it.
            'quantity' => ['prohibited'],
            'average_unit_cost' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã nguyên liệu.',
            'code.regex' => 'Mã chỉ gồm chữ, số, gạch ngang hoặc gạch dưới.',
            'name.required' => 'Vui lòng nhập tên nguyên liệu.',
            'base_unit_id.required' => 'Vui lòng chọn đơn vị tính cơ sở.',
            'base_unit_id.exists' => 'Đơn vị tính không tồn tại.',
            'min_stock.regex' => 'Ngưỡng tồn tối thiểu phải là số, tối đa 4 chữ số thập phân.',
            'max_stock.regex' => 'Ngưỡng tồn tối đa phải là số, tối đa 4 chữ số thập phân.',
            'quantity.prohibited' => 'Số lượng tồn kho chỉ thay đổi qua phiếu nhập hoặc điều chỉnh.',
        ];
    }

    public function toInput(): IngredientInput
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return new IngredientInput(
            (string) $data['code'],
            (string) $data['name'],
            $this->nullableString($data['description'] ?? null),
            IngredientType::from((string) $data['type']),
            (string) $data['base_unit_id'],
            $this->nullableString($data['purchase_unit_id'] ?? null),
            $this->nullableString($data['category_id'] ?? null),
            $this->nullableQuantity($data['min_stock'] ?? null),
            $this->nullableQuantity($data['max_stock'] ?? null),
            isset($data['shelf_life_days']) ? (int) $data['shelf_life_days'] : null,
            $this->nullableString($data['storage_condition'] ?? null),
            $this->nullableString($data['default_supplier_id'] ?? null),
            InventoryStatus::from((string) $data['status']),
        );
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function nullableQuantity(mixed $value): ?Quantity
    {
        $text = $this->nullableString($value);

        return $text === null ? null : Quantity::fromString($text);
    }
}
