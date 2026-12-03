<?php

declare(strict_types=1);

namespace App\Modules\Finance\Application\Contract;

use App\Modules\Finance\Application\DTO\ExpenseTotals;
use Carbon\CarbonImmutable;

/**
 * Finance's exported read model, and the only way into it from outside.
 *
 * The Reporting module composes a profit report out of this and Order's
 * equivalent, rather than querying the expenses table itself - which would
 * couple the two at the database and break the boundary CLAUDE.md section 3
 * draws. It also means the allocation rule lives in exactly one place: whoever
 * asks gets a figure already apportioned to their window.
 */
interface ProvidesExpenseTotals
{
    /**
     * What this store spent over the civil window `from`..`to`, both ends
     * inclusive, with each spread expense charged only its share of the days.
     *
     * The dates are civil dates in the STORE's calendar. The caller converts
     * its instants once, because only it knows which store's day it means.
     */
    public function forRange(string $storeId, CarbonImmutable $from, CarbonImmutable $to): ExpenseTotals;
}
