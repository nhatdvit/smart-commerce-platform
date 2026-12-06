<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Job;

use App\Modules\Notification\Application\Action\DeliverNotice;
use App\Modules\Notification\Application\ComposeNotice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * Its own job, so a push service being down retries the notification without
 * replaying every other listener of the same event.
 */
final class SendPushNotice implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds between attempts */
    public array $backoff = [30, 120];

    /** @param array<array-key, mixed> $payload */
    public function __construct(
        private readonly string $outboxEventId,
        private readonly string $eventType,
        private readonly array $payload,
    ) {}

    public function handle(ComposeNotice $compose, DeliverNotice $deliver): void
    {
        $notice = $compose->fromEvent($this->eventType, $this->payload);

        // The outbox delivers at least once; this keeps a replay quiet.
        $sentKey = 'push:sent:'.$this->outboxEventId;

        if ($notice === null || Cache::has($sentKey)) {
            return;
        }

        $deliver->handle($notice);

        Cache::put($sentKey, true, now()->addDay());
    }
}
