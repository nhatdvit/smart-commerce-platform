<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\DTO;

use App\Modules\Order\Domain\Enum\FulfillmentType;
use App\Modules\Payment\Domain\Enum\PaymentMethod;
use App\Shared\Domain\ValueObject\Money;
use DateTimeImmutable;

/**
 * What the checkout screen submitted, validated for shape but not yet
 * checked against the live menu or the store's enabled payment methods -
 * {@see \App\Modules\Order\Application\Action\CreateOrder} does that.
 */
final readonly class CreateOrderInput
{
    /** @param  list<CreateOrderLineInput>  $items */
    public function __construct(
        public FulfillmentType $fulfillmentType,
        public PaymentMethod $paymentMethod,
        public string $contactName,
        public string $contactPhone,
        public ?string $contactEmail,
        public ?string $deliveryAddressLine,
        public ?DateTimeImmutable $scheduledAt,
        /**
         * The day the customer will collect a preordered order, `Y-m-d` in the
         * store's own calendar.
         *
         * A date and not an instant on purpose: "nhận ngày 09/12" is what both
         * sides mean, and the store's opening hours - not checkout - decide the
         * hour. {@see \App\Modules\Order\Application\Action\CreateOrder} reads
         * it in the store's timezone, which is the only place that knows it.
         */
        public ?string $collectionDate,
        public ?string $note,
        public array $items,
        /** A consent check against the price the client last showed, never an input to pricing. */
        public ?Money $expectedTotalAmount,
        /** As typed. Pricing decides whether it applies and what it is worth. */
        public ?string $couponCode = null,
    ) {}
}
