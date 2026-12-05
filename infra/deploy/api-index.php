<?php

declare(strict_types=1);

/**
 * The API's document-root entry point on the shared hosting account.
 *
 * Copy this to ~/domains/<api-domain>/public_html/index.php, alongside
 * api.htaccess renamed to .htaccess. See infra/deploy/README.md.
 *
 * Why this file exists at all: the panel fixes a domain's document root at
 * ~/domains/<domain>/public_html and will not point it anywhere else, while
 * the application has to live outside any document root so a misconfigured
 * rule can never serve .env or vendor/. So the document root holds two files
 * that resolve the current release through a symlink, and nothing here
 * changes when a release is cut - deploy.sh only moves `current`.
 *
 * This mirrors apps/api/public/index.php; when that file changes, change this
 * one with it.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Walk up from the document root looking for the release symlink, rather
// than trusting $_SERVER['HOME'] - PHP-FPM under LiteSpeed often does not
// set it - or counting directory levels, which differ between the two
// layouts the panel produces: the main domain sits at ~/public_html and an
// addon domain at ~/domains/<name>. Five levels is further than either.
$base = null;

for ($dir = __DIR__, $i = 0; $i < 5; $i++) {
    $candidate = $dir.'/apps/smart-commerce/current/apps/api';

    if (is_dir($candidate)) {
        $base = $candidate;
        break;
    }

    $parent = dirname($dir);

    if ($parent === $dir) {
        break;
    }

    $dir = $parent;
}

if ($base === null) {
    // Nothing is deployed yet, or the symlink is broken. Say so to the log and
    // give the caller a plain 503 - never a stack trace, never a path.
    error_log('smart-commerce: no release found above '.__DIR__);
    http_response_code(503);
    header('Content-Type: application/json');
    header('Retry-After: 30');
    echo '{"error":{"code":"SERVICE_UNAVAILABLE","message":"The service is restarting."}}';

    exit;
}

// Maintenance mode, the same check the stock entry point makes.
if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
