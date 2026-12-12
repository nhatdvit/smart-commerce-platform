<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Entity;

use App\Modules\Inventory\Domain\Enum\IngredientType;
use App\Modules\Inventory\Domain\Enum\InventoryStatus;
use App\Modules\Inventory\Domain\ValueObject\Quantity;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * Something a shop buys, keeps and cooks with.
 *
 * Note what is NOT here: current stock, average cost, value on the shelf.
 * Those belong to the ledger, not to the master record, and putting them on
 * this entity would create a second place a balance could be written - which
 * is precisely how a stock figure and the movements that produced it start
 * disagreeing (CLAUDE.md section 6). The ingredient says what a thing IS; the
 * ledger says how much of it there is.
 *
 * Immutable and framework-free (sections 3 and 16).
 */
final readonly class Ingredient
{
    public const int MAX_NAME_LENGTH = 160;

    public const int MAX_CODE_LENGTH = 32;

    private function __construct(
        public ?string $id,
        public string $storeId,
        public ?string $categoryId,
        public string $code,
        public string $name,
        public string $nameKey,
        public ?string $description,
        public IngredientType $type,
        /** The unit every movement is converted to before it is stored. */
        public string $baseUnitId,
        /** What it is normally bought in; null means "the base unit". */
        public ?string $purchaseUnitId,
        public ?Quantity $minStock,
        public ?Quantity $maxStock,
        public ?int $shelfLifeDays,
        public ?string $storageCondition,
        public ?string $defaultSupplierId,
        public ?string $imageUrl,
        public InventoryStatus $status,
    ) {}

    public static function create(
        ?string $id,
        string $storeId,
        ?string $categoryId,
        string $code,
        string $name,
        ?string $description,
        IngredientType $type,
        string $baseUnitId,
        ?string $purchaseUnitId,
        ?Quantity $minStock,
        ?Quantity $maxStock,
        ?int $shelfLifeDays,
        ?string $storageCondition,
        ?string $defaultSupplierId,
        ?string $imageUrl,
        InventoryStatus $status,
    ): self {
        $cleanName = DisplayName::normalise($name);
        $cleanCode = strtoupper(trim($code));

        if ($cleanName === '') {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An ingredient needs a name',
                [['field' => 'name', 'message' => 'Vui lòng nhập tên nguyên liệu.']],
            );
        }

        if (mb_strlen($cleanName) > self::MAX_NAME_LENGTH) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                sprintf('An ingredient name is at most %d characters', self::MAX_NAME_LENGTH),
                [['field' => 'name', 'message' => 'Tên nguyên liệu quá dài.']],
            );
        }

        if (preg_match('/^[A-Z0-9_-]{2,'.self::MAX_CODE_LENGTH.'}$/', $cleanCode) !== 1) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'An ingredient code is 2-32 letters, digits, dashes or underscores',
                [['field' => 'code', 'message' => 'Mã nguyên liệu chỉ gồm chữ, số, gạch ngang hoặc gạch dưới.']],
            );
        }

        // A threshold is an amount on a shelf, so it can never be negative,
        // and a ceiling below its floor is a slip rather than a policy.
        foreach (['min_stock' => $minStock, 'max_stock' => $maxStock] as $field => $bound) {
            if ($bound !== null && $bound->isNegative()) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'A stock threshold cannot be negative',
                    [['field' => $field, 'message' => 'Ngưỡng tồn kho không thể là số âm.']],
                );
            }
        }

        if ($minStock !== null && $maxStock !== null && $maxStock->compareTo($minStock) < 0) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'The maximum stock level is below the minimum',
                [['field' => 'max_stock', 'message' => 'Tồn kho tối đa phải lớn hơn hoặc bằng tối thiểu.']],
            );
        }

        if ($shelfLifeDays !== null && $shelfLifeDays <= 0) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'A shelf life is a positive number of days',
                [['field' => 'shelf_life_days', 'message' => 'Hạn sử dụng phải lớn hơn 0 ngày.']],
            );
        }

        return new self(
            $id,
            $storeId,
            $categoryId,
            $cleanCode,
            $cleanName,
            DisplayName::key($cleanName),
            $description === null ? null : trim($description),
            $type,
            $baseUnitId,
            $purchaseUnitId,
            $minStock,
            $maxStock,
            $shelfLifeDays,
            $storageCondition,
            $defaultSupplierId,
            $imageUrl,
            $status,
        );
    }

    /**
     * Whether a level is at or below the point the shop should reorder.
     *
     * An ingredient with no minimum never warns: silence is the honest answer
     * when nobody has said what "low" means for this item.
     */
    public function isLow(Quantity $onHand): bool
    {
        return $this->minStock !== null && $onHand->compareTo($this->minStock) <= 0;
    }

    public function isActive(): bool
    {
        return $this->status === InventoryStatus::Active;
    }
}
