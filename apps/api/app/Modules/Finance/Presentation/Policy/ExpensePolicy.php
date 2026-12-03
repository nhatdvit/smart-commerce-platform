<?php

declare(strict_types=1);

namespace App\Modules\Finance\Presentation\Policy;

use App\Modules\Finance\Domain\Entity\Expense;
use App\Modules\Identity\Application\Contract\ChecksStorePermissions;
use App\Modules\Store\Application\StoreContext;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who may see and record what the shop spends.
 *
 * Both halves of the rule every time: the role has to carry the permission,
 * and the grant has to apply to the store this request resolved to
 * (CLAUDE.md section 8). `update` and `delete` additionally check that the
 * expense in hand belongs to that store - the check a route-level guard
 * cannot make.
 *
 * Neither grant reaches a cashier or the kitchen. What the shop pays in rent
 * and wages is not counter information, and KITCHEN_STAFF is defined in the
 * seeder as having no pricing access at all.
 */
final readonly class ExpensePolicy
{
    public function __construct(
        private ChecksStorePermissions $permissions,
        private StoreContext $storeContext,
    ) {}

    public function viewAny(Authenticatable $user): bool
    {
        return $this->allows($user, 'finance.read');
    }

    public function create(Authenticatable $user): bool
    {
        return $this->allows($user, 'finance.manage');
    }

    public function update(Authenticatable $user, Expense $expense): bool
    {
        return $this->allows($user, 'finance.manage')
            && $expense->storeId === $this->storeContext->id();
    }

    public function delete(Authenticatable $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }

    private function allows(Authenticatable $user, string $permission): bool
    {
        $storeId = $this->storeContext->id();

        return $storeId !== null && $this->permissions->allows($user, $permission, $storeId);
    }
}
