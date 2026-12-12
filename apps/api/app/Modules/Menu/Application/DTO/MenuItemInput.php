<?php

declare(strict_types=1);

namespace App\Modules\Menu\Application\DTO;

use App\Modules\Menu\Domain\Enum\SaleMode;
use App\Shared\Domain\ValueObject\Money;

/** One line of a menu replacement, already parsed out of transport types. */
final readonly class MenuItemInput
{
    public function __construct(
        public string $variantId,
        public Money $sellingPrice,
        public bool $isAvailable = true,
        public ?int $availableQuantity = null,
        public ?int $dailyCapacity = null,
        public int $sortOrder = 0,
        /** How this dish is sold; only read when `saleModeGiven`. */
        public SaleMode $saleMode = SaleMode::Today,
        public ?int $preorderLeadDays = null,
        /** Present when the caller is editing a line that already exists. */
        public ?string $id = null,
        /**
         * Whether the caller said anything about today's portions.
         *
         * An omitted field must leave the kitchen's counts alone, which is not
         * the same as being told to clear them - and null alone cannot tell the
         * two apart. A menu edit that silently reset every portion count would
         * be the kind of bug nobody notices until service.
         */
        public bool $quantityGiven = false,
        public bool $capacityGiven = false,
        /**
         * Whether the caller said anything about how this dish is sold.
         *
         * Same reason as the portion flags, with more at stake: a client that
         * has never heard of preorders would otherwise turn every "đặt trước 2
         * ngày" dish back into a tray item simply by saving a price.
         */
        public bool $saleModeGiven = false,
    ) {}
}
