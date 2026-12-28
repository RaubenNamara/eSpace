<?php

declare(strict_types=1);

/**
 * Checks last night's database backups (made by ops/backup-databases.sh) - run by a cPanel cron
 * job after the backup, e.g. at 02:15:
 *
 *   15 2 * * *  php /home/smacon/public_html/eSpace/backend/scripts/verify_backups.php
 *
 * For the newest night folder in ~/db_backups/nightly (or the folder given as the first argument):
 *   - it is from the last 30 hours
 *   - every database Tusome uses has a file there (home, platform, each school's)
 *   - each file is a whole gzip (read to the end) and ends with mysqldump's "-- Dump completed"
 *   - with --restore-into=<database>: the home school's backup is loaded into that EMPTY scratch
 *     database (make it once in cPanel, with the same user) and its tables counted, which proves
 *     the backup really restores. Everything in the scratch database is replaced each time.
 *
 * Emails ALERT_EMAIL when something is wrong, and beats the 'backup_check' heartbeat either way.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('UTC');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/Config.php';
require __DIR__ . '/../config/Database.php';

use eSpace\App\Support\BackupCheck;
use eSpace\App\Support\Heartbeat;
use eSpace\Config\Config;

Config::load();

$dir = null;
$restoreInto = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--restore-into=')) {
        $restoreInto = substr($arg, 15);
    } else {
        $dir = $arg;
    }
}
$base = $dir ?? (getenv('HOME') ?: '') . '/db_backups/nightly';

$problems = [];
$night = BackupCheck::newestNight($base);
if ($night === null) {
    $problems[] = "No backup folders in {$base}.";
} else {
    echo "Checking {$night}\n";
    $age = (time() - (int) filemtime($night)) / 3600;
    if ($age > 30) {
        $problems[] = sprintf('The newest backup is %.0f hours old: the nightly backup has stopped.', $age);
    }

    // every database Tusome uses
    $expected = array_filter([(string) Config::get('DB_NAME'), (string) (Config::get('PLATFORM_DB_NAME') ?: '')]);
    try {
        $platform = \eSpace\App\Support\Tenant::platform();
        if ($platform) {
            foreach ($platform->query("SELECT DISTINCT db_name FROM schools WHERE db_name IS NOT NULL AND db_name <> ''")->fetchAll(\PDO::FETCH_COLUMN) as $db) {
                $expected[] = (string) $db;
            }
        }
    } catch (\Throwable $e) {
        $problems[] = 'Could not list the schools to check each has a backup: ' . $e->getMessage();
    }
    foreach (array_unique($expected) as $db) {
        $file = "{$night}/{$db}.sql.gz";
        if (!is_file($file)) {
            $problems[] = "No backup of {$db}.";
            continue;
        }
        $check = BackupCheck::gzipDump($file);
        printf("  %-28s %8.1f MB  %s\n", $db, filesize($file) / 1048576, $check['ok'] ? 'whole' : 'BROKEN: ' . $check['message']);
        if (!$check['ok']) {
            $problems[] = "{$db}: {$check['message']}";
        }
    }

    if ($restoreInto !== null && !$problems) {
        $home = (string) Config::get('DB_NAME');
        $r = BackupCheck::restore("{$night}/{$home}.sql.gz", $restoreInto);
        echo "  restore into {$restoreInto}: " . ($r['ok'] ? "{$r['tables']} tables" : 'FAILED: ' . $r['message']) . "\n";
        if (!$r['ok']) {
            $problems[] = "Restoring {$home} into {$restoreInto} failed: {$r['message']}";
        }
    }
}

$ok = !$problems;
Heartbeat::beat('backup_check', $ok, $ok ? 'backups whole' : implode(' ', $problems));
if (!$ok) {
    $text = "Last night's database backup check found a problem:\n\n- " . implode("\n- ", $problems);
    echo $text . "\n";
    $to = trim((string) (Config::get('ALERT_EMAIL') ?: ''));
    if ($to !== '') {
        \eSpace\App\Support\BrandedMail::send($to, 'Tusome alert: database backup problem', $text);
    }
    exit(1);
}
echo date('Y-m-d H:i') . " backups ok\n";
