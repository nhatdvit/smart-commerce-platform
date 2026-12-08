<?php

declare(strict_types=1);

namespace App\Modules\Order\Domain\ValueObject;

use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * One topping as it was sold: an immutable snapshot on an order line.
 *
 * Names and prices are COPIES, exactly as on the line itself (CLAUDE.md
 * section 6). Renaming "Thêm trứng" or repricing it tomorrow does not rewrite
 * a receipt from today, and archiving it does not make one unreadable. The
 * group and option ids are kept for reporting and are nullable for the same
 * reason the line's product id is: the snapshot beside them is the authority.
 *
 * `unitPrice` is PER UNIT OF THE PARENT LINE, not per order: three bánh mì
 * each with an extra egg carry this once, and the line multiplies by three.
 *
 * `unitCost` is what the topping costs the shop, and null means "nobody has
 * said", never zero. {@see \App\Modules\Order\Domain\Entity\OrderItem::lineCost()}
 * treats one unknown component as making the whole line's cost unknown, which
 * is what keeps a margin from being reported as better than it is.
 */
final readonly class OrderItemModifier
{
    private function __construct(
        public ?string $id,
        public ?string $groupId,
        public ?string $optionId,
        public string $groupName,
        public string $optionName,
        public Money $unitPrice,
        public ?Money $unitCost,
        public int $sortOrder,
    ) {}

    public static function create(
        ?string $id,
        ?string $groupId,
        ?string $optionId,
        string $groupName,
        string $optionName,
        Money $unitPrice,
        ?Money $unitCost = null,
        int $sortOrder = 0,
    ): self {
        $groupName = DisplayName::normalise($groupName);
        $optionName = DisplayName::normalise($optionName);

        if ($groupName === '' || $optionName === '') {
            // Without the names the row is unreadable, which defeats the
            // whole point of snapshotting it. Also a CHECK constraint.
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An order line modifier needs the names it was sold under',
                [['field' => 'modifiers', 'message' => 'Thiếu tên tuỳ chọn trong dòng đơn hàng.']],
            );
        }

        if ($unitPrice->isNegative()) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An order line modifier cannot carry a negative price',
                [['field' => 'modifiers', 'message' => 'Giá tuỳ chọn phải là số nguyên đồng, không âm.']],
            );
        }

        if ($unitCost !== null && $unitCost->isNegative()) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An order line modifier cannot carry a negative cost',
                [['field' => 'modifiers', 'message' => 'Giá vốn tuỳ chọn phải là số nguyên đồng, không âm.']],
            );
        }

        return new self($id, $groupId, $optionId, $groupName, $optionName, $unitPrice, $unitCost, $sortOrder);
    }

    /** How a receipt reads it: "Topping: Thêm trứng". */
    public function label(): string
    {
        return sprintf('%s: %s', $this->groupName, $this->optionName);
    }
}
