<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use PDO;

/**
 * Which parts of Tusome people open, how long they stay and where they get stuck: table module_use.
 * The app counts (frontend/src/composables/useModuleUse.ts) and sends the counts with its presence
 * signal; the report is Admin\ModuleUseController. No page content, and nobody is named in the report.
 */
final class ModuleUse
{
    private const KEEP_DAYS = 400;
    private const COUNTS = ['visits', 'seconds', 'quick', 'stuck', 'errors', 'help', 'trouble'];
    /** whose menu pages each role can open */
    private const AREAS = ['student' => ['student'], 'teacher' => ['teacher'], 'hod' => ['hod', 'teacher'], 'admin' => ['admin'], 'super_admin' => ['admin']];

    /**
     * What a browser sent, made safe: only this role's modules, sane numbers, no more than 20 lines
     * @return array<int, array<string, int|string>>
     */
    public static function clean(mixed $sent, string $role): array
    {
        $out = [];
        foreach (array_slice(is_array($sent) ? $sent : [], 0, 20) as $line) {
            $module = is_array($line) && is_string($line['module'] ?? null) ? $line['module'] : '';
            if (strlen($module) > 60 || !preg_match('#^/([a-z]+)/[a-z-]+(/[a-z-]+)?$#D', $module, $m) || !in_array($m[1], self::AREAS[$role] ?? [], true)) {
                continue;
            }
            $n = ['module' => $module];
            foreach (self::COUNTS as $c) {
                $n[$c] = is_numeric($line[$c] ?? null) ? max(0, min($c === 'seconds' ? 3600 : 50, (int) $line[$c])) : 0;
            }
            foreach (['quick', 'stuck', 'errors', 'help', 'trouble'] as $c) {
                $n[$c] = min($n[$c], max(1, $n['visits'])); // trouble can come after its visit was already sent
            }
            if ($n['visits'] || $n['seconds'] || $n['trouble']) {
                $out[] = $n;
            }
        }
        return $out;
    }

    /** @param array<int, array<string, int|string>> $lines from clean() */
    public static function add(PDO $db, string $role, int $userId, array $lines): void
    {
        $sql = 'INSERT INTO module_use (day, module, role, user_id, ' . implode(', ', self::COUNTS) . ') VALUES (CURDATE(), ?, ?, ?' . str_repeat(', ?', count(self::COUNTS))
            . ') ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn ($c) => "$c = LEAST($c + VALUES($c), " . ($c === 'seconds' ? 86400 : 60000) . ')', self::COUNTS));
        $stmt = $db->prepare($sql);
        foreach ($lines as $l) {
            $stmt->execute([$l['module'], $role === 'super_admin' ? 'admin' : $role, $userId, ...array_map(fn ($c) => $l[$c], self::COUNTS)]);
        }
        if (random_int(1, 1000) === 1) {
            $db->exec('DELETE FROM module_use WHERE day < CURDATE() - INTERVAL ' . self::KEEP_DAYS . ' DAY LIMIT 5000');
        }
    }

    /**
     * The day, week (from Monday) or month a date falls in, up to today, and the same days of the one before
     * @return array{from: string, to: string, before_from: string, before_to: string}
     */
    public static function period(string $span, string $date, string $today): array
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $now = new \DateTimeImmutable($today);
        if (!$day || $day->format('Y-m-d') !== $date || $day > $now) {
            $day = $now;
        }
        [$from, $end, $before] = match ($span) {
            'day' => [$day, $day, $day->modify('-1 day')],
            'month' => [$day->modify('first day of this month'), $day->modify('last day of this month'), $day->modify('first day of last month')],
            default => [$day->modify('monday this week'), $day->modify('sunday this week'), $day->modify('monday this week')->modify('-7 days')],
        };
        $whole = $end <= $now;
        $to = $whole ? $end : $now;
        // a week or month that is not over is compared with as many days of the one before
        $beforeTo = $whole ? $from->modify('-1 day') : min($before->modify('+' . $from->diff($to)->days . ' days'), $from->modify('-1 day'));
        return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'before_from' => $before->format('Y-m-d'), 'before_to' => $beforeTo->format('Y-m-d')];
    }

    /**
     * One day, week or month: each module, against the one before; and the days of the week, or the
     * weeks of the month, inside it.
     * @return array{from: string, to: string, since: ?string, active: array<string, int>, active_before: array<string, int>, modules: array<string, array<string, int>>, parts: array<int, array{area: string, from: string, people: int, top: string}>}
     */
    public static function report(PDO $db, string $span, string $date): array
    {
        $p = self::period($span, $date, date('Y-m-d'));
        $now = [$p['from'], $p['to']];
        $before = [$p['before_from'], $p['before_to']];
        $who = "CONCAT(role, ':', user_id)";
        $area = "SUBSTRING_INDEX(SUBSTRING(module, 2), '/', 1)";
        $sums = implode(', ', array_map(fn ($c) => "SUM($c) AS $c", self::COUNTS));
        $get = function (string $sql, array $with, int $mode = PDO::FETCH_ASSOC) use ($db): array {
            $stmt = $db->prepare($sql);
            $stmt->execute($with);
            return $stmt->fetchAll($mode);
        };

        $modules = [];
        foreach ($get(
            "SELECT module, SUM(visits > 0) AS people, SUM(days > 1) AS returned, $sums FROM (
                 SELECT module, role, user_id, SUM(visits > 0) AS days, $sums FROM module_use WHERE day BETWEEN ? AND ? GROUP BY module, role, user_id
             ) u GROUP BY module", $now
        ) as $r) {
            $modules[$r['module']] = array_map('intval', array_diff_key($r, ['module' => 1])) + ['people_before' => 0];
        }
        foreach ($get("SELECT module, COUNT(DISTINCT $who) FROM module_use WHERE day BETWEEN ? AND ? AND visits > 0 GROUP BY module", $before, PDO::FETCH_KEY_PAIR) as $module => $people) {
            $modules[$module] ??= array_fill_keys(['people', 'returned', ...self::COUNTS], 0);
            $modules[$module]['people_before'] = (int) $people;
        }
        $active = "SELECT $area AS area, COUNT(DISTINCT $who) FROM module_use WHERE day BETWEEN ? AND ? GROUP BY area";

        $parts = [];
        if ($span !== 'day') {
            $part = $span === 'month' ? 'GREATEST(day - INTERVAL WEEKDAY(day) DAY, ?)' : 'GREATEST(day, ?)';
            foreach ($get("SELECT $area AS area, $part AS part, COUNT(DISTINCT $who) AS people FROM module_use WHERE day BETWEEN ? AND ? GROUP BY area, part ORDER BY part", [$p['from'], ...$now]) as $r) {
                $parts[$r['area'] . $r['part']] = ['area' => $r['area'], 'from' => $r['part'], 'people' => (int) $r['people'], 'top' => ''];
            }
            // the page most people opened in each, the dashboards left out (everyone lands there)
            foreach ($get("SELECT $area AS area, $part AS part, module FROM module_use WHERE day BETWEEN ? AND ? AND visits > 0 AND module NOT LIKE '%/dashboard'
                           GROUP BY area, part, module ORDER BY COUNT(DISTINCT $who) DESC, SUM(visits) DESC, module", [$p['from'], ...$now]) as $r) {
                if (isset($parts[$r['area'] . $r['part']]) && $parts[$r['area'] . $r['part']]['top'] === '') {
                    $parts[$r['area'] . $r['part']]['top'] = $r['module'];
                }
            }
        }
        return $p + [
            'since' => $db->query('SELECT MIN(day) FROM module_use')->fetchColumn() ?: null,
            'active' => array_map('intval', $get($active, $now, PDO::FETCH_KEY_PAIR)),
            'active_before' => array_map('intval', $get($active, $before, PDO::FETCH_KEY_PAIR)),
            'modules' => $modules,
            'parts' => array_values($parts),
        ];
    }
}
