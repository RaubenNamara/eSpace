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
 * GET /admin/teacher-activity-report?date=YYYY-MM-DD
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
        'enote_pages_edited' => 0.5,
        'video_added' => 3,
        'live_class_scheduled' => 4,
        'live_quiz_run' => 4,
        'virtual_lab_set' => 3,
        'virtual_lab_graded' => 1,
        'questions_added' => 1,
        'book_uploaded' => 3,
        'day_signed_in' => 1,
    ];

    /** the report's columns, and the kinds of work in each */
    private const GROUPS = [
        'assessments' => ['assignment_created', 'assignment_published'],
        'marked' => ['scripts_marked', 'virtual_lab_graded'],
        'enotes' => ['enote_created', 'enote_published', 'enote_pages_edited'],
        'live' => ['video_added', 'live_class_scheduled', 'live_quiz_run'],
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
        $db = \eSpace\Config\Database::getInstance();

        // the school's today as the database keeps time (PHP runs on UTC, three hours behind)
        $today = (string) $db->query('SELECT CURDATE()')->fetchColumn();
        // one day: the date asked for (never after today), today otherwise
        $from = $this->dateOr((string) $this->query('date', ''), $today);
        if ($from > $today) {
            $from = $today;
        }
        $to = $from;
        $days = 1;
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
                'things_done' => 0,
                'score' => 0.0,
                'percent' => 0,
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
            usort($r['activities'], fn ($a, $b) => strcmp($a['at'], $b['at']));
        }
        unset($r);

        $this->success($this->payload($db, $from, $to, $days, $this->ranked(array_values($rows))));
    }

    /**
     * Highest score first; each teacher's percentage is their score against the top score (the
     * most active teacher is 100%). Teachers with the same score share a rank.
     */
    private function ranked(array $rows): array
    {
        usort($rows, fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcasecmp($a['name'], $b['name']));
        $top = $rows[0]['score'] ?? 0;
        $rank = 0;
        $prev = null;
        foreach ($rows as $i => &$r) {
            $r['percent'] = $top > 0 ? (int) round($r['score'] / $top * 100) : 0;
            if ($r['score'] <= 0) {
                $r['rank'] = null;
                continue;
            }
            if ($r['score'] !== $prev) {
                $rank = $i + 1;
                $prev = $r['score'];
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
            ],
            'teachers' => $teachers,
        ];
    }

    private function dateOr(string $value, string $fallback): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false) {
            return $value;
        }
        return $fallback;
    }
}
