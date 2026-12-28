<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * Maintenance mode: the developer portal's "Suspend Tusome" switch, for while the team updates or
 * upgrades the system. Every school and learner is held on a "Tusome is being updated" screen
 * until it is switched off again.
 *
 * The switch is a file (backend/storage/flags/maintenance.json), not a database row, so it still
 * works while a database is down or half-way through an upgrade. Deploys never copy backend/storage,
 * so a deploy does not switch it off either.
 *
 * Let through while it is on (public/index.php):
 *   - the developer portal itself (/api/devportal/*), so the team can switch it off again
 *   - GET /api/maintenance, which the "being updated" screen asks to know when to reopen
 *   - anyone signed in to the developer portal in the same browser, so the team can try the
 *     system out before opening it again
 */
final class Maintenance
{
    private static function file(): string
    {
        return dirname(__DIR__, 2) . '/storage/flags/maintenance.json';
    }

    /** The current state, or null when Tusome is open */
    public static function current(): ?array
    {
        $file = self::file();
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        // a file that can't be read still means "suspended" - safer than opening by mistake
        return is_array($data) ? $data : ['message' => '', 'until' => null, 'started_at' => null, 'started_by' => null];
    }

    public static function start(string $message, ?string $until, ?string $startedBy): array
    {
        $state = [
            'message' => mb_substr(trim($message), 0, 500),
            'until' => $until,
            'started_at' => gmdate('c'),
            'started_by' => $startedBy,
        ];
        $dir = dirname(self::file());
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (@file_put_contents(self::file(), json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
            throw new \RuntimeException('Could not write ' . self::file() . ' - check that backend/storage/flags can be written to.');
        }
        return $state;
    }

    public static function stop(): void
    {
        $file = self::file();
        if (is_file($file) && !@unlink($file)) {
            throw new \RuntimeException('Could not remove ' . $file . ' - delete it by hand to open Tusome again.');
        }
    }

    /** What the public is told: the state without who switched it on */
    public static function publicState(?array $state): array
    {
        return [
            'on' => $state !== null,
            'message' => $state['message'] ?? '',
            'until' => $state['until'] ?? null,
            'started_at' => $state['started_at'] ?? null,
            'bypass' => $state !== null && self::teamMember(),
        ];
    }

    /** True when this browser is signed in to the developer portal */
    public static function teamMember(): bool
    {
        return !empty($_SESSION['dev_admin_id']);
    }

    /**
     * Run before every request (public/index.php): the state to stop it with, or null to let it through
     */
    public static function blocks(): ?array
    {
        $state = self::current();
        if ($state === null || self::teamMember()) {
            return null;
        }
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $at = strpos($path, '/api/');
        $path = $at === false ? $path : substr($path, $at);
        if (str_starts_with($path, '/api/devportal/') || $path === '/api/maintenance') {
            return null;
        }
        return $state;
    }
}
