<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Throwable;

/**
 * Liveness and readiness probes.
 *
 * These sit outside the versioned API prefix so orchestrators never depend on
 * the business contract.
 *
 * live  - is the process up? No dependency checks, so a brief database blip
 *         does not get a healthy container killed and restarted in a loop.
 * ready - may this instance receive traffic? Checks the dependencies it cannot
 *         serve without, and answers 503 when one is down so the load balancer
 *         takes it out of rotation instead of returning errors to customers.
 */
final class HealthController extends Controller
{
    public function live(): JsonResponse
    {
        // No process uptime is reported: PHP-FPM serves each request from a
        // recycled worker, so any number here would describe that worker
        // rather than the service, and would read as near zero every time.
        return new JsonResponse([
            'status' => 'ok',
            'checked_at' => now()->toIso8601ZuluString(),
        ]);
    }

    /**
     * Does this PING reply mean the server answered?
     *
     * The three clients Laravel can be configured with do not agree on what
     * PING returns, and the readiness endpoint must not depend on which one is
     * in use - on the shared hosting account `phpredis` has to be enabled per
     * PHP version in the panel, and `predis` is the fallback when it cannot be
     * (CLAUDE.md section 2):
     *
     *   phpredis  true, or the string "PONG", depending on version
     *   predis    a Predis\Response\Status object that stringifies to "PONG"
     *
     * A raw protocol reply may also carry the "+" simple-string prefix.
     */
    public static function isPongReply(mixed $reply): bool
    {
        $text = match (true) {
            $reply === true => 'PONG',
            is_string($reply) => $reply,
            is_object($reply) && method_exists($reply, '__toString') => (string) $reply,
            default => '',
        };

        return ltrim($text, '+') === 'PONG';
    }

    public function ready(): JsonResponse
    {
        $checks = [
            'database' => $this->check(static function (): void {
                DB::connection()->select('SELECT 1');
            }),
            'redis' => $this->check(static function (): void {
                if (! self::isPongReply(Redis::connection()->ping())) {
                    throw new RuntimeException('Unexpected PING reply');
                }
            }),
        ];

        $healthy = array_reduce(
            $checks,
            static fn (bool $carry, array $check): bool => $carry && $check['status'] === 'up',
            true,
        );

        return new JsonResponse(
            ['status' => $healthy ? 'ok' : 'error', 'checks' => $checks],
            $healthy ? 200 : 503,
        );
    }

    /**
     * @param  callable(): void  $probe
     * @return array{status: string, message?: string}
     */
    private function check(callable $probe): array
    {
        try {
            $probe();

            return ['status' => 'up'];
        } catch (Throwable $e) {
            // The class name is useful and safe; the message may carry a DSN
            // or credentials, so it never reaches the response body.
            report($e);

            return ['status' => 'down', 'message' => class_basename($e)];
        }
    }
}
