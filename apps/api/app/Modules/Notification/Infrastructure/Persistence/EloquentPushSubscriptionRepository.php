<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Persistence;

use App\Modules\Notification\Domain\Contract\PushSubscriptionRepository;
use App\Modules\Notification\Domain\ValueObject\Audience;
use App\Modules\Notification\Domain\ValueObject\PushDevice;
use App\Modules\Notification\Infrastructure\Persistence\Model\PushSubscription;
use Illuminate\Support\Facades\DB;

final class EloquentPushSubscriptionRepository implements PushSubscriptionRepository
{
    public function save(Audience $audience, string $storeId, string $scopeKey, PushDevice $device, int $limit): void
    {
        DB::transaction(function () use ($audience, $storeId, $scopeKey, $device, $limit): void {
            PushSubscription::query()->updateOrCreate(
                [
                    'endpoint_hash' => $this->hash($device->endpoint),
                    'audience' => $audience->value,
                    'scope_key' => $scopeKey,
                ],
                [
                    'store_id' => $storeId,
                    'user_id' => $device->userId,
                    'order_id' => $audience === Audience::Customer ? $scopeKey : null,
                    'endpoint' => $device->endpoint,
                    'public_key' => $device->publicKey,
                    'auth_token' => $device->authToken,
                ],
            );

            // Staff share a scope (the store), so their limit is per account.
            $owned = PushSubscription::query()
                ->where('audience', $audience->value)
                ->where('scope_key', $scopeKey);

            if ($device->userId !== null) {
                $owned->where('user_id', $device->userId);
            }

            $stale = $owned
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                // Everything past the newest `$limit`; the take() is only there
                // because MariaDB accepts no offset without a limit.
                ->skip($limit)
                ->take(1000)
                ->pluck('id');

            if ($stale->isNotEmpty()) {
                PushSubscription::query()->whereIn('id', $stale->all())->delete();
            }
        });
    }

    public function devices(Audience $audience, string $storeId, string $scopeKey): array
    {
        $devices = [];

        $rows = PushSubscription::query()
            ->where('store_id', $storeId)
            ->where('audience', $audience->value)
            ->where('scope_key', $scopeKey)
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $devices[] = new PushDevice($row->endpoint, $row->public_key, $row->auth_token, $row->user_id);
        }

        return $devices;
    }

    public function forget(string $endpoint): void
    {
        PushSubscription::query()->where('endpoint_hash', $this->hash($endpoint))->delete();
    }

    private function hash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }
}
