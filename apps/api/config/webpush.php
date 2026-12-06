<?php

declare(strict_types=1);

/*
 * Web Push. Without a key pair the feature is simply off: neither app offers
 * it and nothing is sent. `php artisan push:vapid-keys` makes the pair.
 */
return [
    'public_key' => env('WEBPUSH_VAPID_PUBLIC_KEY'),

    'private_key' => env('WEBPUSH_VAPID_PRIVATE_KEY'),

    // Who the push services may contact about this sender: a mailto: or https: URL.
    'subject' => env('WEBPUSH_VAPID_SUBJECT') ?: env('APP_URL', 'https://localhost'),

    // The only hosts the server will POST to. A leading dot allows any host under it.
    'allowed_hosts' => [
        'fcm.googleapis.com',
        'updates.push.services.mozilla.com',
        '.push.apple.com',
        '.notify.windows.com',
    ],
];
