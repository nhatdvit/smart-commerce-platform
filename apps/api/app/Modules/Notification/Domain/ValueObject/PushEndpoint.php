<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain\ValueObject;

/**
 * Decides whether an address may be sent to.
 *
 * The endpoint arrives from the client and the server later POSTs to it, so
 * accepting any URL would let anyone point the server at a host of their
 * choosing (SSRF, CLAUDE.md section 12). Only the browser vendors' push
 * services are allowed.
 */
final class PushEndpoint
{
    /**
     * @param  list<string>  $allowedHosts  An exact host, or `.suffix` for any host under it.
     */
    public static function isAllowed(string $endpoint, array $allowedHosts): bool
    {
        // A backslash or whitespace is read differently by different URL
        // parsers, which is how a host check gets walked around.
        if (str_contains($endpoint, '\\') || preg_match('/\s/', $endpoint) === 1) {
            return false;
        }

        $parts = parse_url($endpoint);

        if ($parts === false
            || ($parts['scheme'] ?? null) !== 'https'
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
        ) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        foreach ($allowedHosts as $allowed) {
            if (str_starts_with($allowed, '.') ? str_ends_with($host, $allowed) : $host === $allowed) {
                return true;
            }
        }

        return false;
    }
}
