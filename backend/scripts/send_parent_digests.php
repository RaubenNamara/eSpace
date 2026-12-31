<?php

declare(strict_types=1);

/**
 * Weekly parent digest - run by a cPanel cron job, e.g. every Friday at 17:00:
 *
 *   0 17 * * 5  php /home/smacon/public_html/eSpace/backend/scripts/send_parent_digests.php https://tusome.ug
 *
 * Emails each active parent link (with an address, digest on) that hasn't had one in the last
 * six days, at every open school. Safe to run more often - a link never gets two in a week.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('UTC');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/Config.php';
require __DIR__ . '/../config/Database.php';

\eSpace\Config\Config::load();

$siteUrl = $argv[1] ?? 'https://tusome.ug';
$home = \eSpace\App\Support\Tenant::homeCode();
$codes = [$home];
if ($platform = \eSpace\App\Support\Tenant::platform()) {
    foreach ($platform->query("SELECT code FROM schools WHERE status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $code) {
        if ($code !== $home) $codes[] = $code;
    }
}

$result = ['sent' => 0, 'failed' => 0];
$broken = [];
foreach ($codes as $code) {
    // one school's trouble must not stop the others' emails
    try {
        if ($code !== $home && !\eSpace\App\Support\Tenant::useForRequest($code)) continue;
        $r = \eSpace\App\Controllers\Admin\ParentLinkController::sendDue(\eSpace\Config\Database::getInstance(), $siteUrl, true);
        $result['sent'] += $r['sent'];
        $result['failed'] += $r['failed'];
    } catch (Throwable $e) {
        $broken[] = $code;
        error_log("Parent digests, {$code}: " . $e->getMessage());
    }
}
$note = "{$result['sent']} sent, {$result['failed']} failed" . ($broken ? '; could not run for ' . implode(', ', $broken) : '');
echo date('Y-m-d H:i') . " parent digests: {$note}\n";
\eSpace\App\Support\Heartbeat::beat('parent_digests', !$broken, $note);
