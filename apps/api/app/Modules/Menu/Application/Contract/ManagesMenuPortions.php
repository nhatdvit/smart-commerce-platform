<?php

declare(strict_types=1);

namespace App\Modules\Menu\Application\Contract;

/**
 * Counting today's portions down when a customer orders, and back up when
 * that order never gets served.
 *
 * Exported for Order, the only module that decides when a portion is spoken
 * for or released; it reaches the menu's counts through this and never through
 * the `menu_items` table (CLAUDE.md section 3). Both methods lock the rows they
 * touch, so they belong inside the caller's transaction: a count taken and an
 * order written must commit together or not at all.
 */
interface ManagesMenuPortions
{
    /**
     * Takes portions off the given items, refusing the whole request if any
     * counted item cannot cover it.
     *
     * Items that are not counted (a bottled drink) are not touched and do not
     * appear in the answer, so the caller records exactly what it will have to
     * hand back and nothing more.
     *
     * @param  array<string, int>  $portionsByMenuItem  menu item id => portions wanted
     * @return array<string, int> menu item id => portions actually taken
     *
     * @throws \App\Shared\Domain\Exception\BusinessRuleViolation OUT_OF_STOCK when a counted item is short
     */
    public function take(string $storeId, array $portionsByMenuItem): array;

    /**
     * Hands portions back to the given items.
     *
     * An item that has since left the menu, or stopped being counted, is
     * skipped: there is no count left for the portions to rejoin.
     *
     * @param  array<string, int>  $portionsByMenuItem  menu item id => portions to return
     */
    public function giveBack(string $storeId, array $portionsByMenuItem): void;
}
