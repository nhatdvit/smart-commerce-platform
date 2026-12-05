<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain\Contract;

use App\Modules\Notification\Domain\ValueObject\Audience;
use App\Modules\Notification\Domain\ValueObject\PushDevice;

/** `$scopeKey` is the store id for staff and the order id for a customer. */
interface PushSubscriptionRepository
{
    /** Registers or refreshes a device, keeping only the newest `$limit` of its owner. */
    public function save(Audience $audience, string $storeId, string $scopeKey, PushDevice $device, int $limit): void;

    /** @return list<PushDevice> */
    public function devices(Audience $audience, string $storeId, string $scopeKey): array;

    public function forget(string $endpoint): void;
}
