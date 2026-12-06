<?php

declare(strict_types=1);

namespace App\Modules\Notification;

use App\Modules\Notification\Domain\Contract\PushSender;
use App\Modules\Notification\Domain\Contract\PushSubscriptionRepository;
use App\Modules\Notification\Infrastructure\Listener\QueuePushNotice;
use App\Modules\Notification\Infrastructure\Persistence\EloquentPushSubscriptionRepository;
use App\Modules\Notification\Infrastructure\Push\WebPushSender;
use App\Modules\Notification\Presentation\Console\GenerateVapidKeysCommand;
use App\Shared\Infrastructure\Outbox\OutboxEventPublished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Notification module wiring.
 *
 * It listens to the outbox and builds each message from the event payload, so
 * the modules that record those events know nothing about it (CLAUDE.md
 * section 3).
 */
final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PushSubscriptionRepository::class, EloquentPushSubscriptionRepository::class);

        $this->app->singleton(PushSender::class, static fn (): PushSender => new WebPushSender(
            (string) config('webpush.public_key'),
            (string) config('webpush.private_key'),
            (string) config('webpush.subject'),
        ));
    }

    public function boot(): void
    {
        Event::listen(OutboxEventPublished::class, QueuePushNotice::class);

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateVapidKeysCommand::class]);
        }
    }
}
