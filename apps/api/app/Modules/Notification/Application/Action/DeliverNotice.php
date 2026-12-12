<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application\Action;

use App\Modules\Identity\Application\StaffAccess;
use App\Modules\Notification\Application\DTO\Notice;
use App\Modules\Notification\Domain\Contract\PushSender;
use App\Modules\Notification\Domain\Contract\PushSubscriptionRepository;
use App\Modules\Notification\Domain\ValueObject\Audience;
use App\Modules\Notification\Domain\ValueObject\PushDevice;
use RuntimeException;

final readonly class DeliverNotice
{
    public function __construct(
        private PushSubscriptionRepository $subscriptions,
        private PushSender $sender,
        private StaffAccess $staff,
    ) {}

    /** @throws RuntimeException when nothing got through, so the caller may try again. */
    public function handle(Notice $notice): void
    {
        if (! $this->sender->isConfigured()) {
            return;
        }

        $devices = $this->subscriptions->devices($notice->audience, $notice->storeId, $notice->scopeKey);

        if ($notice->audience === Audience::Staff) {
            $devices = $this->stillAllowed($notice->storeId, $devices);
        }

        if ($devices === []) {
            return;
        }

        $result = $this->sender->send($devices, $notice->message);

        foreach ($result->goneEndpoints as $endpoint) {
            $this->subscriptions->forget($endpoint);
        }

        // Retried only when no device got it: a retry after a partial success
        // would ring the others twice.
        if ($result->delivered === 0 && $result->failed > 0) {
            throw new RuntimeException(sprintf('Push delivery failed for all %d devices', $result->failed));
        }
    }

    /**
     * Checked at the moment of sending, not of registering: someone removed
     * from the store since must stop hearing about its orders.
     *
     * @param  list<PushDevice>  $devices
     * @return list<PushDevice>
     */
    private function stillAllowed(string $storeId, array $devices): array
    {
        $userIds = [];

        foreach ($devices as $device) {
            if ($device->userId !== null) {
                $userIds[] = $device->userId;
            }
        }

        $allowed = $this->staff->usersAllowed($userIds, 'order.read', $storeId);

        return array_values(array_filter(
            $devices,
            static fn (PushDevice $device): bool => in_array($device->userId, $allowed, true),
        ));
    }
}
