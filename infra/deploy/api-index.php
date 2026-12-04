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

$release = $_SERVER['HOME'] ?? dirname(__DIR__, 3);
$base = $release.'/apps/smart-commerce/current/apps/api';

if (! is_dir($base)) {
    // Nothing is deployed yet, or the symlink is broken. Say so to the log and
    // give the caller a plain 503 - never a stack trace, never a path.
    error_log('smart-commerce: no release at '.$base);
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
