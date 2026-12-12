<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Http\Request;

use App\Modules\Catalog\Application\DTO\ProductInput;
use App\Modules\Catalog\Application\DTO\VariantInput;
use App\Modules\Catalog\Domain\Contract\ProductRepository;
use App\Modules\Catalog\Domain\Enum\CatalogStatus;
use App\Modules\Catalog\Domain\ValueObject\ProductAttributes;
use App\Modules\Store\Application\StoreContext;
use App\Shared\Domain\ValueObject\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the `ProductRequest` payload for both create and update.
 *
 * One class for both, because the designed contract has one request schema for
 * both and a rule that holds on create but not on update is not a rule.
 *
 * These limits deliberately mirror the client-side rules in
 * `apps/admin-web/src/lib/product-form.ts`. The client's copy exists to give
 * immediate feedback in the form; this one is the rule, because the server is
 * the only party that cannot be bypassed (CLAUDE.md section 6).
 */
final class SaveProductRequest extends FormRequest
{
    /** Matches MAX_PRICE in the admin form: 100,000,000 dong. */
    public const int MAX_PRICE_AMOUNT = 100_000_000;

    /**
     * The dependencies arrive as method arguments, which the container
     * resolves per request - see AdminProductController on why StoreContext
     * must not be held any longer than that.
     *
     * @return array<string, mixed>
     */
    public function rules(ProductRepository $products, StoreContext $storeContext): array
    {
        $statuses = array_column(CatalogStatus::cases(), 'value');

        return [
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:160', 'regex:/^[a-z0-9-]+$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['required', 'string', Rule::in($statuses)],
            'inventory_tracking' => ['sometimes', 'boolean'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            // A photo from the upload endpoint, echoed back unchanged. A new
            // value must have the shape this API issues; the URL the product
            // already has is accepted as it is.
            'image_url' => $this->imageUrlRules($products, $storeContext),

            // Two ways to say which category, and sending both is a 422 rather
            // than a guess. The pair is checked again in the application layer,
            // which is where the rule belongs for non-HTTP callers.
            'category_id' => ['sometimes', 'nullable', 'uuid', 'prohibits:category_name'],
            'category_name' => ['sometimes', 'nullable', 'string', 'max:120'],

            'attributes' => ['sometimes', 'array'],
            'attributes.ingredients' => ['sometimes', 'array', 'max:60'],
            'attributes.ingredients.*' => ['string', 'max:120'],
            'attributes.allergens' => ['sometimes', 'array', 'max:40'],
            'attributes.allergens.*' => ['string', 'max:120'],
            'attributes.spice_level' => ['sometimes', 'nullable', 'integer', 'between:0,'.ProductAttributes::MAX_SPICE_LEVEL],
            'attributes.tags' => ['sometimes', 'array', 'max:20'],
            'attributes.tags.*' => ['string', 'max:40'],
            'attributes.dietary' => ['sometimes', 'array', 'max:10'],
            'attributes.dietary.*' => ['string', Rule::in(['VEGETARIAN', 'VEGAN', 'HALAL', 'GLUTEN_FREE'])],

            'variants' => ['required', 'array', 'min:1', 'max:50'],
            'variants.*.id' => ['sometimes', 'nullable', 'uuid'],
            'variants.*.sku' => ['sometimes', 'nullable', 'string', 'max:64'],
            'variants.*.name' => ['required', 'string', 'max:160'],
            // Digits only, as a string. A JSON number cannot carry 64-bit dong
            // safely, and the digits-only pattern is what rejects a negative
            // price, "1e3" and "12.50" in one rule (CLAUDE.md section 6).
            'variants.*.base_price_amount' => [
                'required',
                'string',
                'regex:/^[0-9]+$/',
                'numeric',
                'max:'.self::MAX_PRICE_AMOUNT,
            ],
            // Giá vốn: what one portion costs the shop. Optional, and null is
            // meaningful - "nobody has said" is not "free" (CLAUDE.md section
            // 6 on inventing figures). Same digits-only string rule as the
            // price, for the same 64-bit reason.
            'variants.*.cost_price_amount' => [
                'sometimes',
                'nullable',
                'string',
                'regex:/^[0-9]+$/',
                'numeric',
                'max:'.self::MAX_PRICE_AMOUNT,
            ],
            'variants.*.status' => ['required', 'string', Rule::in($statuses)],

            // Which modifier groups this dish asks. Absent means "this edit
            // has nothing to say about them", which is not the same as an
            // empty array - see ProductInput. The ids are checked against
            // this store in the application layer, where that rule also
            // holds for a seeder or an import.
            'modifier_group_ids' => ['sometimes', 'array', 'max:20'],
            'modifier_group_ids.*' => ['uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'variants.*.base_price_amount.regex' => 'Giá bán phải là số nguyên đồng, không âm.',
            'variants.*.base_price_amount.max' => 'Giá bán vượt mức cho phép.',
            'variants.*.cost_price_amount.regex' => 'Giá vốn phải là số nguyên đồng, không âm.',
            'variants.*.cost_price_amount.max' => 'Giá vốn vượt mức cho phép.',
            'name.required' => 'Vui lòng nhập tên món.',
            'image_url.regex' => 'Ảnh phải là ảnh đã tải lên qua hệ thống.',
            'modifier_group_ids.max' => 'Một món chỉ gắn được tối đa 20 nhóm tuỳ chọn.',
            'modifier_group_ids.*.uuid' => 'Nhóm tuỳ chọn không hợp lệ.',
        ];
    }

    /** The validated payload as the use case wants it: enums, Money, no transport types. */
    public function toInput(): ProductInput
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return new ProductInput(
            name: (string) $data['name'],
            status: CatalogStatus::from((string) $data['status']),
            variants: $this->variants($data['variants']),
            slug: $this->nullableString($data['slug'] ?? null),
            categoryId: $this->nullableString($data['category_id'] ?? null),
            categoryName: $this->nullableString($data['category_name'] ?? null),
            description: $this->nullableString($data['description'] ?? null),
            // The admin form has no input for these, and a PUT that dropped
            // what it did not mention would erase them on every price change.
            keepDescription: ! array_key_exists('description', $data),
            inventoryTracking: array_key_exists('inventory_tracking', $data)
                ? (bool) $data['inventory_tracking']
                : null,
            imageUrl: $this->nullableString($data['image_url'] ?? null),
            icon: $this->nullableString($data['icon'] ?? null),
            // has(), not the validated array: sending `{}` clears every
            // attribute, and validated() leaves an empty object out entirely.
            attributes: $this->has('attributes')
                ? ProductAttributes::fromArray((array) ($data['attributes'] ?? []))
                : null,
            // array_key_exists, not isset: an explicitly sent empty array
            // means "detach every group" and must reach the use case as [],
            // while an absent key means "keep what is stored" and must reach
            // it as null. `isset` cannot tell those two apart.
            modifierGroupIds: array_key_exists('modifier_group_ids', $data)
                ? array_values(array_map(strval(...), (array) $data['modifier_group_ids']))
                : null,
        );
    }

    /**
     * A NEW photo has to be one the upload endpoint issued, so a product cannot
     * be made to point at someone else's host, which would turn a menu into a
     * beacon for whoever owns it.
     *
     * The URL the product already has passes as it is. The form echoes it back
     * on every save and archive, and not every stored one came from an upload -
     * the demo seeder writes `/assets/...` - so holding an unchanged value to
     * the rule made those dishes impossible to edit at all.
     *
     * @return list<string>
     */
    private function imageUrlRules(ProductRepository $products, StoreContext $storeContext): array
    {
        $rules = ['sometimes', 'nullable', 'string', 'max:500'];
        $productId = $this->route('product');
        $sent = $this->input('image_url');

        // Looked up in this store only: another store's product has no stored
        // URL here.
        if (
            is_string($productId)
            && is_string($sent)
            && $products->findInStore($storeContext->require()->id, $productId)?->imageUrl === $sent
        ) {
            return $rules;
        }

        $rules[] = 'regex:#^/api/v1/media/products/[0-9a-f-]{36}/[0-9a-f-]{36}\.(jpg|png|webp)$#';

        return $rules;
    }

    /**
     * @return list<VariantInput>
     */
    private function variants(mixed $variants): array
    {
        $parsed = [];
        /** @var array<int, array<string, mixed>> $rows */
        $rows = array_values((array) $variants);

        foreach ($rows as $index => $variant) {
            $cost = $this->nullableString($variant['cost_price_amount'] ?? null);

            $parsed[] = new VariantInput(
                id: $this->nullableString($variant['id'] ?? null),
                sku: $this->nullableString($variant['sku'] ?? null),
                name: (string) $variant['name'],
                basePrice: Money::fromString((string) $variant['base_price_amount']),
                status: CatalogStatus::from((string) $variant['status']),
                sortOrder: $index,
                costPrice: $cost === null ? null : Money::fromString($cost),
                keepCostPrice: ! array_key_exists('cost_price_amount', $variant),
                keepSku: ! array_key_exists('sku', $variant),
            );
        }

        return $parsed;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
