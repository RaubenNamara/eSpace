<?php

declare(strict_types=1);

namespace eSpace\App\Utils;

/**
 * Exam fairness signs across an assessment's handed-in scripts, shown beside the own-work checks
 * (Teacher\MarkingController::integrity) for the teacher to judge. Nothing is decided here: each
 * sign has innocent explanations (a strong learner, a shared lab computer), so they only point at
 * scripts worth a second look.
 *
 *  - tooFast: finished in well under the usual time, with a high mark
 *  - sharedDevices: one device (browser) handed in scripts for different learners
 *  - otherPlaces: the learner's account was signed in on another device during their attempt
 */
final class ExamFairness
{
    /** fewer handed-in scripts than this, and there is no "usual time" to compare with */
    public const MIN_SCRIPTS = 5;
    /** a usual time shorter than this (minutes) is a quick quiz: speed says nothing */
    public const MIN_MEDIAN_MINUTES = 5.0;
    /** "well under": below this share of the usual time, and below FAST_FLOOR minutes at least */
    public const FAST_SHARE = 0.3;
    public const FAST_FLOOR = 2.0;
    public const HIGH_PERCENT = 70.0;

    /**
     * @param array<int, array{minutes: ?float, percent: ?float}> $scripts by submission id
     * @return array<int, array{minutes: float, median: float, percent: int}>
     */
    public static function tooFast(array $scripts): array
    {
        $times = [];
        foreach ($scripts as $s) {
            if ($s['minutes'] !== null && $s['minutes'] > 0) {
                $times[] = (float) $s['minutes'];
            }
        }
        if (count($times) < self::MIN_SCRIPTS) {
            return [];
        }
        $median = self::median($times);
        if ($median < self::MIN_MEDIAN_MINUTES) {
            return [];
        }
        $limit = max(self::FAST_FLOOR, self::FAST_SHARE * $median);
        $out = [];
        foreach ($scripts as $id => $s) {
            if ($s['minutes'] === null || $s['minutes'] <= 0 || $s['percent'] === null) {
                continue;
            }
            if ($s['minutes'] < $limit && $s['percent'] >= self::HIGH_PERCENT) {
                $out[$id] = ['minutes' => round((float) $s['minutes'], 1), 'median' => round($median, 1), 'percent' => (int) round((float) $s['percent'])];
            }
        }
        return $out;
    }

    /**
     * @param array<int, array{student_id: int, name: string, device: ?string, at: ?int}> $scripts by submission id
     * @return array<int, array<int, array{submission_id: int, student_name: string, minutes_apart: ?int}>>
     */
    public static function sharedDevices(array $scripts): array
    {
        $byDevice = [];
        foreach ($scripts as $id => $s) {
            if (!empty($s['device'])) {
                $byDevice[$s['device']][$id] = $s;
            }
        }
        $out = [];
        foreach ($byDevice as $group) {
            if (count(array_unique(array_column($group, 'student_id'))) < 2) {
                continue;
            }
            foreach ($group as $id => $s) {
                foreach ($group as $otherId => $o) {
                    if ($otherId === $id || $o['student_id'] === $s['student_id']) {
                        continue;
                    }
                    $out[$id][] = [
                        'submission_id' => $otherId,
                        'student_name' => $o['name'],
                        'minutes_apart' => $s['at'] !== null && $o['at'] !== null ? (int) round(abs($s['at'] - $o['at']) / 60) : null,
                    ];
                }
            }
        }
        return $out;
    }

    /**
     * Sign-ins to the learner's account during the attempt (started .. handed in) from a device
     * other than the one that handed it in. With no device id on a sign-in (older rows), a
     * different address counts instead.
     *
     * @param array{start: ?int, end: ?int, device: ?string, ip: ?string} $script
     * @param array<int, array{at: int, device: ?string, ip: ?string}> $logins
     * @return array{count: int, first_at: int}|null
     */
    public static function otherPlaces(array $script, array $logins): ?array
    {
        if ($script['start'] === null || $script['end'] === null || $script['end'] < $script['start']) {
            return null;
        }
        $count = 0;
        $first = null;
        foreach ($logins as $l) {
            if ($l['at'] < $script['start'] || $l['at'] > $script['end']) {
                continue;
            }
            $elsewhere = !empty($l['device']) && !empty($script['device'])
                ? $l['device'] !== $script['device']
                : (!empty($l['ip']) && !empty($script['ip']) && $l['ip'] !== $script['ip']);
            if ($elsewhere) {
                $count++;
                $first = $first === null ? $l['at'] : min($first, $l['at']);
            }
        }
        return $count ? ['count' => $count, 'first_at' => (int) $first] : null;
    }

    /** @param float[] $values */
    public static function median(array $values): float
    {
        sort($values);
        $n = count($values);
        if ($n === 0) {
            return 0.0;
        }
        $mid = intdiv($n, 2);
        return $n % 2 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }
}
