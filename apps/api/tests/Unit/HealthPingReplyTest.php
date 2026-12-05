<?php

declare(strict_types=1);

use App\Shared\Presentation\Http\Controllers\HealthController;
use Predis\Response\Status;

/*
 * The readiness endpoint's PING check, against every shape a reply arrives in.
 *
 * This exists because the check used to compare the reply with `true`, `'PONG'`
 * and `'+PONG'` using `===`, which is correct for phpredis and wrong for
 * predis: predis answers with a Predis\Response\Status object, so readiness
 * reported Redis as down and the endpoint returned 503 while Redis was fine.
 *
 * Both clients are real options here. phpredis has to be enabled per PHP
 * version in the hosting panel and was not enabled for 8.4 or 8.5 when it was
 * measured, so predis is the documented fallback (CLAUDE.md section 2). CI runs
 * one of them; this test covers both without needing a server.
 */

it('accepts what phpredis answers', function (mixed $reply): void {
    expect(HealthController::isPongReply($reply))->toBeTrue();
})->with([
    'true, older phpredis' => true,
    'the string' => 'PONG',
    'with the simple-string prefix' => '+PONG',
]);

it('accepts what predis answers', function (): void {
    // A real Predis\Response\Status, not a stand-in: the point of the test is
    // that the check works against the type the client actually returns.
    expect(HealthController::isPongReply(new Status('PONG')))->toBeTrue();
});

it('refuses anything that is not a pong', function (mixed $reply): void {
    expect(HealthController::isPongReply($reply))->toBeFalse();
})->with([
    'false' => false,
    'null' => null,
    'empty string' => '',
    'some other status' => new Status('QUEUED'),
    'an error message' => 'LOADING Redis is loading the dataset in memory',
    'an object that does not stringify' => new stdClass,
    // Wrapped twice on purpose: Pest spreads a dataset entry into arguments,
    // so a bare ['PONG'] would arrive as the string and pass for the wrong
    // reason.
    'an array' => [['PONG']],
    'a number' => 1,
]);
