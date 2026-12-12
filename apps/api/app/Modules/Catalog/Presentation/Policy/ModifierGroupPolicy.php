<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Policy;

use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Modules\Identity\Application\Contract\ChecksStorePermissions;
use App\Modules\Store\Application\StoreContext;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who may read and change modifier groups.
 *
 * The same two-part rule {@see ProductPolicy} applies, and the same
 * permissions: a topping is catalog master data, so anyone who may manage
 * the catalogue may manage its toppings. Both halves, every time (CLAUDE.md
 * section 8):
 *
 *   1. the role has to carry the permission, and
 *   2. the grant has to apply to the store this request resolved to.
 *
 * The `store.can` middleware guards the ROUTE; this guards the OBJECT, which
 * is what catches a group id from another store arriving on a route the
 * caller is otherwise allowed to use.
 */
final readonly class ModifierGroupPolicy
{
    public function __construct(
        private ChecksStorePermissions $permissions,
        private StoreContext $storeContext,
    ) {}

    public function viewAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'catalog.read');
    }

    public function create(Authenticatable $user): bool
    {
        return $this->allows($user, 'catalog.manage');
    }

    public function update(Authenticatable $user, ModifierGroup $group): bool
    {
        return $this->allows($user, 'catalog.manage')
            && $group->storeId === $this->storeContext->id();
    }

    /** Whether this viewer may see what a topping costs the shop. */
    public function viewCost(Authenticatable $user): bool
    {
        return $this->allows($user, 'inventory.cost.read');
    }

    private function allows(Authenticatable $user, string $permission): bool
    {
        $storeId = $this->storeContext->id();

        // No store context means the route is misconfigured. Refusing is the
        // only safe reading: a permission with no store to apply to is not a
        // permission.
        return $storeId !== null && $this->permissions->allows($user, $permission, $storeId);
    }
}
