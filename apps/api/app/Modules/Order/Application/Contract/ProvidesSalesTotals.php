<?php

declare(strict_types=1);

namespace App\Modules\Order\Application\Contract;

use App\Modules\Order\Application\DTO\SalesTotals;
use Carbon\CarbonImmutable;

/**
 * Order's exported read model for reporting, and the only way into it.
 *
 * The Reporting module composes a profit report out of this and Finance's
 * equivalent rather than querying `orders` and `order_items` itself, which
 * would couple it to this module's schema at the database and break the
 * boundary CLAUDE.md section 3 draws. It also keeps "which orders count as
 * sales" in one place: here, beside the state machine that produced them.
 */
interface ProvidesSalesTotals
{
    /**
     * Sales placed in `[from, to)` - the same half-open window the admin order
     * list filters on, so the two can never disagree about an order placed on
     * the boundary.
     *
     * Only orders that count as sales are included: `PENDING_PAYMENT` has no
     * `placed_at` at all and so cannot fall in any window, and `CANCELLED` and
     * `EXPIRED` are not sales.
     */
    public function forRange(string $storeId, CarbonImmutable $from, CarbonImmutable $to): SalesTotals;
}
