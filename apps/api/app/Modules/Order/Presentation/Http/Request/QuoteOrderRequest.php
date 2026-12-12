<?php

declare(strict_types=1);

namespace App\Modules\Order\Presentation\Http\Request;

use App\Modules\Order\Application\DTO\CreateOrderLineInput;
use Illuminate\Foundation\Http\FormRequest;

final class QuoteOrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'coupon_code' => ['required', 'string', 'max:32'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.menu_item_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'coupon_code.required' => 'Vui lòng nhập mã giảm giá.',
            'items.required' => 'Giỏ hàng đang trống.',
            'items.*.quantity.max' => 'Mỗi món tối đa 20 phần một đơn.',
        ];
    }

    public function couponCode(): string
    {
        return (string) $this->validated('coupon_code');
    }

    /** @return list<CreateOrderLineInput> */
    public function lines(): array
    {
        /** @var list<array{menu_item_id: string, quantity: int}> $items */
        $items = $this->validated('items');

        return array_values(array_map(
            static fn (array $item): CreateOrderLineInput => new CreateOrderLineInput(
                menuItemId: (string) $item['menu_item_id'],
                quantity: (int) $item['quantity'],
                note: null,
            ),
            $items,
        ));
    }
}
