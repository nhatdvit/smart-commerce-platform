<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Push;

use App\Modules\Notification\Domain\Contract\PushSender;
use App\Modules\Notification\Domain\ValueObject\PushMessage;
use App\Modules\Notification\Domain\ValueObject\PushResult;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Web Push (RFC 8030/8291) with VAPID, through minishlink/web-push.
 *
 * The browser vendors run the delivery services; no account with them is
 * needed, only the server's own key pair.
 */
final readonly class WebPushSender implements PushSender
{
    /** A notice about an order is worthless the next day. */
    private const int TTL_SECONDS = 3600;

    public function __construct(
        private string $publicKey,
        private string $privateKey,
        private string $subject,
    ) {}

    public function isConfigured(): bool
    {
        return $this->publicKey !== '' && $this->privateKey !== '';
    }

    public function send(array $devices, PushMessage $message): PushResult
    {
        if (! $this->isConfigured() || $devices === []) {
            return new PushResult(0, 0);
        }

        $push = new WebPush(
            ['VAPID' => [
                'subject' => $this->subject,
                'publicKey' => $this->publicKey,
                'privateKey' => $this->privateKey,
            ]],
            ['TTL' => self::TTL_SECONDS, 'urgency' => 'high'],
            new Client(['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false]),
        );
        $payload = json_encode($message->toArray(), JSON_THROW_ON_ERROR);
        $failed = 0;

        foreach ($devices as $device) {
            try {
                $push->queueNotification(Subscription::create([
                    'endpoint' => $device->endpoint,
                    'publicKey' => $device->publicKey,
                    'authToken' => $device->authToken,
                    'contentEncoding' => 'aes128gcm',
                ]), $payload);
            } catch (Throwable $e) {
                // A malformed key fails only its own device.
                $failed++;
                Log::warning('Could not encrypt a push notification for a device', ['exception' => $e::class]);
            }
        }

        $delivered = 0;
        $gone = [];

        foreach ($push->flush() as $report) {
            if ($report->isSuccess()) {
                $delivered++;
            } elseif ($report->isSubscriptionExpired()) {
                $gone[] = $report->getEndpoint();
            } else {
                $failed++;
                // The host only: the full endpoint is the device's secret address.
                Log::warning('Push delivery failed', [
                    'push_host' => parse_url($report->getEndpoint(), PHP_URL_HOST),
                    'status' => $report->getResponse()?->getStatusCode(),
                ]);
            }
        }

        return new PushResult($delivered, $failed, $gone);
    }
}
