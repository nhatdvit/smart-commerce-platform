<?php

declare(strict_types=1);

namespace App\Modules\Menu\Application;

use App\Modules\Menu\Application\Contract\ManagesMenuPortions;
use App\Modules\Menu\Domain\Contract\MenuRepository;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * Menu's implementation of {@see ManagesMenuPortions}.
 *
 * Every item is read under a row lock before it is changed, so two customers
 * ordering the last portion at the same moment cannot both get it: the second
 * waits for the first to commit, then sees zero and is refused. That is the
 * guard against overselling CLAUDE.md section 6 asks for - the database is the
 * authority, not a cache or a check made earlier in the request.
 *
 * Not audited line by line: the order that took or returned the portions is
 * itself the record (its lines, its status history), and an audit row per dish
 * per order would bury the entries that matter.
 *
 * Runs inside the caller's transaction and opens none of its own.
 */
final readonly class AdjustMenuPortions implements ManagesMenuPortions
{
    public function __construct(private MenuRepository $menus) {}

    public function take(string $storeId, array $portionsByMenuItem): array
    {
        $portionsByMenuItem = $this->positiveOnly($portionsByMenuItem);
        $locked = $this->menus->lockItemsInStore($storeId, array_keys($portionsByMenuItem));
        $taken = [];

        foreach ($portionsByMenuItem as $menuItemId => $portions) {
            $item = $locked[$menuItemId] ?? null;

            if ($item === null) {
                // Priced a moment ago, gone now: taken off the menu between the
                // cart and the checkout. Refusing is the only honest answer.
                throw new BusinessRuleViolation(
                    ErrorCode::MenuUnavailable,
                    'An item in the cart is no longer on the menu',
                    [['field' => 'items', 'message' => 'Một món trong giỏ không còn trong thực đơn.']],
                );
            }

            if (! $item->isCounted()) {
                continue;
            }

            $this->menus->saveItemAvailability($storeId, $item->withPortionsTaken($portions));
            $taken[$menuItemId] = $portions;
        }

        return $taken;
    }

    public function giveBack(string $storeId, array $portionsByMenuItem): void
    {
        $portionsByMenuItem = $this->positiveOnly($portionsByMenuItem);
        $locked = $this->menus->lockItemsInStore($storeId, array_keys($portionsByMenuItem));

        foreach ($portionsByMenuItem as $menuItemId => $portions) {
            $item = $locked[$menuItemId] ?? null;

            if ($item === null || ! $item->isCounted()) {
                continue;
            }

            $this->menus->saveItemAvailability($storeId, $item->withPortionsGivenBack($portions));
        }
    }

    /**
     * @param  array<string, int>  $portionsByMenuItem
     * @return array<string, int>
     */
    private function positiveOnly(array $portionsByMenuItem): array
    {
        return array_filter($portionsByMenuItem, static fn (int $portions): bool => $portions > 0);
    }
}
