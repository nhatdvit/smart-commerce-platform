<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Request;

use App\Modules\Inventory\Application\DTO\PurchaseReceiptInput;
use App\Modules\Inventory\Application\DTO\PurchaseReceiptLineInput;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Shared\Domain\ValueObject\Money;
use DateTimeImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a goods receipt and its lines.
 *
 * `subtotal_amount` and `total_amount` are prohibited rather than optional.
 * They are arithmetic over the lines, and accepting a client's version would
 * let the stored header disagree with the lines that produced it - which the
 * table's CHECK constraint would then reject with a 500 instead of a 422.
 */
final class SavePurchaseReceiptRequest extends FormRequest
{
    public const int MAX_AMOUNT = 10_000_000_000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['sometimes', 'nullable', 'uuid'],
            'purchased_at' => ['sometimes', 'nullable', 'date'],
            'received_at' => ['sometimes', 'nullable', 'date'],
            'discount_amount' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'shipping_amount' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],

            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.ingredient_id' => ['required', 'uuid'],
            // Decimal string, never a JSON number - see SaveIngredientRequest.
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'items.*.unit_id' => ['required', 'uuid', 'exists:units,id'],
            // Dong per purchase unit. A ratio, so it keeps decimals.
            'items.*.unit_price' => ['required', 'string', 'regex:/^\d{1,14}(\.\d{1,6})?$/'],

            'subtotal_amount' => ['prohibited'],
            'total_amount' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Phiếu nhập phải có ít nhất một dòng nguyên liệu.',
            'items.min' => 'Phiếu nhập phải có ít nhất một dòng nguyên liệu.',
            'items.*.quantity.regex' => 'Số lượng phải là số, tối đa 4 chữ số thập phân.',
            'items.*.unit_price.regex' => 'Đơn giá phải là số, tối đa 6 chữ số thập phân.',
            'items.*.unit_id.exists' => 'Đơn vị tính không tồn tại.',
            'subtotal_amount.prohibited' => 'Tổng tiền hàng được tính từ các dòng, không nhận từ client.',
            'total_amount.prohibited' => 'Tổng cộng được tính từ các dòng, không nhận từ client.',
        ];
    }

    public function toInput(): PurchaseReceiptInput
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        /** @var list<array<string, string>> $rawItems */
        $rawItems = $data['items'];
        $lines = [];

        foreach ($rawItems as $item) {
            /** @var numeric-string $unitPrice the regex rule above is the proof */
            $unitPrice = $item['unit_price'];

            $lines[] = new PurchaseReceiptLineInput(
                $item['ingredient_id'],
                Quantity::fromString($item['quantity']),
                $item['unit_id'],
                $unitPrice,
            );
        }

        return new PurchaseReceiptInput(
            isset($data['supplier_id']) && is_string($data['supplier_id']) ? $data['supplier_id'] : null,
            $this->nullableDate($data['purchased_at'] ?? null),
            $this->nullableDate($data['received_at'] ?? null),
            Money::vnd((int) ($data['discount_amount'] ?? 0)),
            Money::vnd((int) ($data['shipping_amount'] ?? 0)),
            isset($data['note']) && is_string($data['note']) && trim($data['note']) !== ''
                ? trim($data['note'])
                : null,
            $lines,
        );
    }

    private function nullableDate(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null;
    }
}
