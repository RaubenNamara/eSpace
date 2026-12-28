<?php

declare(strict_types=1);

namespace eSpace\App\Support;

use eSpace\App\Services\SchemaUpdater;

/**
 * Is Tusome well? Used by GET /api/health (outside monitors such as UptimeRobot), by the
 * post-deploy check (scripts/health.php) and by the watchdog cron (scripts/watchdog.php).
 *
 * Each check is 'ok', 'warn' or 'fail':
 *  - database: the home school's database answers
 *  - platform: the platform database (schools, updates) answers
 *  - disk: free space where Tusome runs (warn under 2 GB, fail under 300 MB)
 *  - updates: every recorded school has had every database update, and none stopped
 *  - files: no PHP file on the server that is not in git (a deploy copies but never deletes, so a
 *    renamed or removed file stays behind - like the old config.php that broke sign-in), and no two
 *    files whose names differ only in capitals
 *  - jobs: scheduled jobs ran when they should (Support\Heartbeat)
 *
 * Overall: 'down' if the database fails, else 'degraded' if anything fails or warns, else 'ok'.
 */
final class Health
{
    /** @return array{status: string, checks: array<string, array{state: string, detail: string}>} */
    public static function run(): array
    {
        $checks = [
            'database' => self::guard(fn () => self::database()),
            'platform' => self::guard(fn () => self::platform()),
            'disk' => self::guard(fn () => self::disk()),
            'updates' => self::guard(fn () => self::updates()),
            'files' => self::guard(fn () => self::files()),
            'jobs' => self::guard(fn () => self::jobs()),
        ];
        return ['status' => self::overall($checks), 'checks' => $checks];
    }

    /** @param array<string, array{state: string}> $checks */
    public static function overall(array $checks): string
    {
        if (($checks['database']['state'] ?? 'ok') === 'fail') {
            return 'down';
        }
        foreach ($checks as $c) {
            if ($c['state'] !== 'ok') {
                return 'degraded';
            }
        }
        return 'ok';
    }

    private static function guard(callable $check): array
    {
        try {
            return $check();
        } catch (\Throwable $e) {
            return ['state' => 'fail', 'detail' => mb_substr($e->getMessage(), 0, 200)];
        }
    }

    private static function database(): array
    {
        \eSpace\Config\Database::getInstance()->query('SELECT 1')->fetchColumn();
        return ['state' => 'ok', 'detail' => 'answers'];
    }

    private static function platform(): array
    {
        $p = Tenant::platform();
        if (!$p) {
            return ['state' => 'ok', 'detail' => 'not used here'];
        }
        $p->query('SELECT 1')->fetchColumn();
        return ['state' => 'ok', 'detail' => 'answers'];
    }

    private static function disk(): array
    {
        $free = @disk_free_space(dirname(__DIR__, 2));
        if ($free === false) {
            return ['state' => 'ok', 'detail' => 'free space unknown'];
        }
        $gb = $free / 1073741824;
        $text = sprintf('%.1f GB free', $gb);
        return ['state' => $gb < 0.3 ? 'fail' : ($gb < 2 ? 'warn' : 'ok'), 'detail' => $text];
    }

    private static function updates(): array
    {
        $p = Tenant::platform();
        if (!$p) {
            return ['state' => 'ok', 'detail' => 'not used here'];
        }
        $updater = new SchemaUpdater($p);
        $waiting = [];
        $stopped = [];
        foreach ($p->query('SELECT id, code FROM schools ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC) as $s) {
            $recorded = $updater->recorded((int) $s['id']);
            if (!$recorded) {
                continue; // not marked in the portal yet: the updater skips it too
            }
            foreach ($recorded as $file => $r) {
                if ($r['status'] === 'failed') {
                    $stopped[] = "{$s['code']} ({$file})";
                }
            }
            $n = count($updater->pending((int) $s['id']));
            if ($n) {
                $waiting[] = "{$s['code']}: {$n}";
            }
        }
        if ($stopped) {
            return ['state' => 'fail', 'detail' => 'Stopped: ' . implode(', ', array_slice($stopped, 0, 5))];
        }
        if ($waiting) {
            return ['state' => 'warn', 'detail' => 'Waiting: ' . implode(', ', $waiting)];
        }
        return ['state' => 'ok', 'detail' => 'every school up to date'];
    }

    /** backend/storage/deploy-manifest.txt: the files git has, written by each deploy */
    public static function manifestPath(): string
    {
        return dirname(__DIR__, 2) . '/storage/deploy-manifest.txt';
    }

    private static function files(): array
    {
        $backend = dirname(__DIR__, 2);
        $onDisk = [];
        foreach (['app', 'config', 'public', 'routes', 'scripts'] as $dir) {
            if (!is_dir("{$backend}/{$dir}")) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$backend}/{$dir}", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                    $onDisk[] = 'backend/' . str_replace('\\', '/', substr($file->getPathname(), strlen($backend) + 1));
                }
            }
        }
        $problems = self::strayFiles($onDisk, is_file(self::manifestPath()) ? (file(self::manifestPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : null);
        if ($problems) {
            return ['state' => 'warn', 'detail' => 'Not in git: ' . implode(', ', array_slice($problems, 0, 6)) . (count($problems) > 6 ? ' and ' . (count($problems) - 6) . ' more' : '')];
        }
        return ['state' => 'ok', 'detail' => count($onDisk) . ' PHP files, all in git'];
    }

    /**
     * PHP files on the server that git does not have (when a deploy manifest exists), and any two
     * whose names differ only in capitals.
     *
     * @param string[] $onDisk paths like backend/app/X.php
     * @param string[]|null $manifest git's files, or null when there is no manifest
     * @return string[]
     */
    public static function strayFiles(array $onDisk, ?array $manifest): array
    {
        $out = [];
        $byLower = [];
        foreach ($onDisk as $path) {
            $byLower[strtolower($path)][] = $path;
        }
        foreach ($byLower as $paths) {
            if (count($paths) > 1) {
                $out[] = implode(' and ', $paths) . ' (same name, different capitals)';
            }
        }
        if ($manifest !== null) {
            $known = array_flip(array_map('trim', $manifest));
            foreach ($onDisk as $path) {
                if (!isset($known[$path])) {
                    $out[] = $path;
                }
            }
        }
        return array_values(array_unique($out));
    }

    private static function jobs(): array
    {
        $late = [];
        $failed = [];
        foreach (Heartbeat::status() as $job => $s) {
            if ($s['state'] === 'late') {
                $late[] = $s['label'];
            } elseif ($s['state'] === 'failed') {
                $failed[] = $s['label'] . ($s['note'] ? " ({$s['note']})" : '');
            }
        }
        if ($failed) {
            return ['state' => 'fail', 'detail' => 'Last run failed: ' . implode('; ', $failed)];
        }
        if ($late) {
            return ['state' => 'warn', 'detail' => 'Late: ' . implode('; ', $late)];
        }
        return ['state' => 'ok', 'detail' => 'on time (jobs never run here are not counted)'];
    }
}
