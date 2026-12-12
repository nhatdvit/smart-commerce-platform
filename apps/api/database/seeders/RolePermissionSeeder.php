<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Domain\Enum\RoleScope;
use App\Modules\Identity\Infrastructure\Persistence\Model\Permission;
use App\Modules\Identity\Infrastructure\Persistence\Model\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Reference data: the permission catalogue and the five admin roles.
 *
 * Safe in every environment including production, because this is reference
 * data rather than demo data, and it is idempotent: re-running it reconciles
 * the grants instead of duplicating them.
 *
 * The grant set per role is replaced on each run, so deleting a permission from
 * this file actually revokes it rather than leaving a stale grant behind.
 */
final class RolePermissionSeeder extends Seeder
{
    /** @var list<array{code: string, description: string}> */
    private const array PERMISSIONS = [
        ['code' => 'store.read', 'description' => 'View store profile and settings'],
        ['code' => 'store.update', 'description' => 'Update store profile, hours and settings'],
        ['code' => 'store.member.manage', 'description' => 'Add, remove and re-role staff members'],
        ['code' => 'catalog.read', 'description' => 'View categories, products and variants'],
        ['code' => 'catalog.manage', 'description' => 'Create and update catalog master data'],
        ['code' => 'menu.read', 'description' => 'View menus, schedules and availability'],
        ['code' => 'menu.manage', 'description' => 'Publish menus, prices, schedules and sold-out state'],
        ['code' => 'inventory.read', 'description' => 'View daily portions and stock movements'],
        ['code' => 'inventory.manage', 'description' => 'Adjust daily capacity and correct stock'],
        // Split from inventory.read on purpose: the kitchen needs to see what
        // is on the shelf to cook, but KITCHEN_STAFF is defined below as
        // having no pricing access, and what an ingredient cost is pricing.
        ['code' => 'inventory.cost.read', 'description' => 'View ingredient costs and stock valuation'],
        ['code' => 'order.read', 'description' => 'View orders and order history'],
        ['code' => 'order.transition', 'description' => 'Advance or cancel an order status'],
        ['code' => 'kitchen.operate', 'description' => 'Work the kitchen queue: preparing and ready'],
        ['code' => 'payment.read', 'description' => 'View payments and the reconciliation queue'],
        ['code' => 'payment.confirm', 'description' => 'Mark a payment PAID after verifying receipt'],
        ['code' => 'payment.bank-account.manage', 'description' => 'Change the store receiving bank account'],
        ['code' => 'promotion.read', 'description' => 'View discount codes and their usage'],
        ['code' => 'promotion.manage', 'description' => 'Create, edit and retire discount codes'],
        ['code' => 'loyalty.read', 'description' => "View members' points and the reward catalogue"],
        ['code' => 'loyalty.redeem', 'description' => "Spend a member's points on a reward"],
        ['code' => 'loyalty.manage', 'description' => 'Manage the reward catalogue and the earning rate'],
        // What the shop spends outside the kitchen: rent, wages, utilities.
        // Split from report.read because reading a profit figure and being
        // able to change the costs it is built from are different levels of
        // trust (CLAUDE.md section 8).
        ['code' => 'finance.read', 'description' => 'View recorded operating expenses'],
        ['code' => 'finance.manage', 'description' => 'Record and correct operating expenses'],
        ['code' => 'report.read', 'description' => 'View sales, profit and operational reports'],
        ['code' => 'audit.read', 'description' => 'Read the audit log'],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::query()->updateOrCreate(
                ['code' => $permission['code']],
                ['description' => $permission['description']],
            );
        }

        $permissionIds = Permission::query()->pluck('id', 'code');

        foreach ($this->roles() as $definition) {
            /** @var Role $role */
            $role = Role::query()->updateOrCreate(
                ['code' => $definition['code']],
                [
                    'name' => $definition['name'],
                    'scope' => $definition['scope'],
                    'description' => $definition['description'],
                ],
            );

            $grants = [];

            foreach ($definition['permissions'] as $code) {
                $id = $permissionIds[$code] ?? null;

                if ($id !== null) {
                    $grants[] = [
                        'role_id' => $role->id,
                        'permission_id' => $id,
                        'created_at' => now(),
                    ];
                }
            }

            // Replace the whole set atomically, so a partial failure cannot
            // leave a role holding half its permissions.
            DB::transaction(static function () use ($role, $grants): void {
                DB::table('role_permissions')->where('role_id', $role->id)->delete();

                if ($grants !== []) {
                    DB::table('role_permissions')->insert($grants);
                }
            });
        }
    }

    /**
     * Role to permission mapping.
     *
     * STORE_MANAGER deliberately lacks payment.bank-account.manage: changing
     * where money lands is an owner-level action (CLAUDE.md §6).
     * CASHIER reads discount codes to apply one at the counter but cannot
     * create them: inventing a discount is deciding to give money away.
     * KITCHEN_STAFF sees no payment or pricing data at all.
     * Neither CASHIER nor KITCHEN_STAFF holds finance.read: what the shop pays
     * in rent and wages is not information a counter shift needs.
     *
     * @return list<array{code: string, name: string, scope: string, description: string, permissions: list<string>}>
     */
    private function roles(): array
    {
        $everything = array_column(self::PERMISSIONS, 'code');

        return [
            [
                'code' => 'SUPER_ADMIN',
                'name' => 'Super administrator',
                'scope' => RoleScope::Global->value,
                'description' => 'Platform-wide administration across every store',
                'permissions' => $everything,
            ],
            [
                'code' => 'STORE_OWNER',
                'name' => 'Store owner',
                'scope' => RoleScope::Store->value,
                'description' => 'Full control of one store, including bank account and staff',
                'permissions' => $everything,
            ],
            [
                'code' => 'STORE_MANAGER',
                'name' => 'Store manager',
                'scope' => RoleScope::Store->value,
                'description' => 'Day-to-day operations. Cannot change the receiving bank account.',
                'permissions' => [
                    'store.read',
                    'catalog.read',
                    'catalog.manage',
                    'menu.read',
                    'menu.manage',
                    'inventory.read',
                    'inventory.manage',
                    'inventory.cost.read',
                    'order.read',
                    'order.transition',
                    'kitchen.operate',
                    'payment.read',
                    'payment.confirm',
                    // Discounts are money given away, which a manager may
                    // decide; a cashier may not (see the CASHIER grants).
                    'promotion.read',
                    'promotion.manage',
                    // The reward catalogue and the earning rate are the same
                    // kind of decision as a discount code - a manager's call,
                    // not a cashier's.
                    'loyalty.read',
                    'loyalty.redeem',
                    'loyalty.manage',
                    // A manager books the electricity bill and the day's
                    // wages - the same level of trust as deciding a discount,
                    // which they already hold above. The owner can see who
                    // entered what in the audit trail either way.
                    'finance.read',
                    'finance.manage',
                    'report.read',
                ],
            ],
            [
                'code' => 'CASHIER',
                'name' => 'Cashier',
                'scope' => RoleScope::Store->value,
                'description' => 'Takes orders and confirms cash or verified bank receipts',
                'permissions' => [
                    'store.read',
                    'menu.read',
                    'order.read',
                    'order.transition',
                    'payment.read',
                    'payment.confirm',
                    // Reads codes to apply one at the counter, but cannot
                    // invent a discount: that is the manager's decision.
                    'promotion.read',
                    // Looks up a member's balance and hands over a reward at
                    // the counter, same trust level as collecting cash - but
                    // cannot add rewards or change the earning rate.
                    'loyalty.read',
                    'loyalty.redeem',
                ],
            ],
            [
                'code' => 'KITCHEN_STAFF',
                'name' => 'Kitchen staff',
                'scope' => RoleScope::Store->value,
                'description' => 'Works the kitchen queue only. No payment or pricing access.',
                'permissions' => [
                    'menu.read',
                    'order.read',
                    'kitchen.operate',
                    'inventory.read',
                ],
            ],
        ];
    }
}
