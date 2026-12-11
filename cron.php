<?php

/*
 * Entry point for hosting panels that can only schedule a PHP file (no shell command).
 * Run it every minute: it processes queued jobs (e.g. emails) for up to ~50 seconds.
 * Equivalent to: php artisan queue:work --stop-when-empty --max-time=50 --tries=3
 */

use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArgvInput;

error_reporting(E_ALL & ~E_DEPRECATED);
set_time_limit(0);

// Skip this run if the previous one is still working.
$lock = fopen(__DIR__.'/storage/framework/cron.lock', 'c');

if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

define('LARAVEL_START', microtime(true));

require __DIR__.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/bootstrap/app.php';

$status = $app->handleCommand(new ArgvInput([
    'artisan',
    'queue:work',
    '--stop-when-empty',
    '--max-time=50',
    '--tries=3',
    '--quiet',
]));

exit($status);
