<?php

declare(strict_types=1);

// Makes the eNote reader's fast copies of every eNote picture that doesn't have them yet (see
// App\Support\ENoteImages): every upload in uploads/enotes, and every picture eNote pages link from
// other websites (fetched once). Safe to run again: what is ready is skipped.
//   php backend/scripts/enote_images_prepare.php

chdir(dirname(__DIR__));
require 'vendor/autoload.php';
require 'config/config.php';
require 'config/Database.php';

use eSpace\App\Support\ENoteImages;

\eSpace\Config\Config::load();
set_time_limit(0);
$started = microtime(true);
echo 'ffmpeg: ', ENoteImages::ffmpeg() ?? 'not found (GIFs stay GIFs)', "\n";

$done = $failed = 0;
$files = array_filter(scandir(ENoteImages::enotesDir()) ?: [], fn ($f) => ENoteImages::validRel($f));
echo count($files), " uploaded pictures\n";
foreach ($files as $i => $f) {
    $m = ENoteImages::meta($f);
    $m ? $done++ : $failed++;
    if (($done + $failed) % 25 === 0) {
        echo '  ', $done + $failed, ' ...', "\n";
    }
}

$db = \eSpace\Config\Database::getInstance();
$srcs = [];
foreach ($db->query("SELECT content FROM enote_pages WHERE deleted_at IS NULL AND content LIKE '%<img%'") as $row) {
    preg_match_all('#<img[^>]+src="(https?://[^"]+)"#i', (string) $row['content'], $m);
    foreach ($m[1] as $s) {
        if (!str_contains($s, '/uploads/enotes/')) {
            $srcs[html_entity_decode($s, ENT_QUOTES | ENT_HTML5)] = true;
        }
    }
}
echo count($srcs), " pictures linked from other websites\n";
$remoteOk = $remoteFail = 0;
foreach (array_keys($srcs) as $s) {
    $rel = ENoteImages::relFor($s);
    $m = $rel ? ENoteImages::meta($rel) : null;
    $m ? $remoteOk++ : $remoteFail++;
}
printf("uploads ready %d, not pictures %d; web pictures ready %d, unavailable %d; %.0f s\n", $done, $failed, $remoteOk, $remoteFail, microtime(true) - $started);
