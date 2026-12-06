<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Listener;

use App\Modules\Notification\Application\ComposeNotice;
use App\Modules\Notification\Domain\Contract\PushSender;
use App\Modules\Notification\Infrastructure\Job\SendPushNotice;
use App\Shared\Infrastructure\Outbox\OutboxEventPublished;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class QueuePushNotice
{
    public function __construct(private PushSender $sender) {}

    public function handle(OutboxEventPublished $event): void
    {
        $type = $event->message->eventType;

        if (! in_array($type, ComposeNotice::HANDLED_EVENTS, true) || ! $this->sender->isConfigured()) {
            return;
        }

        try {
            SendPushNotice::dispatch($event->outboxEventId, $type, $event->message->payload);
        } catch (Throwable $e) {
            // A notification is a hint. It must never stop the listeners that
            // move orders along.
            Log::error('Could not queue a push notification', [
                'outbox_event_id' => $event->outboxEventId,
                'exception' => $e::class,
            ]);
        }
    }
}
