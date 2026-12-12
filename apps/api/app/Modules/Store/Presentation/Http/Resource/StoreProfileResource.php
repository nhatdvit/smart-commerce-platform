<?php

declare(strict_types=1);

namespace App\Modules\Store\Presentation\Http\Resource;

use App\Modules\Store\Infrastructure\Persistence\Model\Store;
use App\Shared\Presentation\Http\IsoTimestamp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The `StoreProfile` schema: how to reach the shop.
 *
 * One shape for both readers. The admin form opens against it and the public
 * storefront renders it, and they are the same fields because there is
 * nothing here a customer may not see - it is the shop's own shop window.
 * The one difference is `updated_at`, which only the admin read asks for:
 * "when was this last touched" is an operator's question, and a storefront
 * footer that carried it would invite a customer to read staleness into a
 * phone number that never needed changing.
 *
 * @property-read Store $resource
 */
final class StoreProfileResource extends JsonResource
{
    public function __construct(Store $resource, private readonly bool $withTimestamp = false)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $store = $this->resource;

        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'timezone' => $store->timezone,
            'phone' => $store->phone,
            'email' => $store->email,
            'address' => $store->address,
            'address_note' => $store->address_note,
            // Absolute http(s) URLs or null, guaranteed by a CHECK constraint
            // as well as by the Form Request, so a client may use one as an
            // href directly (see the migration's own note).
            'social' => [
                'facebook_url' => $store->facebook_url,
                'zalo_url' => $store->zalo_url,
                'tiktok_url' => $store->tiktok_url,
                'instagram_url' => $store->instagram_url,
                'youtube_url' => $store->youtube_url,
            ],
            ...($this->withTimestamp
                ? ['updated_at' => IsoTimestamp::of($store->updated_at)]
                : []),
        ];
    }
}
