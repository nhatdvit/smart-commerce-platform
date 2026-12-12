<?php

declare(strict_types=1);

namespace App\Modules\Menu\Application\DTO;

use App\Modules\Catalog\Application\DTO\ModifierGroupSnapshot;
use App\Modules\Catalog\Application\DTO\VariantSnapshot;
use App\Modules\Menu\Domain\Entity\MenuItem;

/** A menu item together with the catalog facts needed to show it. */
final readonly class MenuItemView
{
    /**
     * @param  list<ModifierGroupSnapshot>  $modifierGroups  the questions this
     *                                                       dish asks, in attachment order - a product-level fact, so every
     *                                                       variant of a dish carries the same list
     */
    public function __construct(
        public MenuItem $item,
        public VariantSnapshot $variant,
        public array $modifierGroups = [],
    ) {}

    /**
     * One of this dish's groups by id, or null when it asks no such question.
     *
     * Checkout's way in: a basket names option ids, and this is what says
     * which group each belongs to - and so whether the dish offers it at all.
     */
    public function modifierGroup(string $groupId): ?ModifierGroupSnapshot
    {
        foreach ($this->modifierGroups as $group) {
            if ($group->groupId === $groupId) {
                return $group;
            }
        }

        return null;
    }
}
