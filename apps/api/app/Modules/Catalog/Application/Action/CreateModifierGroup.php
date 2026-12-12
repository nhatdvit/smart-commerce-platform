<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Action;

use App\Modules\Catalog\Application\DTO\ModifierGroupInput;
use App\Modules\Catalog\Application\ModifierGroupDraftFactory;
use App\Modules\Catalog\Domain\Contract\ModifierGroupRepository;
use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * Creates a modifier group and its options.
 *
 * Creating a group offers nothing to anybody: a product has to attach it
 * before a customer is ever asked. That separation mirrors product and menu -
 * master data here, what is actually sold decided elsewhere.
 */
final readonly class CreateModifierGroup
{
    public function __construct(
        private ModifierGroupRepository $groups,
        private ModifierGroupDraftFactory $drafts,
        private RecordsAuditTrail $audit,
    ) {}

    public function handle(string $storeId, ModifierGroupInput $input): ModifierGroup
    {
        // The duplicate-name check and the insert have to see the same state,
        // or two requests a millisecond apart both pass it. The partial
        // unique index is the backstop; the transaction is what makes the
        // check mean anything (CLAUDE.md section 16).
        return DB::transaction(function () use ($storeId, $input): ModifierGroup {
            $group = $this->groups->create($this->drafts->build($storeId, null, $input));

            $this->audit->record(
                AuditEntry::for('catalog.modifier_group.create', 'modifier_group', (string) $group->id, [
                    'name' => $group->name,
                    'status' => $group->status->value,
                    'options' => count($group->options),
                    'min_select' => $group->minSelect,
                    'max_select' => $group->maxSelect,
                ])->inStore($storeId),
            );

            return $group;
        });
    }
}
