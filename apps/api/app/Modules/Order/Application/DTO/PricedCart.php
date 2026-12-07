<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\DTO;

use App\Modules\Order\Domain\Entity\OrderItem;

/**
 * A basket priced against the live menu, with what the menu says about when it
 * can be collected.
 *
 * `noticeDays` is the largest notice any line asks for: zero for a basket off
 * today's tray, two for one holding a dish that needs two days. Checkout turns
 * it into the earliest collection date in the store's own timezone; the quote
 * only prices, so it reads the lines and ignores this.
 */
final readonly class PricedCart
{
    /** @param  list<OrderItem>  $lines */
    public function __construct(
        public array $lines,
        public int $noticeDays,
    ) {}
}
