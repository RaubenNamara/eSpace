<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\App\Controllers\Student\MasteryController;

/**
 * My exam plan: the days left to the student's next exam, and what to study each day - the topics
 * they are weakest in first, then the ones they have not read. Today's topics are kept once given
 * (exam_plan_days), so they don't change while the student is studying; the days after today are
 * worked out again each time, from how the student is doing by then.
 */
final class ExamPlan
{
    private const WEAK = 50.0;
    private const GOOD = 60.0;
    private const MOST_A_DAY = 3;
    /** A topic studied this recently is not given again while others wait */
    private const REST_DAYS = 21;

    /** @return array{title: string, starts_on: string, days: int, term_end: bool}|null the next exam, else the end of term */
    public static function exam($db, int $studentId): ?array
    {
        $today = PracticeService::day()->format('Y-m-d');
        $stmt = $db->prepare(
            "SELECT title, starts_on, ends_on FROM exam_dates
             WHERE deleted_at IS NULL AND COALESCE(ends_on, starts_on) >= ?
               AND (class_level IS NULL OR class_level = '' OR class_level IN (
                 SELECT c.name FROM student_department_enrollments sde INNER JOIN classes c ON c.id = sde.class_id
                 WHERE sde.student_id = ? AND sde.status = 'active' AND sde.deleted_at IS NULL))
             ORDER BY starts_on LIMIT 1"
        );
        $stmt->execute([$today, $studentId]);
        $e = $stmt->fetch();
        $term = false;
        if (!$e) {
            $stmt = $db->prepare("SELECT name AS title, end_date AS starts_on FROM terms WHERE is_current = 1 AND end_date >= ? LIMIT 1");
            $stmt->execute([$today]);
            $e = $stmt->fetch();
            $term = true;
        }
        if (!$e) {
            return null;
        }
        $days = (int) (new \DateTime($today))->diff(new \DateTime($e['starts_on']))->format('%r%a');
        return ['title' => $term ? 'the end of ' . $e['title'] : $e['title'], 'starts_on' => $e['starts_on'], 'days' => max(0, $days), 'term_end' => $term];
    }

    /**
     * Topics worth studying, the most useful first, never one subject too many times in a row.
     * @param array $map MasteryController::compute()
     * @param array<int, string> $starts term id => first day
     * @param array<int, true> $rested topics studied lately
     * @return array<int, array{id: int, topic: string, subject: string, why: string, percentage: ?float, enote_id: ?int}>
     */
    public static function queue(array $map, array $starts, string $until, array $rested = []): array
    {
        $all = [];
        foreach ($map['subjects'] as $s) {
            foreach ($s['topics'] as $t) {
                if (!empty($t['from']) || (isset($starts[$t['term_id']]) && $starts[$t['term_id']] > $until)) {
                    continue; // another year's topic, or one not taught before the exam
                }
                $marks = array_filter(array_merge(
                    [$t['aoi']['percentage'] ?? null, $t['eoc']['percentage'] ?? null],
                    array_column($t['outcomes'], 'percentage')
                ), fn ($p) => $p !== null);
                $pct = $marks ? round(array_sum($marks) / count($marks), 1) : null;
                $e = $t['enote'];
                if ($pct === null && !$e) {
                    continue; // nothing on Tusome to study it with yet
                }
                [$why, $need] = match (true) {
                    $pct !== null && $pct < self::WEAK => ['weak', 100 - $pct],
                    $pct !== null && $pct < self::GOOD => ['nearly', 55],
                    $e && !$e['opened'] => ['new', 45],
                    $e && $e['total_pages'] > 0 && $e['pages_read'] < $e['total_pages'] => ['unfinished', 35],
                    default => ['again', 5 + (100 - ($pct ?? 70)) / 10],
                };
                $all[] = ['id' => (int) $t['id'], 'topic' => $t['topic'], 'subject' => $s['name'], 'why' => $why,
                    'percentage' => $pct, 'enote_id' => $e['id'] ?? null, 'need' => isset($rested[$t['id']]) ? $need - 200 : $need];
            }
        }
        $out = [];
        $recent = [];
        while ($all) {
            $best = null;
            foreach ($all as $i => $t) {
                // a subject just given waits its turn, unless this topic is much weaker
                $score = $t['need'] - ($t['subject'] === ($recent[0] ?? null) ? 40 : 0) - ($t['subject'] === ($recent[1] ?? null) ? 15 : 0);
                if ($best === null || $score > $best[1]) {
                    $best = [$i, $score];
                }
            }
            $t = $all[$best[0]];
            unset($all[$best[0]]);
            $recent = [$t['subject'], $recent[0] ?? null];
            unset($t['need']);
            $out[] = $t;
        }
        return $out;
    }

    /** How many topics a day to get through them all in time */
    public static function aDay(int $topics, int $days): int
    {
        return max(1, min(self::MOST_A_DAY, (int) ceil($topics / max(1, $days))));
    }

    /** Today's topics only, from what was already given: cheap enough for the dashboard. Null: not worked out yet */
    public static function today($db, int $studentId): ?array
    {
        $stmt = $db->prepare(
            "SELECT d.curriculum_topic_id AS id, ct.topic, s.name AS subject, d.done_at IS NOT NULL AS done
             FROM exam_plan_days d
             INNER JOIN enote_curriculum_topics ct ON ct.id = d.curriculum_topic_id AND ct.deleted_at IS NULL
             INNER JOIN subjects s ON s.id = ct.subject_id
             WHERE d.student_id = ? AND d.day = ? ORDER BY d.done_at IS NOT NULL, d.curriculum_topic_id"
        );
        $stmt->execute([$studentId, PracticeService::day()->format('Y-m-d')]);
        $rows = $stmt->fetchAll();
        return $rows ? array_map(fn ($r) => ['id' => (int) $r['id'], 'topic' => $r['topic'], 'subject' => $r['subject'], 'done' => (bool) $r['done']], $rows) : null;
    }

    /** The whole plan; gives today's topics if the student has none yet */
    public static function plan($db, int $studentId): array
    {
        $exam = self::exam($db, $studentId);
        $day = PracticeService::day();
        $today = $day->format('Y-m-d');

        $stmt = $db->prepare("SELECT day, curriculum_topic_id, why, done_at FROM exam_plan_days WHERE student_id = ? AND day >= ?");
        $stmt->execute([$studentId, PracticeService::day('-' . self::REST_DAYS . ' days')->format('Y-m-d')]);
        $rested = [];
        $given = [];
        foreach ($stmt->fetchAll() as $r) {
            if ($r['day'] === $today) {
                $given[(int) $r['curriculum_topic_id']] = $r;
            } elseif ($r['done_at']) {
                $rested[(int) $r['curriculum_topic_id']] = true;
            }
        }

        $starts = array_column($db->query("SELECT id, start_date FROM terms WHERE start_date IS NOT NULL")->fetchAll(), 'start_date', 'id');
        $queue = self::queue((new MasteryController())->compute($studentId), $starts, $exam['starts_on'] ?? $today, $rested);
        $byId = array_column($queue, null, 'id');
        $fresh = array_values(array_filter($queue, fn ($t) => !isset($rested[$t['id']])));
        $n = self::aDay(count($fresh), $exam['days'] ?? count($fresh));

        $now = array_intersect_key($given, $byId);
        if (!$now && $queue) {
            $ins = $db->prepare("INSERT IGNORE INTO exam_plan_days (student_id, day, curriculum_topic_id, why) VALUES (?, ?, ?, ?)");
            foreach (array_slice($queue, 0, $n) as $t) {
                $ins->execute([$studentId, $today, $t['id'], $t['why']]);
                $now[$t['id']] = ['why' => $t['why'], 'done_at' => null];
            }
        }
        $todays = [];
        foreach ($now as $id => $r) {
            $todays[] = ['why' => $r['why'], 'done' => (bool) $r['done_at']] + $byId[$id];
        }
        usort($todays, fn ($a, $b) => $a['done'] <=> $b['done']);

        // The week ahead, as it looks from today
        $rest = array_values(array_filter($fresh, fn ($t) => !isset($now[$t['id']])));
        $ahead = [];
        $left = min(6, max(0, ($exam['days'] ?? 7) - 1));
        for ($i = 0; $i < $left && $rest; $i++) {
            $ahead[] = ['day' => (clone $day)->modify('+' . ($i + 1) . ' day')->format('Y-m-d'), 'topics' => array_splice($rest, 0, $n)];
        }
        return [
            'exam' => $exam,
            'today' => $todays,
            'ahead' => $ahead,
            'later' => count($rest),
            'studied' => self::studied($db, $studentId),
            'weak' => count(array_filter($queue, fn ($t) => $t['why'] === 'weak')),
            'topics' => count($queue),
        ];
    }

    private static function studied($db, int $studentId): int
    {
        $stmt = $db->prepare("SELECT COUNT(DISTINCT curriculum_topic_id) FROM exam_plan_days WHERE student_id = ? AND done_at >= ?");
        $stmt->execute([$studentId, PracticeService::day('-' . self::REST_DAYS . ' days')->format('Y-m-d')]);
        return (int) $stmt->fetchColumn();
    }
}
