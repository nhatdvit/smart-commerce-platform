<?php

declare(strict_types=1);

namespace App\Modules\Store\Application\Action;

use App\Modules\Store\Application\DTO\StoreProfileInput;
use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use App\Shared\Application\Audit\AuditEntry;
use App\Shared\Application\Contract\RecordsAuditTrail;
use Illuminate\Support\Facades\DB;

/**
 * Records how to reach the shop: phone, email, address and social links.
 *
 * Audited, which is the part worth explaining. None of this is money and none
 * of it is private - it is what the storefront puts in its footer. But it is
 * exactly what a customer uses to decide they are talking to the real shop,
 * so a changed Zalo link or receiving phone number is a change somebody may
 * later need to account for. The trail carries before/after for each field
 * that actually moved, and nothing for the ones that did not, so reading it
 * answers "who changed the Facebook page, and when".
 *
 * A whole-profile replacement, never a patch: see {@see StoreProfileInput}.
 */
final readonly class UpdateStoreProfile
{
    public function __construct(
        private RecordsAuditTrail $audit,
    ) {}

    /**
     * The actor is not a parameter: {@see \App\Shared\Infrastructure\Audit\DatabaseAuditTrail}
     * resolves the signed-in user itself, and this action is only ever reached
     * from a `auth:sanctum` route, so there is no second caller to pass one.
     */
    public function handle(Store $store, StoreProfileInput $input): Store
    {
        $attributes = [
            'phone' => $this->clean($input->phone),
            'email' => $this->clean($input->email),
            'address' => $this->clean($input->address),
            'address_note' => $this->clean($input->addressNote),
            'facebook_url' => $this->clean($input->facebookUrl),
            'zalo_url' => $this->clean($input->zaloUrl),
            'tiktok_url' => $this->clean($input->tiktokUrl),
            'instagram_url' => $this->clean($input->instagramUrl),
            'youtube_url' => $this->clean($input->youtubeUrl),
        ];

        return DB::transaction(function () use ($store, $attributes): Store {
            $changes = $this->changedFields($store, $attributes);

            $store->fill($attributes);
            $store->save();

            // Nothing moved, so nothing to account for: an audit trail full of
            // "opened the form and pressed save" rows is one nobody reads.
            if ($changes !== []) {
                $this->audit->record(
                    AuditEntry::for('store.profile.update', 'store', $store->id, $changes)
                        ->inStore($store->id),
                );
            }

            return $store->refresh();
        });
    }

    /** Trimmed, and an emptied box stored as NULL rather than `''`. */
    private function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Before and after, for the fields that moved only.
     *
     * @param  array<string, string|null>  $attributes
     * @return array<string, array{before: string|null, after: string|null}>
     */
    private function changedFields(Store $store, array $attributes): array
    {
        $changes = [];

        foreach ($attributes as $field => $after) {
            /** @var string|null $before */
            $before = $store->getAttribute($field);

            if ($before !== $after) {
                $changes[$field] = ['before' => $before, 'after' => $after];
            }
        }

        return $changes;
    }
}
