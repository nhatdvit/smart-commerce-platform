<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application\Action;

use App\Modules\Notification\Domain\Contract\PushSubscriptionRepository;
use App\Modules\Notification\Domain\ValueObject\Audience;
use App\Modules\Notification\Domain\ValueObject\PushDevice;

/**
 * The module's exported way in.
 *
 * Whoever calls this has already established that the caller may hear about
 * that store or order: Order checks the owner or guest token before
 * `forOrder()`, and the admin route checks store permission before
 * `forStaff()`.
 */
final readonly class RegisterPushDevice
{
    /** Phones and laptops of one person; beyond this the oldest is dropped. */
    private const int STAFF_LIMIT = 10;

    private const int ORDER_LIMIT = 5;

    public function __construct(private PushSubscriptionRepository $subscriptions) {}

    public function forStaff(string $storeId, string $userId, string $endpoint, string $publicKey, string $authToken): void
    {
        $this->subscriptions->save(
            Audience::Staff,
            $storeId,
            $storeId,
            new PushDevice($endpoint, $publicKey, $authToken, $userId),
            self::STAFF_LIMIT,
        );
    }

    public function forOrder(string $storeId, string $orderId, string $endpoint, string $publicKey, string $authToken): void
    {
        $this->subscriptions->save(
            Audience::Customer,
            $storeId,
            $orderId,
            new PushDevice($endpoint, $publicKey, $authToken),
            self::ORDER_LIMIT,
        );
    }
}
