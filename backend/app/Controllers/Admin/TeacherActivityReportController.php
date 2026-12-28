<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;

/**
 * The daily teacher report for the admin: for one day, what each teacher did on Tusome - sign-ins, assessments set and published,
 * scripts marked, eNotes written, published and edited, videos, live classes and quizzes, virtual
 * labs set and graded, item bank questions and eLibrary books - with every piece of work and its
 * time, a score for the work and each teacher's percentage against the most active teacher, so
 * they can be ranked. The admin dashboard prints it as a PDF.
 *
 * The work is read from the work itself (StaffActivityController::teacherActivities), as on the
 * dashboard's staff activity; sign-ins from login_logs (a HOD who teaches signs in as the HOD).
 *
 * GET /admin/teacher-activity-report?date=YYYY-MM-DD&period=day|week|month
 */
class TeacherActivityReportController extends Controller
{
    /**
     * Points for each piece of work: making something for learners counts more than repeating a
     * small step (a page edit, one script). A day signed in earns a point of its own.
     */
    public const WEIGHTS = [
        'assignment_created' => 5,
        'assignment_published' => 2,
        'scripts_marked' => 1,
        'enote_created' => 6,
        'enote_published' => 3,
        'enote_pages_edited' => 0.1, // low: a busy editor must not outrank publishing, marking and topics
        'video_added' => 3,
        'live_class_scheduled' => 4,
        'live_quiz_run' => 4,
        'virtual_lab_set' => 3,
        'virtual_lab_graded' => 1,
        'questions_added' => 1,
        'book_uploaded' => 3,
        'live_class_held' => 4,
        'topic_taught' => 2,
        'questions_answered' => 1,
        'physical_assessment_created' => 3,
        'physical_marks_entered' => 0.5,
        'attendance_updated' => 0.2,
        'day_signed_in' => 1,
    ];

    /**
     * The kinds of work a teacher is expected to do. 100% = every one of them done in the period;
     * each one missing takes its share off. The kinds of work in each (logins, assessments and
     * topics are counted separately, see areas()).
     */
    public const AREAS = [
        'assessments' => [],
        'marked' => ['scripts_marked', 'virtual_lab_graded'],
        'enotes' => ['enote_pages_edited'],
        'topics' => [],
        'live' => ['video_added', 'live_class_scheduled', 'live_class_held', 'live_quiz_run'],
        'labs' => ['virtual_lab_set'],
        'item_bank' => ['questions_added'],
        'elibrary' => ['book_uploaded'],
        'logins' => [],
    ];

    /** the report's columns, and the kinds of work in each */
    private const GROUPS = [
        'assessments' => ['assignment_created', 'assignment_published'],
        'marked' => ['scripts_marked', 'virtual_lab_graded'],
        'enotes' => ['enote_created', 'enote_published', 'enote_pages_edited'],
        'live' => ['video_added', 'live_class_scheduled', 'live_class_held', 'live_quiz_run'],
        'labs' => ['virtual_lab_set'],
        'item_bank' => ['questions_added'],
        'elibrary' => ['book_uploaded'],
    ];

    public function index(): void
    {
        if (!$this->isAuthenticated() || !in_array($this->getCurrentUserRole(), ['admin', 'super_admin'], true)) {
            $this->forbidden();
            return;
        }
        // a long read-only report: the read replica when there is one (Database::read)
        $db = \eSpace\Config\Database::read();

        // the school's today as the database keeps time (PHP runs on UTC, three hours behind)
        $today = (string) $db->query('SELECT CURDATE()')->fetchColumn();
        // one day: the date asked for (never after today), today otherwise
        $date = $this->dateOr((string) $this->query('date', ''), $today);
        if ($date > $today) {
            $date = $today;
        }
        // ?period=week (Monday to Sunday) or month (the calendar month) around that day; a period
        // still running ends today
        $period = in_array($this->query('period', 'day'), ['week', 'month'], true) ? (string) $this->query('period') : 'day';
        $d = new \DateTimeImmutable($date);
        if ($period === 'week') {
            $start = $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
            $end = $start->modify('+6 days');
        } elseif ($period === 'month') {
            $start = $d->modify('first day of this month');
            $end = $d->modify('last day of this month');
        } else {
            $start = $end = $d;
        }
        $from = $start->format('Y-m-d');
        $to = min($end->format('Y-m-d'), $today);
        $days = (int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days + 1;
        $since = $from . ' 00:00:00';
        $until = $to . ' 23:59:59';

        // every teacher on the staff, with their department (and the HOD account of one who is a HOD)
        $teachers = $db->query(
            "SELECT t.id, t.first_name, t.last_name, t.username, t.employee_number, d.name AS department,
                    (SELECT h.id FROM hods h WHERE h.teacher_id = t.id AND h.deleted_at IS NULL LIMIT 1) AS hod_id
             FROM teachers t
             LEFT JOIN departments d ON d.id = t.department_id
             WHERE t.deleted_at IS NULL AND t.is_active = 1
             ORDER BY t.first_name, t.last_name"
        )->fetchAll(\PDO::FETCH_ASSOC);

        $rows = [];
        foreach ($teachers as $t) {
            $rows[(int) $t['id']] = [
                'id' => (int) $t['id'],
                'name' => trim($t['first_name'] . ' ' . $t['last_name']) ?: $t['username'],
                'employee_number' => $t['employee_number'] ?: null,
                'department' => $t['department'],
                'is_hod' => $t['hod_id'] !== null,
                'signins' => 0,
                'days_signed_in' => 0,
                'first_signin' => null,
                'last_signin' => null,
                'counts' => array_fill_keys(array_keys(self::GROUPS), 0),
                // every kind of work, counted on its own (the summary table at the bottom)
                'tally' => [],
                // the curriculum topics the teacher worked on that day, and how
                'topics' => [],
                // scripts handed in on their assessments and still waiting to be marked (now)
                'unmarked' => 0,
                // assessments published in the period, made published or published later
                'published' => 0,
                'things_done' => 0,
                'score' => 0.0,
                'percent' => 0,
                // how much of each kind of work (AREAS), and how many kinds were done
                'areas' => array_fill_keys(array_keys(self::AREAS), 0),
                'areas_done' => 0,
                'areas_total' => count(self::AREAS),
                'rank' => null,
                'activities' => [],
            ];
        }
        $ids = array_keys($rows);
        if (!$ids) {
            $this->success($this->payload($db, $from, $to, $days, []));
            return;
        }

        // sign-ins: as a teacher, and as the HOD for a HOD who teaches
        $hodToTeacher = [];
        foreach ($teachers as $t) {
            if ($t['hod_id'] !== null) {
                $hodToTeacher[(int) $t['hod_id']] = (int) $t['id'];
            }
        }
        $signinDays = [];
        $logins = $db->prepare(
            "SELECT role, user_id, logged_in_at FROM login_logs
             WHERE role IN ('teacher', 'hod') AND logged_in_at BETWEEN ? AND ? ORDER BY logged_in_at"
        );
        $logins->execute([$since, $until]);
        foreach ($logins->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $tid = $l['role'] === 'hod' ? ($hodToTeacher[(int) $l['user_id']] ?? null) : (int) $l['user_id'];
            if ($tid === null || !isset($rows[$tid])) {
                continue;
            }
            $r = &$rows[$tid];
            $r['signins']++;
            $r['first_signin'] ??= $l['logged_in_at'];
            $r['last_signin'] = $l['logged_in_at'];
            $signinDays[$tid][substr($l['logged_in_at'], 0, 10)] = true;
            unset($r);
        }
        foreach ($signinDays as $tid => $set) {
            $rows[$tid]['days_signed_in'] = count($set);
        }

        // the work itself, kept to the chosen days
        $work = (new StaffActivityController())->teacherActivities($ids, $since);
        // eLibrary books a teacher uploaded (not among the teaching sources)
        try {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $books = $db->prepare(
                "SELECT uploader_id, title, created_at FROM library_books
                 WHERE deleted_at IS NULL AND uploader_role = 'teacher' AND uploader_id IN ($in) AND created_at BETWEEN ? AND ?"
            );
            $books->execute([...$ids, $since, $until]);
            foreach ($books->fetchAll(\PDO::FETCH_ASSOC) as $b) {
                $work[(int) $b['uploader_id']][] = ['type' => 'book_uploaded', 'label' => 'Uploaded a library book', 'title' => $b['title'], 'count' => 1, 'at' => $b['created_at']];
            }
        } catch (\PDOException $e) {
            error_log('Teacher activity report: eLibrary uploads unavailable: ' . $e->getMessage());
        }

        // more of what the system records, kept to this report (the dashboard lists stay as they are)
        foreach ($this->extraWork($db, $ids, $hodToTeacher, $since, $until) as $tid => $list) {
            foreach ($list as $a) {
                $work[$tid][] = $a;
            }
        }
        foreach ($this->topicsWorkedOn($db, $ids, $since, $until) as $tid => $list) {
            if (isset($rows[$tid])) {
                $rows[$tid]['topics'] = $list;
            }
        }
        foreach ($this->publishedAssessments($db, $ids, $since, $until) as $tid => $n) {
            if (isset($rows[$tid])) {
                $rows[$tid]['published'] = $n;
            }
        }
        foreach ($this->unmarkedScripts($db, $ids) as $tid => $n) {
            if (isset($rows[$tid])) {
                $rows[$tid]['unmarked'] = $n;
            }
        }

        $groupOf = [];
        foreach (self::GROUPS as $group => $types) {
            foreach ($types as $type) {
                $groupOf[$type] = $group;
            }
        }
        foreach ($work as $tid => $list) {
            if (!isset($rows[$tid])) {
                continue;
            }
            foreach ($list as $a) {
                if ($a['at'] < $since || $a['at'] > $until) {
                    continue;
                }
                $type = $a['type'];
                $n = (int) $a['count'];
                if (isset($groupOf[$type])) {
                    $rows[$tid]['counts'][$groupOf[$type]] += $n;
                }
                $rows[$tid]['tally'][$type] = ($rows[$tid]['tally'][$type] ?? 0) + $n;
                $rows[$tid]['things_done'] += $n;
                $rows[$tid]['score'] += (self::WEIGHTS[$type] ?? 1) * $n;
                $rows[$tid]['activities'][] = [
                    'type' => $type,
                    'label' => $a['label'],
                    'title' => $a['title'],
                    'count' => $n,
                    'at' => $a['at'],
                ];
            }
        }

        foreach ($rows as &$r) {
            $r['score'] = round($r['score'] + $r['days_signed_in'] * self::WEIGHTS['day_signed_in'], 1);
            foreach (self::AREAS as $area => $types) {
                $r['areas'][$area] = match ($area) {
                    'assessments' => (int) $r['published'],
                    'topics' => count($r['topics']),
                    'logins' => (int) $r['days_signed_in'],
                    default => (int) array_sum(array_map(fn ($t) => $r['tally'][$t] ?? 0, $types)),
                };
            }
            $r['areas_done'] = count(array_filter($r['areas'], fn ($n) => $n > 0));
            usort($r['activities'], fn ($a, $b) => strcmp($a['at'], $b['at']));
        }
        unset($r);

        $this->success($this->payload($db, $from, $to, $days, $this->ranked(array_values($rows))));
    }

    /**
     * Each teacher's percentage is the share of the kinds of work (AREAS) they did: 100% only for
     * one who did all of them. Ranked by that percentage; between equal percentages, by the work
     * score (how much they did). Teachers with the same percentage and score share a rank.
     */
    private function ranked(array $rows): array
    {
        foreach ($rows as &$r) {
            $r['percent'] = (int) round($r['areas_done'] / max(1, $r['areas_total']) * 100);
        }
        unset($r);
        usort($rows, fn ($a, $b) => $b['percent'] <=> $a['percent'] ?: $b['score'] <=> $a['score'] ?: strcasecmp($a['name'], $b['name']));
        $rank = 0;
        $prev = null;
        foreach ($rows as $i => &$r) {
            if ($r['score'] <= 0 && $r['areas_done'] === 0) {
                $r['rank'] = null;
                continue;
            }
            $key = $r['percent'] . '|' . $r['score'];
            if ($key !== $prev) {
                $rank = $i + 1;
                $prev = $key;
            }
            $r['rank'] = $rank;
        }
        unset($r);
        return $rows;
    }

    private function payload(\PDO $db, string $from, string $to, int $days, array $teachers): array
    {
        $school = [];
        try {
            $school = $db->query('SELECT school_name, logo_path, motto FROM school_settings WHERE id = 1')->fetch(\PDO::FETCH_ASSOC) ?: [];
        } catch (\PDOException $e) {
            // no settings row: the report still prints
        }
        $active = array_filter($teachers, fn ($t) => $t['score'] > 0);
        $sum = fn (string $k) => array_sum(array_map(fn ($t) => $t['counts'][$k], $teachers));
        return [
            'period' => $this->query('period', 'day') === 'week' || $this->query('period', 'day') === 'month' ? (string) $this->query('period') : 'day',
            'from' => $from,
            'to' => $to,
            'days' => $days,
            'generated_at' => (string) $db->query('SELECT NOW()')->fetchColumn(),
            'school' => [
                'name' => $school['school_name'] ?? null,
                'logo_path' => $school['logo_path'] ?? null,
                'motto' => $school['motto'] ?? null,
            ],
            'weights' => self::WEIGHTS,
            'totals' => [
                'teachers' => count($teachers),
                'active' => count($active),
                'signed_in' => count(array_filter($teachers, fn ($t) => $t['signins'] > 0)),
                'signins' => array_sum(array_column($teachers, 'signins')),
                'things_done' => array_sum(array_column($teachers, 'things_done')),
                'assessments' => $sum('assessments'),
                'marked' => $sum('marked'),
                'enotes' => $sum('enotes'),
                'live' => $sum('live'),
                'labs' => $sum('labs'),
                'item_bank' => $sum('item_bank'),
                'elibrary' => $sum('elibrary'),
                'topics' => array_sum(array_map(fn ($t) => count($t['topics']), $teachers)),
                'unmarked' => array_sum(array_column($teachers, 'unmarked')),
            ],
            'teachers' => $teachers,
        ];
    }

    /**
     * Work the dashboard's staff activity does not list: topics ticked as taught in the Scheme, live classes held, answers to students'
     * eNote questions, practical exams set and their marks entered, and the class register.
     * Each source returns teacher id, type, title, count, at; a HOD's own id is turned into the
     * teacher behind it. One source missing from this database is skipped.
     *
     * @param int[] $ids
     * @param array<int, int> $hodToTeacher
     * @return array<int, array<int, array{type: string, label: string, title: ?string, count: int, at: string}>>
     */
    private function extraWork(\PDO $db, array $ids, array $hodToTeacher, string $since, string $until): array
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $sources = [
            "SELECT se.teacher_id, 'topic_taught', CONCAT(ct.topic, ' (', se.class_level, ')'), 1, se.taught_at
             FROM scheme_entries se JOIN enote_curriculum_topics ct ON ct.id = se.curriculum_topic_id
             WHERE se.teacher_id IN ($in) AND se.taught_at BETWEEN ? AND ?",
            "SELECT lc.created_by, 'live_class_held', lc.title,
                    (SELECT COUNT(DISTINCT lca.student_id) FROM live_class_attendance lca WHERE lca.live_class_id = lc.id), lc.actual_start
             FROM live_classes lc WHERE lc.deleted_at IS NULL AND lc.created_by IN ($in) AND lc.actual_start BETWEEN ? AND ?",
            "SELECT author_id, 'questions_answered', NULL, COUNT(*), MAX(created_at)
             FROM enote_answers WHERE author_role = 'teacher' AND deleted_at IS NULL AND author_id IN ($in) AND created_at BETWEEN ? AND ?
             GROUP BY author_id",
            "SELECT created_by, 'physical_assessment_created', title, 1, created_at
             FROM physical_assessments WHERE created_by_role = 'teacher' AND deleted_at IS NULL AND created_by IN ($in) AND created_at BETWEEN ? AND ?",
            "SELECT pa.created_by, 'physical_marks_entered', pa.title, COUNT(*), MAX(ps.updated_at)
             FROM physical_assessment_scores ps JOIN physical_assessments pa ON pa.id = ps.physical_assessment_id
             WHERE pa.created_by_role = 'teacher' AND pa.deleted_at IS NULL AND pa.created_by IN ($in) AND ps.updated_at BETWEEN ? AND ?
             GROUP BY pa.created_by, pa.id, pa.title",
            "SELECT updated_by, 'attendance_updated', NULL, COUNT(*), MAX(updated_at)
             FROM student_attendance WHERE updated_by_role = 'teacher' AND updated_by IN ($in) AND updated_at BETWEEN ? AND ?
             GROUP BY updated_by",
        ];
        // the same, done from a HOD account by a HOD who teaches
        $hodIds = array_keys($hodToTeacher);
        if ($hodIds) {
            $inH = implode(',', array_fill(0, count($hodIds), '?'));
            $hodSources = [
                "SELECT author_id, 'questions_answered', NULL, COUNT(*), MAX(created_at)
                 FROM enote_answers WHERE author_role = 'hod' AND deleted_at IS NULL AND author_id IN ($inH) AND created_at BETWEEN ? AND ?
                 GROUP BY author_id",
            ];
        }
        $out = [];
        $run = function (array $list, array $params, ?array $map) use ($db, &$out) {
            foreach ($list as $sql) {
                try {
                    $stmt = $db->prepare($sql);
                    $stmt->execute($params);
                } catch (\PDOException $e) {
                    error_log('Teacher activity report source failed: ' . $e->getMessage());
                    continue;
                }
                foreach ($stmt->fetchAll(\PDO::FETCH_NUM) as [$id, $type, $title, $count, $at]) {
                    $tid = $map === null ? (int) $id : ($map[(int) $id] ?? null);
                    if ($tid === null || !$at) {
                        continue;
                    }
                    $n = (int) $count;
                    $out[$tid][] = ['type' => $type, 'label' => $this->label($type, $n), 'title' => $title, 'count' => $type === 'live_class_held' ? 1 : $n, 'at' => $at];
                }
            }
        };
        $run($sources, [...$ids, $since, $until], null);
        if ($hodIds) {
            $run($hodSources, [...$hodIds, $since, $until], $hodToTeacher);
        }
        return $out;
    }

    private function label(string $type, int $n): string
    {
        $s = fn (string $one, string $many) => $n === 1 ? $one : str_replace('{n}', (string) $n, $many);
        return match ($type) {
            'topic_taught' => 'Ticked a topic as taught',
            'live_class_held' => $s('Held a live class (1 student)', 'Held a live class ({n} students)'),
            'questions_answered' => $s('Answered 1 student question', 'Answered {n} student questions'),
            'physical_assessment_created' => 'Set a practical exam',
            'physical_marks_entered' => $s('Entered 1 practical mark', 'Entered {n} practical marks'),
            'attendance_updated' => $s('Updated the register for 1 student', 'Updated the register for {n} students'),
            default => $type,
        };
    }

    /**
     * The curriculum topics each teacher worked on that day, one entry per topic and class:
     * ticked as taught in the Scheme, an eNote written, published or edited (its curriculum topic,
     * or its own title when it has none), or an assessment or practical exam set on it.
     *
     * @param int[] $ids
     * @return array<int, array<int, array{topic: string, class: ?string, how: string[]}>>
     */
    private function topicsWorkedOn(\PDO $db, array $ids, string $since, string $until): array
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $sources = [
            // topics in work PUBLISHED in the period only: eNotes and assessments (a Scheme tick, a draft or an old note edited again do not count)
            'eNote' => [
                "SELECT e.teacher_id, COALESCE(ct.topic, e.title), COALESCE(c.name, e.class_group_name)
                 FROM enote_topics e
                 LEFT JOIN enote_curriculum_topics ct ON ct.id = e.curriculum_topic_id
                 LEFT JOIN classes c ON c.id = e.class_id
                 WHERE e.deleted_at IS NULL AND e.status = 'published' AND e.teacher_id IN ($in)
                   AND e.published_at BETWEEN ? AND ?",
                1,
            ],
            'assessment' => [
                "SELECT a.teacher_id, ct.topic, COALESCE(c.name, a.class_group_name)
                 FROM assignments a
                 JOIN assignment_curriculum_topics act ON act.assignment_id = a.id
                 JOIN enote_curriculum_topics ct ON ct.id = act.curriculum_topic_id
                 LEFT JOIN classes c ON c.id = a.class_id
                 WHERE a.deleted_at IS NULL AND a.is_published = 1 AND a.teacher_id IN ($in) AND a.published_at BETWEEN ? AND ?",
                1,
            ],
        ];
        $out = [];
        foreach ($sources as $how => [$sql, $ranges]) {
            $params = $ids;
            for ($i = 0; $i < $ranges; $i++) {
                $params[] = $since;
                $params[] = $until;
            }
            try {
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
            } catch (\PDOException $e) {
                error_log('Teacher activity report topics source failed: ' . $e->getMessage());
                continue;
            }
            foreach ($stmt->fetchAll(\PDO::FETCH_NUM) as [$tid, $topic, $class]) {
                $topic = trim((string) $topic);
                if ($topic === '') {
                    continue;
                }
                $key = mb_strtolower($topic) . '|' . ($class ?? '');
                $entry = &$out[(int) $tid][$key];
                $entry ??= ['topic' => $topic, 'class' => $class ?: null, 'how' => []];
                if (!in_array($how, $entry['how'], true)) {
                    $entry['how'][] = $how;
                }
                unset($entry);
            }
        }
        return array_map(function ($list) {
            $list = array_values($list);
            usort($list, fn ($a, $b) => strcmp((string) $a['class'], (string) $b['class']) ?: strcasecmp($a['topic'], $b['topic']));
            return $list;
        }, $out);
    }

    /**
     * Scripts handed in on each teacher's assessments and still waiting to be marked (new or part
     * marked) at this moment, the same count as on the teacher's Assessments page.
     *
     * @param int[] $ids
     * @return array<int, int>
     */
    private function unmarkedScripts(\PDO $db, array $ids): array
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        try {
            $stmt = $db->prepare(
                "SELECT a.teacher_id, COUNT(*) FROM assignment_submissions s
                 JOIN assignments a ON a.id = s.assignment_id AND a.deleted_at IS NULL
                 WHERE s.deleted_at IS NULL AND s.status IN ('submitted', 'marking') AND a.teacher_id IN ($in)
                 GROUP BY a.teacher_id"
            );
            $stmt->execute($ids);
            return array_map('intval', $stmt->fetchAll(\PDO::FETCH_KEY_PAIR));
        } catch (\PDOException $e) {
            error_log('Teacher activity report unmarked scripts failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Assessments each teacher published in the period (published straight away or later).
     *
     * @param int[] $ids
     * @return array<int, int>
     */
    private function publishedAssessments(\PDO $db, array $ids, string $since, string $until): array
    {
        $in = implode(',', array_fill(0, count($ids), '?'));
        try {
            $stmt = $db->prepare(
                "SELECT teacher_id, COUNT(*) FROM assignments
                 WHERE deleted_at IS NULL AND is_published = 1 AND teacher_id IN ($in) AND published_at BETWEEN ? AND ?
                 GROUP BY teacher_id"
            );
            $stmt->execute([...$ids, $since, $until]);
            return array_map('intval', $stmt->fetchAll(\PDO::FETCH_KEY_PAIR));
        } catch (\PDOException $e) {
            error_log('Teacher activity report published assessments failed: ' . $e->getMessage());
            return [];
        }
    }

    private function dateOr(string $value, string $fallback): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false) {
            return $value;
        }
        return $fallback;
    }
}
