<?php

declare(strict_types=1);

namespace Tests;

use eSpace\App\Support\Health;
use eSpace\App\Support\Heartbeat;
use eSpace\App\Support\LogWatch;
use PHPUnit\Framework\TestCase;

final class OperationalChecksTest extends TestCase
{
    public function testOverallStatus(): void
    {
        $ok = ['state' => 'ok', 'detail' => ''];
        $this->assertSame('ok', Health::overall(['database' => $ok, 'disk' => $ok]));
        $this->assertSame('degraded', Health::overall(['database' => $ok, 'disk' => ['state' => 'warn', 'detail' => '']]));
        $this->assertSame('degraded', Health::overall(['database' => $ok, 'jobs' => ['state' => 'fail', 'detail' => '']]));
        $this->assertSame('down', Health::overall(['database' => ['state' => 'fail', 'detail' => ''], 'disk' => $ok]));
    }

    public function testFilesLeftBehindOnTheServerAreNamed(): void
    {
        $onDisk = ['backend/config/Config.php', 'backend/config/config.php', 'backend/app/A.php'];
        $manifest = ['backend/config/Config.php', 'backend/app/A.php'];
        $problems = Health::strayFiles($onDisk, $manifest);
        $this->assertContains('backend/config/config.php', $problems);
        $this->assertContains('backend/config/Config.php and backend/config/config.php (same name, different capitals)', $problems);
        $this->assertCount(2, $problems);
        // no manifest: only names that differ in capitals
        $this->assertCount(1, Health::strayFiles($onDisk, null));
        $this->assertSame([], Health::strayFiles(['backend/app/A.php'], ['backend/app/A.php']));
    }

    public function testJobsAreLateOrFailedOrNeverRun(): void
    {
        $dir = Heartbeat::dir();
        $files = ['watchdog', 'backup_check'];
        $saved = [];
        foreach ($files as $f) {
            $saved[$f] = is_file("{$dir}/{$f}.json") ? file_get_contents("{$dir}/{$f}.json") : null;
        }
        try {
            Heartbeat::beat('watchdog');
            @file_put_contents("{$dir}/backup_check.json", json_encode(['at' => time() - 3 * 86400, 'ok' => true, 'note' => '']));
            $s = Heartbeat::status();
            $this->assertSame('ok', $s['watchdog']['state']);
            $this->assertSame('late', $s['backup_check']['state']);
            $this->assertSame('late', Heartbeat::status(time() + 2 * 3600)['watchdog']['state']);
            Heartbeat::beat('backup_check', false, 'No backup of x.');
            $this->assertSame('failed', Heartbeat::status()['backup_check']['state']);
            Heartbeat::beat('Bad Name');
            $this->assertNull(Heartbeat::last('Bad Name'));
        } finally {
            foreach ($saved as $f => $content) {
                $content === null ? @unlink("{$dir}/{$f}.json") : file_put_contents("{$dir}/{$f}.json", $content);
            }
        }
    }

    public function testTheErrorLogIsReadFromWhereItStopped(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        try {
            file_put_contents($file, "[x] PHP Fatal error: old\n");
            $first = LogWatch::readNew($file, -1, 0);
            $this->assertSame([], $first['lines'], 'the first run starts at the end');

            file_put_contents($file, "[x] PHP Fatal error:  Uncaught Error: boom in /a.php:10\n[x] PHP Notice: fine\n[x] half a li", FILE_APPEND);
            $next = LogWatch::readNew($file, $first['offset'], $first['inode']);
            $this->assertCount(2, $next['lines']);
            $this->assertCount(1, LogWatch::serious($next['lines']));

            file_put_contents($file, "ne\n", FILE_APPEND);
            $rest = LogWatch::readNew($file, $next['offset'], $next['inode']);
            $this->assertSame(['[x] half a line'], $rest['lines']);

            // rotated: smaller than where we were, so read from the start
            file_put_contents($file, "[y] PHP Parse error: syntax\n");
            $rotated = LogWatch::readNew($file, $rest['offset'], $rest['inode']);
            $this->assertCount(1, LogWatch::serious($rotated['lines']));
        } finally {
            @unlink($file);
        }
    }

    public function testTheSameErrorOnDifferentLinesCountsOnce(): void
    {
        $top = LogWatch::commonest([
            '[28-Dec-2026 10:00:00 UTC] PHP Fatal error:  Uncaught Error: x in /a.php:10',
            '[28-Dec-2026 10:01:00 UTC] PHP Fatal error:  Uncaught Error: x in /a.php:12',
            '[28-Dec-2026 10:02:00 UTC] PHP Fatal error:  Allowed memory size exhausted',
        ], 5);
        $this->assertSame(2, reset($top));
        $this->assertCount(2, $top);
    }
}
