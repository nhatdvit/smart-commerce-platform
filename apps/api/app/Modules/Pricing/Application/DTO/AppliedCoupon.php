<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Application\DTO;

use App\Shared\Domain\ValueObject\Money;

/** A code that applies to a given subtotal, and what it takes off. */
final readonly class AppliedCoupon
{
    public function __construct(
        public string $couponId,
        public string $code,
        public ?string $description,
        public Money $discount,
    ) {}
}
