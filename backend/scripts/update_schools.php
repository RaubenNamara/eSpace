<?php

declare(strict_types=1);

/**
 * Database updates for every school, from the command line - what the developer portal's Updates
 * tab does, so nobody has to remember it. deploy-live.ps1 runs it after every deploy; run it on
 * your own computer after a pull too (coworkers' new database/migrations files reach no database
 * by themselves).
 *
 *   php backend/scripts/update_schools.php            show what each school still needs
 *   php backend/scripts/update_schools.php run        run it, school by school
 *   php backend/scripts/update_schools.php run demo   only the school with code "demo"
 *
 * Each school stops at its first error, which is recorded and shown in the portal; the next run
 * tries that file again. A school the portal has no record for is never touched (mark what it
 * already has in the portal first). Exit code 1 when any school stopped with an error.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/Config.php';
require __DIR__ . '/../config/Database.php';

use eSpace\App\Services\SchemaUpdater;
use eSpace\App\Support\Tenant;

\eSpace\Config\Config::load();

$run = ($argv[1] ?? '') === 'run';
$only = $argv[2] ?? null;

$platform = Tenant::platform();
if (!$platform) {
    fwrite(STDERR, "No platform database (PLATFORM_DB_NAME) - nothing to update.\n");
    exit(1);
}

$updater = new SchemaUpdater($platform);
$total = count(SchemaUpdater::files());
$schools = $platform->query('SELECT id, code, name, db_name FROM schools ORDER BY is_master DESC, name')->fetchAll(\PDO::FETCH_ASSOC);
$stopped = false;

foreach ($schools as $s) {
    if ($only !== null && $s['code'] !== $only) continue;
    $id = (int) $s['id'];
    $label = str_pad($s['code'], 10) . ' ';

    if (!$updater->recorded($id)) {
        echo $label . "skipped: no record of what this database has. Mark it in the portal's Updates first.\n";
        continue;
    }
    $pending = $updater->pending($id);
    if (!$pending) {
        echo $label . "up to date ({$total} updates)\n";
        continue;
    }
    if (!$run) {
        echo $label . count($pending) . " waiting: " . implode(', ', array_slice($pending, 0, 4)) . (count($pending) > 4 ? ', ...' : '') . "\n";
        continue;
    }

    try {
        $r = $updater->run($id, Tenant::connect($s['db_name']));
    } catch (\Throwable $e) {
        $r = ['applied' => [], 'failed' => ['file' => '(connecting)', 'message' => $e->getMessage()]];
    }
    echo $label . count($r['applied']) . ' applied';
    if ($r['failed']) {
        $stopped = true;
        echo "  STOPPED at {$r['failed']['file']}: {$r['failed']['message']}";
    }
    echo "\n";
}

if (!$run) {
    echo "\nTo run them: php backend/scripts/update_schools.php run\n";
}
exit($stopped ? 1 : 0);
