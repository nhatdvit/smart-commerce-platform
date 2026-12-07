<?php

declare(strict_types=1);

namespace App\Modules\Order\Presentation\Http\Request;

use App\Modules\Order\Domain\Enum\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a batch of orders being moved to the same status.
 *
 * One target status for the whole batch, never "next" per order: the operator
 * ticked a set of rows that all read the same on screen and pressed one
 * button, so what they meant is one named destination. An order that has
 * moved on since the screen was drawn is reported back as a per-order
 * conflict rather than being dragged somewhere nobody chose - the same
 * reasoning {@see TransitionOrderRequest} records for the single-order
 * endpoint.
 *
 * Whether any of the moves is legal is the state machine's answer. A Form
 * Request can only say the ids look like ids and the status is a known one.
 */
final class BulkTransitionOrdersRequest extends FormRequest
{
    /**
     * As many orders as one page of the queue holds.
     *
     * The point of this endpoint is that a counter confirming twenty orders
     * spends one write against the `commerce-write` limit instead of twenty;
     * an unbounded batch would just move the cost into a single request that
     * holds a PHP worker for a minute on a shared hosting account
     * (CLAUDE.md section 9).
     */
    public const MAX_ORDERS = 50;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'order_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_ORDERS],
            'order_ids.*' => ['required', 'uuid', 'distinct'],
            'to_status' => [
                'required',
                'string',
                Rule::in(array_column(OrderStatus::cases(), 'value')),
            ],
            /*
             * A cancellation says why, and here the rule is worth stating up
             * front rather than leaving to the use case: without it a batch
             * of twelve would come back as twelve identical refusals instead
             * of one "say why".
             */
            'reason' => [
                Rule::requiredIf(
                    fn (): bool => $this->input('to_status') === OrderStatus::Cancelled->value,
                ),
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'order_ids.required' => 'Vui lòng chọn ít nhất một đơn hàng.',
            'order_ids.min' => 'Vui lòng chọn ít nhất một đơn hàng.',
            'order_ids.max' => 'Chỉ có thể chuyển tối đa '.self::MAX_ORDERS.' đơn cùng lúc.',
            'order_ids.*.uuid' => 'Mã đơn hàng không hợp lệ.',
            'order_ids.*.distinct' => 'Một đơn hàng chỉ được chọn một lần.',
            'to_status.required' => 'Vui lòng chọn trạng thái muốn chuyển sang.',
            'to_status.in' => 'Trạng thái đơn hàng không hợp lệ.',
            'reason.required' => 'Vui lòng nhập lý do hủy đơn.',
            'reason.max' => 'Lý do không được dài hơn 255 ký tự.',
        ];
    }

    /**
     * The orders to move, in the order the client listed them.
     *
     * `distinct` has already refused a repeated id, so this only has to narrow
     * the validated array to the list of strings the rest of the controller
     * can rely on.
     *
     * @return list<string>
     */
    public function orderIds(): array
    {
        $value = $this->validated()['order_ids'] ?? [];
        $ids = [];

        foreach (is_array($value) ? $value : [] as $id) {
            if (is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function toStatus(): OrderStatus
    {
        return OrderStatus::from((string) $this->validated()['to_status']);
    }

    /**
     * The reason, when one was given.
     *
     * Required for a cancellation, which the use case enforces per order: one
     * reason covers the whole batch, because an operator cancelling six orders
     * at once is cancelling them for one reason.
     */
    public function reason(): ?string
    {
        $value = $this->validated()['reason'] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
