<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Action;

use App\Modules\Catalog\Application\DTO\ModifierGroupInput;
use App\Modules\Catalog\Application\ModifierGroupDraftFactory;
use App\Modules\Catalog\Domain\Contract\ModifierGroupRepository;
use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Updates a modifier group, including retiring it.
 *
 * Renaming or repricing a topping changes what is offered from now on; it
 * never rewrites an order, because `order_item_modifiers` holds its own
 * snapshot of the group name, the option name and what was charged, exactly
 * as order lines do (CLAUDE.md section 6).
 *
 * "Delete" arrives here as `status: ARCHIVED`. There is no hard delete: the
 * row stays, a receipt that sold it stays readable, and the menu stops
 * offering it because the exported read model leaves archived rows out.
 */
final readonly class UpdateModifierGroup
{
    public function __construct(
        private ModifierGroupRepository $groups,
        private ModifierGroupDraftFactory $drafts,
        private RecordsAuditTrail $audit,
    ) {}

    public function handle(string $storeId, string $groupId, ModifierGroupInput $input): ModifierGroup
    {
        return DB::transaction(function () use ($storeId, $groupId, $input): ModifierGroup {
            $existing = $this->groups->findInStore($storeId, $groupId);

            if ($existing === null) {
                // Not "403 wrong store": whether a group exists elsewhere is
                // not information this store is entitled to (CLAUDE.md section 8).
                throw new BusinessRuleViolation(
                    ErrorCode::ResourceNotFound,
                    'Modifier group not found',
                );
            }

            $group = $this->groups->update(
                $groupId,
                $this->drafts->build($storeId, $groupId, $input, $existing),
            );

            $this->audit->record(
                AuditEntry::for('catalog.modifier_group.update', 'modifier_group', $groupId, [
                    'name' => ['from' => $existing->name, 'to' => $group->name],
                    'status' => ['from' => $existing->status->value, 'to' => $group->status->value],
                    'options' => ['from' => count($existing->options), 'to' => count($group->options)],
                ])->inStore($storeId),
            );

            return $group;
        });
    }
}
