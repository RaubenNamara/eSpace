<?php

declare(strict_types=1);

/**
 * Watchdog - run by a cPanel cron job every 15 minutes:
 *
 *   0,15,30,45 * * * *  php /home/smacon/public_html/eSpace/backend/scripts/watchdog.php /home/smacon/logs/tusome_ug.php.error.log
 *
 * 1. Error spike: reads what the PHP error log gained since the last run and counts the serious
 *    lines (fatal errors, uncaught exceptions, parse errors). At ALERT_ERROR_SPIKE or more (default
 *    10) in one run, it emails ALERT_EMAIL with the commonest messages.
 * 2. Health (Support\Health): emails ALERT_EMAIL when the status changes (ok -> degraded, back to
 *    ok, ...), not every 15 minutes while it stays the same.
 * 3. Beats its own heartbeat, so a watchdog that stopped shows as late in the health check.
 *
 * Without ALERT_EMAIL in .env it only prints what it would have sent.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('UTC');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/Config.php';
require __DIR__ . '/../config/Database.php';

use eSpace\App\Support\Heartbeat;
use eSpace\App\Support\LogWatch;

\eSpace\Config\Config::load();

$logFile = $argv[1] ?? (string) ini_get('error_log');
$alertTo = trim((string) (\eSpace\Config\Config::get('ALERT_EMAIL') ?: ''));
$threshold = max(1, (int) (\eSpace\Config\Config::get('ALERT_ERROR_SPIKE') ?: 10));
$stateFile = Heartbeat::dir() . '/watchdog_state.json';
$state = is_file($stateFile) ? (json_decode((string) file_get_contents($stateFile), true) ?: []) : [];
$alerts = [];

// recordings of voice calls are kept 30 days (also done whenever Tusome is opened)
\eSpace\App\Support\CallRecording::purge();

// 1. error spike since the last run
$errors = 0;
if ($logFile !== '' && is_file($logFile)) {
    $read = LogWatch::readNew($logFile, (int) ($state['log_offset'] ?? -1), (int) ($state['log_inode'] ?? 0));
    $state['log_offset'] = $read['offset'];
    $state['log_inode'] = $read['inode'];
    $serious = LogWatch::serious($read['lines']);
    $errors = count($serious);
    if ($errors >= $threshold) {
        $top = LogWatch::commonest($serious, 5);
        $alerts[] = "{$errors} serious errors in the PHP error log in the last run (alert at {$threshold}).\n\nCommonest:\n"
            . implode("\n", array_map(fn ($m, $n) => "  {$n} x {$m}", array_keys($top), $top));
    }
} else {
    echo "No error log to read" . ($logFile !== '' ? " at {$logFile}" : '') . ".\n";
}

// 2. health, when it changes
$health = \eSpace\App\Support\Health::run();
$was = $state['health'] ?? 'ok';
if ($health['status'] !== $was) {
    $lines = [];
    foreach ($health['checks'] as $name => $c) {
        if ($c['state'] !== 'ok') {
            $lines[] = "  {$name}: " . strtoupper($c['state']) . " - {$c['detail']}";
        }
    }
    $alerts[] = "Tusome health changed from {$was} to {$health['status']}." . ($lines ? "\n\n" . implode("\n", $lines) : '');
}
$state['health'] = $health['status'];

@mkdir(Heartbeat::dir(), 0775, true);
file_put_contents($stateFile, json_encode($state), LOCK_EX);

foreach ($alerts as $text) {
    $subject = 'Tusome alert: ' . strtok($text, "\n");
    if ($alertTo !== '') {
        $sent = \eSpace\App\Support\BrandedMail::send($alertTo, mb_substr($subject, 0, 120), $text);
        echo ($sent ? 'Emailed' : 'Could not email') . " {$alertTo}: {$subject}\n";
    } else {
        echo "(no ALERT_EMAIL set) {$text}\n";
    }
}

Heartbeat::beat('watchdog', true, "{$errors} serious errors, health {$health['status']}");
echo date('Y-m-d H:i') . " watchdog: {$errors} serious errors, health {$health['status']}\n";
