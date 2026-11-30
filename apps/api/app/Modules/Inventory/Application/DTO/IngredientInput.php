<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\DTO;

use App\Modules\Inventory\Domain\Enum\IngredientType;
use App\Modules\Inventory\Domain\Enum\InventoryStatus;
use App\Modules\Inventory\Domain\ValueObject\Quantity;

/**
 * A validated ingredient, on its way to being stored.
 *
 * Shape only: whether the numbers make sense together is the entity's answer,
 * because a seeder and a future import have to be held to the same rules
 * (CLAUDE.md section 3).
 */
final readonly class IngredientInput
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $description,
        public IngredientType $type,
        public string $baseUnitId,
        public ?string $purchaseUnitId,
        public ?string $categoryId,
        public ?Quantity $minStock,
        public ?Quantity $maxStock,
        public ?int $shelfLifeDays,
        public ?string $storageCondition,
        public ?string $defaultSupplierId,
        public InventoryStatus $status,
    ) {}
}
