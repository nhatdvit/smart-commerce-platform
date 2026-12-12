<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Application\DTO\ModifierGroupInput;
use App\Modules\Catalog\Application\DTO\ModifierOptionInput;
use App\Modules\Catalog\Domain\Contract\ModifierGroupRepository;
use App\Modules\Catalog\Domain\Entity\ModifierGroup;
use App\Modules\Catalog\Domain\Entity\ModifierOption;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\Money;
use App\Shared\Presentation\Http\ErrorCode;

/**
 * Turns a modifier-group write into a validated domain group.
 *
 * Shared by create and update, like {@see ProductDraftFactory} and for the
 * same reason: a rule that only holds on one of the two paths is a rule that
 * does not hold. It runs the one check that needs to see the rest of the
 * store - the duplicate name - and carries forward a cost the write did not
 * mention.
 */
final readonly class ModifierGroupDraftFactory
{
    public function __construct(private ModifierGroupRepository $groups) {}

    /**
     * @param  string|null  $groupId  the group being edited, or null when creating
     * @param  ModifierGroup|null  $existing  the stored group, whose costs an
     *                                        edit that does not mention them must keep
     */
    public function build(
        string $storeId,
        ?string $groupId,
        ModifierGroupInput $input,
        ?ModifierGroup $existing = null,
    ): ModifierGroup {
        /** @var array<string, Money|null> $storedCosts */
        $storedCosts = [];

        foreach ($existing->options ?? [] as $option) {
            if ($option->id !== null) {
                $storedCosts[$option->id] = $option->costPrice;
            }
        }

        $name = trim($input->name);

        if ($this->groups->liveNameExists($storeId, $name, $groupId)) {
            throw new BusinessRuleViolation(
                ErrorCode::ValidationFailed,
                'This store already has a modifier group with that name',
                [['field' => 'name', 'message' => 'Cửa hàng đã có nhóm tuỳ chọn cùng tên.']],
            );
        }

        return ModifierGroup::create(
            $groupId,
            $storeId,
            $name,
            $input->helpText,
            $input->minSelect,
            $input->maxSelect,
            $input->status,
            $input->sortOrder,
            array_map(
                static fn (ModifierOptionInput $option): ModifierOption => ModifierOption::create(
                    $option->id,
                    $option->name,
                    $option->priceDelta,
                    $option->isAvailable,
                    $option->status,
                    $option->sortOrder,
                    $option->keepCostPrice
                        ? ($storedCosts[$option->id ?? ''] ?? null)
                        : $option->costPrice,
                ),
                $input->options,
            ),
        );
    }
}
