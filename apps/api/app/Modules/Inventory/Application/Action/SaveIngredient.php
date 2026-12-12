<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Action;

use App\Modules\Inventory\Application\DTO\IngredientInput;
use App\Modules\Inventory\Domain\Contract\IngredientRepository;
use App\Modules\Inventory\Domain\Entity\Ingredient;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use App\Shared\Domain\Exception\BusinessRuleViolation;
use App\Shared\Domain\ValueObject\DisplayName;
use App\Shared\Presentation\Http\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Creates or edits one ingredient.
 *
 * Create and edit share a class because they share every rule; the only
 * difference is which id is excluded from the duplicate checks. Splitting
 * them produced two drifting copies of the same validation in this codebase
 * before (see `lib/product-form.ts` in the admin app for the same lesson).
 *
 * The uniqueness check and the write are in one transaction, and the database
 * carries the same rule as a partial unique index: two people adding "Thịt
 * gà" at the same moment must not end up with two ingredients answering to
 * one name.
 */
final readonly class SaveIngredient
{
    public function __construct(
        private IngredientRepository $ingredients,
        private RecordsAuditTrail $audit,
    ) {}

    public function handle(string $storeId, IngredientInput $input, ?string $ingredientId = null): Ingredient
    {
        return DB::transaction(function () use ($storeId, $input, $ingredientId): Ingredient {
            // Built first: the entity normalises the name and upper-cases the
            // code, and the duplicate checks have to ask about those forms.
            $draft = Ingredient::create(
                $ingredientId,
                $storeId,
                $input->categoryId,
                $input->code,
                $input->name,
                $input->description,
                $input->type,
                $input->baseUnitId,
                $input->purchaseUnitId,
                $input->minStock,
                $input->maxStock,
                $input->shelfLifeDays,
                $input->storageCondition,
                $input->defaultSupplierId,
                null,
                $input->status,
            );

            if ($this->ingredients->nameExists($storeId, DisplayName::key($draft->name), $ingredientId)) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'This store already has an ingredient with that name',
                    [['field' => 'name', 'message' => 'Kho đã có nguyên liệu trùng tên.']],
                );
            }

            if ($this->ingredients->codeExists($storeId, $draft->code, $ingredientId)) {
                throw new BusinessRuleViolation(
                    ErrorCode::ValidationFailed,
                    'This store already has an ingredient with that code',
                    [['field' => 'code', 'message' => 'Kho đã có nguyên liệu trùng mã.']],
                );
            }

            $saved = $ingredientId === null
                ? $this->ingredients->create($draft)
                : $this->ingredients->update($ingredientId, $draft);

            $this->audit->record(
                AuditEntry::for(
                    $ingredientId === null ? 'inventory.ingredient.create' : 'inventory.ingredient.update',
                    'ingredient',
                    (string) $saved->id,
                    [
                        'code' => $saved->code,
                        'name' => $saved->name,
                        'type' => $saved->type->value,
                        'status' => $saved->status->value,
                    ],
                )->inStore($storeId),
            );

            return $saved;
        });
    }
}
