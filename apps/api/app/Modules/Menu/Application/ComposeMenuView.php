<?php

declare(strict_types=1);

namespace App\Modules\Menu\Application;

use App\Modules\Catalog\Application\Contract\ProvidesProductModifiers;
use App\Modules\Catalog\Application\Contract\ProvidesVariantSnapshots;
use App\Modules\Catalog\Application\DTO\VariantSnapshot;
use App\Modules\Menu\Application\DTO\MenuItemView;
use App\Modules\Menu\Application\DTO\MenuView;
use App\Modules\Menu\Domain\Entity\Menu;
use App\Modules\Menu\Domain\Entity\MenuItem;

/**
 * Joins a menu to the catalog facts needed to show it.
 *
 * Two calls to Catalog's exported read models for the whole menu - the
 * variants, then the modifier groups of the products they belong to - rather
 * than one pair per item, and through the contracts rather than by joining
 * the catalog's tables (CLAUDE.md section 3).
 *
 * It also applies the rule that makes archiving a product a complete removal:
 * an item whose variant or product is no longer listable is dropped from the
 * view. Without it, "delete this dish" would leave the dish on the menu,
 * priced and apparently for sale.
 *
 * Modifier groups are read here rather than in each caller so that the
 * storefront and checkout see the same answer: `PriceOrderLines` prices a
 * basket against these very views, which is what stops the toppings a
 * customer was shown and the toppings they are charged for from disagreeing.
 */
final readonly class ComposeMenuView
{
    public function __construct(
        private ProvidesVariantSnapshots $catalog,
        private ProvidesProductModifiers $modifiers,
    ) {}

    public function forMenu(string $storeId, Menu $menu): MenuView
    {
        $snapshots = $this->catalog->forStore(
            $storeId,
            array_values(array_map(static fn (MenuItem $item): string => $item->variantId, $menu->items)),
        );

        $listable = [];

        foreach ($menu->items as $item) {
            $snapshot = $snapshots[$item->variantId] ?? null;

            if ($snapshot === null || ! $snapshot->isListable) {
                continue;
            }

            $listable[] = [$item, $snapshot];
        }

        $groups = $this->modifiersFor($storeId, array_map(
            static fn (array $pair): VariantSnapshot => $pair[1],
            $listable,
        ));

        $views = [];

        foreach ($listable as [$item, $snapshot]) {
            $views[] = new MenuItemView($item, $snapshot, $groups[$snapshot->productId] ?? []);
        }

        return new MenuView($menu, $views);
    }

    /**
     * The same for several menus, still in one call to each read model.
     *
     * @param  list<Menu>  $menus
     * @return list<MenuView>
     */
    public function forMenus(string $storeId, array $menus): array
    {
        $variantIds = [];

        foreach ($menus as $menu) {
            foreach ($menu->items as $item) {
                $variantIds[] = $item->variantId;
            }
        }

        $snapshots = $this->catalog->forStore($storeId, array_values(array_unique($variantIds)));

        /** @var list<VariantSnapshot> $listed */
        $listed = [];

        foreach ($snapshots as $snapshot) {
            if ($snapshot->isListable) {
                $listed[] = $snapshot;
            }
        }

        $groups = $this->modifiersFor($storeId, $listed);
        $views = [];

        foreach ($menus as $menu) {
            $items = [];

            foreach ($menu->items as $item) {
                $snapshot = $snapshots[$item->variantId] ?? null;

                if ($snapshot === null || ! $snapshot->isListable) {
                    continue;
                }

                $items[] = new MenuItemView($item, $snapshot, $groups[$snapshot->productId] ?? []);
            }

            $views[] = new MenuView($menu, $items);
        }

        return $views;
    }

    /**
     * Modifier groups for the products these variants belong to.
     *
     * Keyed by PRODUCT id, because that is what carries them: "Chả ốc 250g"
     * and "Chả ốc 1kg" are two variants of one dish and ask the same
     * questions. Deduplicated first, so a dish with three packaged weights
     * is asked about once.
     *
     * @param  list<VariantSnapshot>  $snapshots
     * @return array<string, list<\App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot>>
     */
    private function modifiersFor(string $storeId, array $snapshots): array
    {
        $productIds = array_values(array_unique(array_map(
            static fn (VariantSnapshot $snapshot): string => $snapshot->productId,
            $snapshots,
        )));

        return $this->modifiers->forStore($storeId, $productIds);
    }
}
