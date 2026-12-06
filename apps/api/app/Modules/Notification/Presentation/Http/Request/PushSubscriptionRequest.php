<?php

declare(strict_types=1);

namespace App\Modules\Notification\Presentation\Http\Request;

use App\Modules\Notification\Domain\ValueObject\PushEndpoint;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** A browser's `PushSubscription`, as `toJSON()` gives it. */
final class PushSubscriptionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:1000', $this->knownPushService(...)],
            'keys' => ['required', 'array'],
            // base64url of a 65-byte P-256 point and of a 16-byte secret.
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}=?$/'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}(==)?$/'],
        ];
    }

    public function endpoint(): string
    {
        return $this->string('endpoint')->toString();
    }

    public function publicKey(): string
    {
        return $this->string('keys.p256dh')->toString();
    }

    public function authToken(): string
    {
        return $this->string('keys.auth')->toString();
    }

    private function knownPushService(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var list<string> $hosts */
        $hosts = (array) config('webpush.allowed_hosts', []);

        if (! is_string($value) || ! PushEndpoint::isAllowed($value, $hosts)) {
            $fail('Thiết bị này dùng dịch vụ thông báo chưa được hỗ trợ.');
        }
    }
}
