<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ClassHealthService;

/**
 * "Tusome at your school" - the monthly impact report for the head teacher and the board.
 * One calendar month of learning on Tusome, against the month before: learners and teachers
 * active, notes read, assessments set, handed in, marked and passed, learning outcomes achieved,
 * live classes, then class by class, the teachers who did the most, and week by week.
 * Online learning only - nothing here comes from the school office.
 *
 * With ?week= it is the head teacher's weekly page: the same report for one week (Monday to
 * Sunday) against the week before, day by day. Both say which subjects fell and which teachers
 * may need a hand.
 *
 * GET /admin/impact-report?month=YYYY-MM   or   ?week=YYYY-MM-DD (any day of the week)
 */
class ImpactReportController extends Controller
{
    private const PASS_FROM = 50.0;

    public function index(): void
    {
        if (!$this->isAuthenticated() || !in_array($this->getCurrentUserRole(), ['admin', 'super_admin'], true)) {
            $this->forbidden();
            return;
        }
        // a long read-only report: the read replica when there is one (Database::read)
        $db = \eSpace\Config\Database::read();

        $month = (string) $this->query('month', '');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = date('Y-m');
        }
        $from = $month . '-01 00:00:00';
        $to = date('Y-m-t 23:59:59', strtotime($from));
        $pFrom = date('Y-m-01 00:00:00', strtotime($from . ' -1 month'));
        $pTo = date('Y-m-t 23:59:59', strtotime($pFrom));
        // subjects are compared with the month before; a week is compared with the four weeks before it
        [$sFrom, $sTo] = [$pFrom, $pTo];
        $week = (string) $this->query('week', '');
        $week = preg_match('/^\d{4}-\d{2}-\d{2}$/', $week) && strtotime($week) ? date('Y-m-d', strtotime('monday this week', strtotime($week))) : null;
        if ($week !== null) {
            $from = $week . ' 00:00:00';
            $to = date('Y-m-d 23:59:59', strtotime($week . ' +6 days'));
            $pFrom = date('Y-m-d 00:00:00', strtotime($week . ' -7 days'));
            $pTo = date('Y-m-d 23:59:59', strtotime($week . ' -1 day'));
            [$sFrom, $sTo] = [date('Y-m-d 00:00:00', strtotime($week . ' -28 days')), $pTo];
        }

        $one = function (string $sql, array $p) use ($db) {
            try {
                $s = $db->prepare($sql);
                $s->execute($p);
                return $s->fetchColumn();
            } catch (\PDOException $e) {
                return 0;
            }
        };
        $all = function (string $sql, array $p) use ($db): array {
            try {
                $s = $db->prepare($sql);
                $s->execute($p);
                return $s->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e) {
                return [];
            }
        };

        $roll = (int) $one(
            "SELECT COUNT(DISTINCT s.id) FROM students s
             INNER JOIN student_department_enrollments sde ON sde.student_id = s.id AND sde.deleted_at IS NULL AND sde.status = 'active'
             WHERE s.deleted_at IS NULL",
            []
        );
        $teachersOnRoll = (int) $one("SELECT COUNT(*) FROM teachers WHERE deleted_at IS NULL AND COALESCE(is_active, 1) = 1", []);

        // Everything that is counted for a month - run for this month and the one before
        $figures = function (string $f, string $t) use ($one): array {
            $w = [$f, $t];
            $returned = $one(
                "SELECT CONCAT(COUNT(*), '|', COALESCE(AVG(percentage), ''), '|', SUM(percentage >= " . self::PASS_FROM . "))
                 FROM assignment_submissions WHERE deleted_at IS NULL AND status = 'returned' AND percentage IS NOT NULL AND released_at BETWEEN ? AND ?",
                $w
            );
            [$marked, $avg, $passed] = array_pad(explode('|', (string) $returned), 3, '');
            return [
                'active_learners' => (int) $one('SELECT COUNT(DISTINCT student_id) FROM student_logins WHERE logged_in_at BETWEEN ? AND ?', $w),
                'sign_ins' => (int) $one('SELECT COUNT(*) FROM student_logins WHERE logged_in_at BETWEEN ? AND ?', $w),
                'active_teachers' => (int) $one("SELECT COUNT(DISTINCT user_id) FROM login_logs WHERE role IN ('teacher', 'hod') AND logged_in_at BETWEEN ? AND ?", $w),
                'topics_published' => (int) $one("SELECT COUNT(*) FROM enote_topics WHERE deleted_at IS NULL AND status = 'published' AND published_at BETWEEN ? AND ?", $w),
                'topics_read' => (int) $one('SELECT COUNT(*) FROM enote_progress WHERE last_read_at BETWEEN ? AND ?', $w),
                // finished = read to the last page (the farthest page reached, as eNotes count it)
                'topics_finished' => (int) $one(
                    'SELECT COUNT(*) FROM enote_progress ep WHERE ep.last_read_at BETWEEN ? AND ?
                       AND ep.pages_completed >= GREATEST(1, (SELECT COUNT(*) FROM enote_pages pg WHERE pg.topic_id = ep.topic_id AND pg.is_active = 1 AND pg.deleted_at IS NULL))',
                    $w
                ),
                'readers' => (int) $one('SELECT COUNT(DISTINCT student_id) FROM enote_progress WHERE last_read_at BETWEEN ? AND ?', $w),
                'assessments_set' => (int) $one("SELECT COUNT(*) FROM assignments WHERE deleted_at IS NULL AND status = 'published' AND COALESCE(published_at, created_at) BETWEEN ? AND ?", $w),
                'handed_in' => (int) $one("SELECT COUNT(*) FROM assignment_submissions WHERE deleted_at IS NULL AND status <> 'in_progress' AND submitted_at BETWEEN ? AND ?", $w),
                'marked' => (int) $marked,
                'average' => $avg !== '' ? (int) round((float) $avg) : null,
                'passed' => (int) $passed,
                'live_classes' => (int) $one("SELECT COUNT(*) FROM live_classes WHERE deleted_at IS NULL AND status IN ('started', 'ended') AND COALESCE(actual_start, scheduled_start) BETWEEN ? AND ?", $w),
                'live_attendances' => (int) $one('SELECT COUNT(*) FROM live_class_attendance WHERE COALESCE(join_time, created_at) BETWEEN ? AND ?', $w),
                'revision_days' => (int) $one('SELECT COUNT(*) FROM revision_days WHERE day BETWEEN ? AND ?', [substr($f, 0, 10), substr($t, 0, 10)]),
            ];
        };
        $now = $figures($from, $to);
        $before = $figures($pFrom, $pTo);

        // Learning outcomes: learner x outcome results from work returned this month, achieved at 60%+
        $pairs = $all(
            "SELECT sb.student_id, alo.learning_outcome_id, AVG(sb.percentage) AS pct
             FROM assignment_learning_outcomes alo
             INNER JOIN assignments a ON a.id = alo.assignment_id AND a.deleted_at IS NULL
             INNER JOIN assignment_submissions sb ON sb.assignment_id = a.id AND sb.deleted_at IS NULL AND sb.status = 'returned'
                    AND sb.percentage IS NOT NULL AND sb.released_at BETWEEN ? AND ?
             GROUP BY sb.student_id, alo.learning_outcome_id",
            [$from, $to]
        );
        $achieved = count(array_filter($pairs, fn($r) => (float) $r['pct'] >= ClassHealthService::ACHIEVED_FROM));
        $now['outcome_results'] = count($pairs);
        $now['outcomes_achieved'] = $achieved;

        // Class by class
        $classes = $all(
            "SELECT c.id, c.name, c.stream_name,
                    COUNT(DISTINCT s.id) AS learners,
                    COUNT(DISTINCT sl.student_id) AS active,
                    (SELECT COUNT(*) FROM assignment_submissions sb INNER JOIN students s2 ON s2.id = sb.student_id
                     WHERE s2.class_id = c.id AND sb.deleted_at IS NULL AND sb.status <> 'in_progress' AND sb.submitted_at BETWEEN :f1 AND :t1) AS handed_in,
                    (SELECT AVG(sb.percentage) FROM assignment_submissions sb INNER JOIN students s3 ON s3.id = sb.student_id
                     WHERE s3.class_id = c.id AND sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.percentage IS NOT NULL AND sb.released_at BETWEEN :f2 AND :t2) AS average,
                    (SELECT COUNT(*) FROM enote_progress ep INNER JOIN students s4 ON s4.id = ep.student_id
                     WHERE s4.class_id = c.id AND ep.last_read_at BETWEEN :f3 AND :t3) AS topics_read
             FROM classes c
             INNER JOIN students s ON s.class_id = c.id AND s.deleted_at IS NULL
             LEFT JOIN student_logins sl ON sl.student_id = s.id AND sl.logged_in_at BETWEEN :f4 AND :t4
             WHERE c.deleted_at IS NULL
             GROUP BY c.id, c.name, c.stream_name
             ORDER BY c.name, c.stream_name",
            ['f1' => $from, 't1' => $to, 'f2' => $from, 't2' => $to, 'f3' => $from, 't3' => $to, 'f4' => $from, 't4' => $to]
        );
        $classes = array_map(fn($c) => [
            'label' => $c['name'] . ($c['stream_name'] ? ' ' . $c['stream_name'] : ''),
            'learners' => (int) $c['learners'],
            'active' => (int) $c['active'],
            'handed_in' => (int) $c['handed_in'],
            'average' => $c['average'] !== null ? (int) round((float) $c['average']) : null,
            'topics_read' => (int) $c['topics_read'],
        ], $classes);

        // Teachers: what each did this month on Tusome, the busiest first
        $teachers = $all(
            "SELECT t.id, t.first_name, t.last_name,
                    (SELECT COUNT(*) FROM assignments a WHERE a.teacher_id = t.id AND a.deleted_at IS NULL AND a.status = 'published' AND COALESCE(a.published_at, a.created_at) BETWEEN :f1 AND :t1) AS assessments,
                    (SELECT COUNT(*) FROM enote_topics e WHERE e.teacher_id = t.id AND e.deleted_at IS NULL AND e.status = 'published' AND e.published_at BETWEEN :f2 AND :t2) AS enotes,
                    (SELECT COUNT(*) FROM assignment_submissions sb INNER JOIN assignments a2 ON a2.id = sb.assignment_id
                     WHERE a2.teacher_id = t.id AND sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.released_at BETWEEN :f3 AND :t3) AS marked,
                    (SELECT COUNT(*) FROM live_classes lc WHERE lc.created_by = t.id AND lc.deleted_at IS NULL AND lc.status IN ('started', 'ended') AND COALESCE(lc.actual_start, lc.scheduled_start) BETWEEN :f4 AND :t4) AS live
             FROM teachers t WHERE t.deleted_at IS NULL AND COALESCE(t.is_active, 1) = 1",
            ['f1' => $from, 't1' => $to, 'f2' => $from, 't2' => $to, 'f3' => $from, 't3' => $to, 'f4' => $from, 't4' => $to]
        );
        $teachers = array_map(fn($t) => [
            'name' => ucwords(strtolower(trim($t['first_name'] . ' ' . $t['last_name']))),
            'assessments' => (int) $t['assessments'],
            'enotes' => (int) $t['enotes'],
            'marked' => (int) $t['marked'],
            'live' => (int) $t['live'],
        ], $teachers);
        $busy = array_values(array_filter($teachers, fn($t) => $t['assessments'] + $t['enotes'] + $t['marked'] + $t['live'] > 0));
        usort($busy, fn($a, $b) => ($b['assessments'] + $b['enotes'] + $b['marked'] + $b['live']) <=> ($a['assessments'] + $a['enotes'] + $a['marked'] + $a['live']));

        // Week by week through the month (weeks start on Monday)
        $weeks = [];
        $start = strtotime($from);
        $end = strtotime($to);
        $cursor = $start;
        while ($cursor <= $end) {
            $weekEnd = min($end, strtotime(($week !== null ? 'today' : 'sunday this week') . ' 23:59:59', $cursor));
            $wf = date('Y-m-d H:i:s', $cursor);
            $wt = date('Y-m-d H:i:s', $weekEnd);
            $weeks[] = [
                'from' => substr($wf, 0, 10),
                'to' => substr($wt, 0, 10),
                'active_learners' => (int) $one('SELECT COUNT(DISTINCT student_id) FROM student_logins WHERE logged_in_at BETWEEN ? AND ?', [$wf, $wt]),
                'handed_in' => (int) $one("SELECT COUNT(*) FROM assignment_submissions WHERE deleted_at IS NULL AND status <> 'in_progress' AND submitted_at BETWEEN ? AND ?", [$wf, $wt]),
                'topics_read' => (int) $one('SELECT COUNT(*) FROM enote_progress WHERE last_read_at BETWEEN ? AND ?', [$wf, $wt]),
            ];
            $cursor = $weekEnd + 1;
        }

        // Subjects: the average on returned work against before. Few results say little, so both need five
        $average = "SELECT s.name, COUNT(*) AS n, AVG(sb.percentage) AS average FROM assignment_submissions sb
             INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL INNER JOIN subjects s ON s.id = a.subject_id
             WHERE sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.percentage IS NOT NULL AND sb.released_at BETWEEN ? AND ? GROUP BY s.id, s.name ORDER BY s.name";
        $was = array_column($all($average, [$sFrom, $sTo]), null, 'name');
        $subjects = array_map(function ($s) use ($was) {
            $b = $was[$s['name']] ?? null;
            return ['name' => $s['name'], 'results' => (int) $s['n'], 'average' => (int) round((float) $s['average']),
                'change' => $b && (int) $b['n'] >= 5 && (int) $s['n'] >= 5 ? (int) round((float) $s['average']) - (int) round((float) $b['average']) : null];
        }, $all($average, [$from, $to]));
        usort($subjects, fn ($a, $b) => ($a['change'] ?? 0) <=> ($b['change'] ?? 0) ?: $a['average'] <=> $b['average']);

        // Teachers who may need a hand, as things stand today: marking that has waited over a week,
        // pages learners say they are lost on, no work set for three weeks in term time
        $support = [];
        $inTerm = (bool) $one('SELECT COUNT(*) FROM terms WHERE is_current = 1 AND start_date <= DATE_SUB(CURDATE(), INTERVAL 21 DAY) AND end_date >= CURDATE()', []);
        foreach ($all(
            "SELECT t.first_name, t.last_name,
                    (SELECT COUNT(*) FROM assignment_submissions sb INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL
                     WHERE a.teacher_id = t.id AND sb.deleted_at IS NULL AND sb.status IN ('submitted', 'marking') AND sb.submitted_at < DATE_SUB(NOW(), INTERVAL 7 DAY)) AS waiting,
                    (SELECT COUNT(*) FROM enote_page_lost l INNER JOIN enote_topics et ON et.id = l.topic_id AND et.deleted_at IS NULL
                     WHERE et.teacher_id = t.id AND l.cleared_at IS NULL AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS lost,
                    (SELECT COUNT(*) FROM assignments a WHERE a.teacher_id = t.id AND a.deleted_at IS NULL AND a.status = 'published') AS ever,
                    (SELECT COUNT(*) FROM assignments a WHERE a.teacher_id = t.id AND a.deleted_at IS NULL AND a.status = 'published' AND COALESCE(a.published_at, a.created_at) >= DATE_SUB(NOW(), INTERVAL 21 DAY)) AS lately
             FROM teachers t WHERE t.deleted_at IS NULL AND COALESCE(t.is_active, 1) = 1",
            []
        ) as $t) {
            $why = array_values(array_filter([
                (int) $t['waiting'] ? (int) $t['waiting'] . ((int) $t['waiting'] === 1 ? ' script has' : ' scripts have') . ' waited over a week for marking' : null,
                (int) $t['lost'] >= 5 ? (int) $t['lost'] . ' learners say they are lost on their eNotes' : null,
                $inTerm && (int) $t['ever'] && !(int) $t['lately'] ? 'no new work set for three weeks' : null,
            ]));
            if ($why) {
                $support[] = ['name' => ucwords(strtolower(trim($t['first_name'] . ' ' . $t['last_name']))), 'why' => implode('; ', $why), 'weight' => (int) $t['waiting'] + 2 * (int) $t['lost']];
            }
        }
        usort($support, fn ($a, $b) => $b['weight'] <=> $a['weight']);

        // The months that have any sign-in, for the month picker
        $months = array_column($all("SELECT DISTINCT DATE_FORMAT(logged_in_at, '%Y-%m') AS m FROM student_logins ORDER BY m DESC LIMIT 24", []), 'm');
        if (!in_array(date('Y-m'), $months, true)) {
            array_unshift($months, date('Y-m'));
        }

        $school = $db->query('SELECT school_name, logo_path, motto, address FROM school_settings WHERE id = 1')->fetch(\PDO::FETCH_ASSOC) ?: [];

        $this->success([
            'month' => $month,
            'week' => $week,
            'label' => $week !== null ? date('j M', strtotime($from)) . ' to ' . date('j M Y', strtotime($to)) : date('F Y', strtotime($from)),
            'previous_label' => $week !== null ? 'the week before' : date('F Y', strtotime($pFrom)),
            'is_current' => time() >= strtotime($from) && time() <= strtotime($to),
            'subjects' => $subjects,
            'support' => array_map(fn ($s) => ['name' => $s['name'], 'why' => $s['why']], array_slice($support, 0, 10)),
            'support_total' => count($support),
            'months' => $months,
            'school' => $school,
            'roll' => ['learners' => $roll, 'teachers' => $teachersOnRoll],
            'now' => $now,
            'before' => $before,
            'classes' => $classes,
            'teachers' => array_slice($busy, 0, 10),
            'quiet_teachers' => count($teachers) - count($busy),
            'weeks' => $weeks,
            'pass_from' => (int) self::PASS_FROM,
        ]);
    }
}
