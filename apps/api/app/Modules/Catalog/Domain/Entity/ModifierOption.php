<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Entity;

use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * One thing a customer can add to a dish: thêm trứng, ít cay, size lớn.
 *
 * `priceDelta` is added to the dish's unit price, per unit of the line - a
 * line of three bánh mì each with an extra egg carries the delta three times.
 * It is never negative, for the same reason a variant price is not: a
 * negative modifier is not a discount, it is a mistake that would flow
 * straight into an order total. A shop wanting "bớt 2.000đ nếu không lấy đá"
 * prices the dish lower and charges for the ice.
 *
 * `costPrice` is what the topping costs the shop, and is NULLABLE: null means
 * "nobody has said", never zero. Without it, every line holding a topping
 * would report the topping's revenue as pure profit - which is precisely what
 * {@see \App\Modules\Order\Domain\Entity\OrderItem::lineProfit()} has carried
 * a warning about since the order migration.
 *
 * `isAvailable` is this morning's answer - the kitchen has run out of eggs -
 * and is not the lifecycle. Archiving a topping to mean "hết hôm nay" would
 * retire it permanently, which is what ARCHIVED means everywhere else here.
 */
final readonly class ModifierOption
{
    private function __construct(
        public ?string $id,
        public string $name,
        public Money $priceDelta,
        public bool $isAvailable,
        public CatalogStatus $status,
        public int $sortOrder,
        /** What one of these costs the shop. Null when it is not known. */
        public ?Money $costPrice = null,
    ) {}

    /** @param  string|null  $id  null for an option that does not exist yet */
    public static function create(
        ?string $id,
        string $name,
        Money $priceDelta,
        bool $isAvailable = true,
        CatalogStatus $status = CatalogStatus::Active,
        int $sortOrder = 0,
        ?Money $costPrice = null,
    ): self {
        $name = DisplayName::normalise($name);

        if ($name === '') {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier option needs a name',
                [['field' => 'name', 'message' => 'Tuỳ chọn cần có tên.']],
            );
        }

        if ($priceDelta->isNegative()) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier option price cannot be negative',
                [['field' => 'price_delta', 'message' => 'Giá tuỳ chọn không được âm.']],
            );
        }

        if ($costPrice !== null && $costPrice->isNegative()) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A modifier option cost price cannot be negative',
                [['field' => 'cost_price', 'message' => 'Giá vốn tuỳ chọn không được âm.']],
            );
        }

        return new self($id, $name, $priceDelta, $isAvailable, $status, $sortOrder, $costPrice);
    }

    /** Whether a customer may pick this right now: listable AND not run out. */
    public function isSelectable(): bool
    {
        return $this->status->isListable() && $this->isAvailable;
    }
}
