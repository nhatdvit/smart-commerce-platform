<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Policy;

use App\Modules\Identity\Application\Contract\ChecksStorePermissions;
use App\Modules\Inventory\Domain\Entity\Ingredient;
use App\Modules\Store\Application\StoreContext;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who may read and change what the shop stocks.
 *
 * Both halves of the rule every time: the role has to carry the permission,
 * and the grant has to apply to the store this request resolved to
 * (CLAUDE.md section 8). `update` additionally checks the ingredient in hand
 * belongs to that store - the check a route-level guard cannot make.
 *
 * `inventory.read` reaches the kitchen, deliberately: staff need to see what
 * is on the shelf to cook. `inventory.cost.read` does not, because
 * KITCHEN_STAFF is defined in the seeder as having no pricing access at all,
 * and what an ingredient cost is pricing.
 */
final readonly class IngredientPolicy
{
    public function __construct(
        private ChecksStorePermissions $permissions,
        private StoreContext $storeContext,
    ) {}

    public function viewAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'inventory.read');
    }

    public function create(Authenticatable $user): bool
    {
        return $this->allows($user, 'inventory.manage');
    }

    public function update(Authenticatable $user, Ingredient $ingredient): bool
    {
        return $this->allows($user, 'inventory.manage')
            && $ingredient->storeId === $this->storeContext->id();
    }

    /** Whether this viewer may see money: costs, values, what was paid. */
    public function viewCost(Authenticatable $user): bool
    {
        return $this->allows($user, 'inventory.cost.read');
    }

    private function allows(Authenticatable $user, string $permission): bool
    {
        $storeId = $this->storeContext->id();

        return $storeId !== null && $this->permissions->allows($user, $permission, $storeId);
    }
}
