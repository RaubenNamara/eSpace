<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * Scheduled jobs (cron) say when they last ran, so a job that quietly stopped is noticed: the
 * health check (Support\Health) reports a job as late once it is older than its expected gap.
 * Each beat is a small file in backend/storage/heartbeats.
 */
final class Heartbeat
{
    /** job => [what it is, hours after which it is late] */
    public const JOBS = [
        'watchdog' => ['Watchdog (errors and health, every 15 minutes)', 1],
        'backup_check' => ['Nightly backup check', 30],
        'parent_digests' => ['Weekly parent emails', 24 * 8],
        'demo_reset' => ['Weekly demo school rebuild', 24 * 8],
    ];

    public static function dir(): string
    {
        return dirname(__DIR__, 2) . '/storage/heartbeats';
    }

    public static function beat(string $job, bool $ok = true, string $note = ''): void
    {
        if (!preg_match('/^[a-z_]+$/', $job)) {
            return;
        }
        $dir = self::dir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . "/{$job}.json", json_encode(['at' => time(), 'ok' => $ok, 'note' => mb_substr($note, 0, 300)]), LOCK_EX);
    }

    /** @return array{at: int, ok: bool, note: string}|null */
    public static function last(string $job): ?array
    {
        $file = self::dir() . "/{$job}.json";
        if (!preg_match('/^[a-z_]+$/', $job) || !is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) && isset($data['at']) ? ['at' => (int) $data['at'], 'ok' => (bool) ($data['ok'] ?? true), 'note' => (string) ($data['note'] ?? '')] : null;
    }

    /**
     * Each known job: 'never' (not set up here), 'ok', 'late' or 'failed' (its last run said so).
     *
     * @return array<string, array{label: string, state: string, last_at: ?string, note: string}>
     */
    public static function status(?int $now = null): array
    {
        $now ??= time();
        $out = [];
        foreach (self::JOBS as $job => [$label, $hours]) {
            $last = self::last($job);
            $state = $last === null ? 'never' : (!$last['ok'] ? 'failed' : ($now - $last['at'] > $hours * 3600 ? 'late' : 'ok'));
            $out[$job] = [
                'label' => $label,
                'state' => $state,
                'last_at' => $last ? date('c', $last['at']) : null,
                'note' => $last['note'] ?? '',
            ];
        }
        return $out;
    }
}
