<?php

declare(strict_types=1);

/**
 * Is Tusome well? (Support\Health) - prints every check and exits 0 when all is well, 1 when
 * something needs a look ("degraded"), 2 when the database is down. Run by deploy-live.ps1 right
 * after a deploy, and by hand on the server:
 *
 *   php ~/public_html/eSpace/backend/scripts/health.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/Config.php';
require __DIR__ . '/../config/Database.php';

\eSpace\Config\Config::load();

$result = \eSpace\App\Support\Health::run();
foreach ($result['checks'] as $name => $c) {
    printf("  %-9s %-4s  %s\n", $name, strtoupper($c['state']), $c['detail']);
}
echo 'HEALTH: ' . strtoupper($result['status']) . "\n";
exit($result['status'] === 'ok' ? 0 : ($result['status'] === 'down' ? 2 : 1));
