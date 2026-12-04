<?php

declare(strict_types=1);

// Makes the light web copy (and cover picture) of uploaded videos - see App\Support\VideoWeb.
//   php app/Cli/video-web.php <path to a video>   one video (what an upload starts in the background)
//   php app/Cli/video-web.php all                 every video in uploads/videos without a copy yet
// Command line only.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/Database.php';

use eSpace\App\Support\VideoWeb;
use eSpace\Config\Config;

Config::load();
set_time_limit(0);

$arg = $argv[1] ?? '';
if ($arg === '') {
    fwrite(STDERR, "usage: php app/Cli/video-web.php <video file>|all\n");
    exit(1);
}

$files = $arg === 'all'
    ? array_values(array_filter(glob(VideoWeb::dir() . '/*') ?: [], fn ($f) => is_file($f) && VideoWeb::isVideo($f)))
    : [$arg];

// one at a time across the server: a second run waits rather than doubling the work
$lock = fopen(sys_get_temp_dir() . '/espace-video-web.lock', 'c');
if ($lock) {
    flock($lock, LOCK_EX);
}

$made = 0;
foreach ($files as $file) {
    $real = realpath($file);
    if ($real === false || !str_starts_with($real, realpath(VideoWeb::dir()) . DIRECTORY_SEPARATOR)) {
        continue; // only files in uploads/videos
    }
    if (VideoWeb::readyCopy($real)) {
        continue;
    }
    $t = microtime(true);
    $ok = VideoWeb::make($real);
    $made += $ok ? 1 : 0;
    echo basename($real) . ': ' . ($ok ? 'web copy ' . round(filesize(VideoWeb::copyPath($real)) / 1048576, 1) . ' MB from ' . round(filesize($real) / 1048576, 1) . ' MB' : 'kept as it is') . ' (' . round(microtime(true) - $t) . " s)\n";
}

if ($lock) {
    flock($lock, LOCK_UN);
    fclose($lock);
}
echo "done: {$made} web cop" . ($made === 1 ? 'y' : 'ies') . " made\n";
