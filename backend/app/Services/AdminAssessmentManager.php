<?php

namespace eSpace\App\Services;

use eSpace\App\Utils\AssignmentViews;
use eSpace\App\Utils\Grading;
use eSpace\Config\Database;

/**
 * The admin's view of one assessment: where it went, whether its students can see it now, and
 * where each of its students is (handed in, started, opened, not opened). Also the settings the
 * admin may change: title, instructions, opening date, deadline (moved or taken off), late work,
 * total and pass marks.
 */
class AdminAssessmentManager
{
    private function db(): \PDO
    {
        return Database::getInstance();
    }

    /** null when the assessment does not exist */
    public function monitor(int $id): ?array
    {
        $db = $this->db();
        $stmt = $db->prepare(
            "SELECT a.id, a.title, a.instructions, a.status, a.teacher_id, a.subject_id, a.class_id, a.class_group_name,
                    a.open_at, a.due_date, COALESCE(a.deadline_at, a.due_date) AS deadline, a.allow_late_submission,
                    a.total_marks, a.pass_mark, a.duration_minutes, a.published_at,
                    s.name AS subject_name, s.department_id,
                    CONCAT(t.first_name, ' ', t.last_name) AS teacher_name,
                    NOW() AS server_now,
                    (a.open_at IS NOT NULL AND a.open_at > NOW()) AS not_open_yet,
                    (COALESCE(a.deadline_at, a.due_date) IS NOT NULL AND COALESCE(a.deadline_at, a.due_date) < NOW()) AS past_deadline
             FROM assignments a
             LEFT JOIN subjects s ON s.id = a.subject_id
             LEFT JOIN teachers t ON t.id = a.teacher_id
             WHERE a.id = ? AND a.deleted_at IS NULL"
        );
        $stmt->execute([$id]);
        $a = $stmt->fetch();
        if (!$a) {
            return null;
        }

        // Where it went: its class (or the whole class level) plus any extra streams ticked
        $classes = [];
        if ($a['class_group_name']) {
            $classes[] = $a['class_group_name'] . ' (all streams)';
        }
        $stmt = $db->prepare(
            "SELECT DISTINCT TRIM(CONCAT(c.name, ' ', COALESCE(c.stream_name, ''))) AS label
             FROM classes c
             WHERE c.id = ? OR c.id IN (SELECT ac.class_id FROM assignment_classes ac WHERE ac.assignment_id = ?)
             ORDER BY label"
        );
        $stmt->execute([(int) $a['class_id'], $id]);
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $label) {
            if (!$a['class_group_name']) {
                $classes[] = $label;
            }
        }

        // The questions' own marks (leaf questions: a question with parts counts through its parts)
        $stmt = $db->prepare(
            "SELECT COALESCE(SUM(q.marks), 0) FROM assignment_questions q
             WHERE q.assignment_id = ? AND q.deleted_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM assignment_questions ch WHERE ch.parent_question_id = q.id AND ch.deleted_at IS NULL)"
        );
        $stmt->execute([$id]);
        $questionMarks = (float) $stmt->fetchColumn();

        $stmt = $db->prepare("SELECT MAX(total_score) FROM assignment_submissions WHERE assignment_id = ? AND deleted_at IS NULL AND total_score IS NOT NULL");
        $stmt->execute([$id]);
        $highest = $stmt->fetchColumn();

        return [
            'assignment' => [
                'id' => (int) $a['id'],
                'title' => $a['title'],
                'instructions' => $a['instructions'],
                'status' => $a['status'],
                'subject_name' => $a['subject_name'],
                'teacher_name' => trim((string) $a['teacher_name']),
                'classes' => $classes,
                'open_at' => $a['open_at'],
                'due_date' => $a['due_date'],
                'deadline' => $a['deadline'],
                'allow_late_submission' => (bool) $a['allow_late_submission'],
                'total_marks' => (float) $a['total_marks'],
                'pass_mark' => $a['pass_mark'] !== null ? (float) $a['pass_mark'] : null,
                'duration_minutes' => $a['duration_minutes'] !== null ? (int) $a['duration_minutes'] : null,
                'published_at' => $a['published_at'],
                'question_marks' => $questionMarks,
                'highest_score' => $highest !== null && $highest !== false ? (float) $highest : null,
                'visibility' => self::visibility($a['status'], (bool) $a['not_open_yet'], (bool) $a['past_deadline'], (bool) $a['allow_late_submission']),
                'server_now' => $a['server_now'],
            ],
            'questions' => $this->questionList($id),
            'learners' => $a['subject_id'] ? $this->learners($id) : [],
            'views_tracked' => AssignmentViews::available($db),
        ];
    }

    /** What the class's students can do with it right now */
    public static function visibility(string $status, bool $notOpenYet, bool $pastDeadline, bool $allowLate): string
    {
        if ($status !== 'published') return $status === 'archived' ? 'archived' : 'draft';
        if ($notOpenYet) return 'scheduled';
        if ($pastDeadline) return $allowLate ? 'late' : 'closed';
        return 'open';
    }

    /**
     * Every student the assessment is for (the same rule that decides who sees it: their class or
     * class level, active in the subject's department, not withdrawn from this teacher), with where
     * they are with it.
     */
    private function learners(int $id): array
    {
        $db = $this->db();
        $views = AssignmentViews::available($db);
        $viewCols = $views
            ? 'v.first_viewed_at, v.last_viewed_at, v.view_count'
            : 'NULL AS first_viewed_at, NULL AS last_viewed_at, 0 AS view_count';
        $viewJoin = $views ? 'LEFT JOIN assignment_views v ON v.assignment_id = a.id AND v.student_id = st.id' : '';
        $stmt = $db->prepare(
            "SELECT st.id, st.first_name, st.last_name, st.admission_number,
                    MIN(TRIM(CONCAT(sc.name, ' ', COALESCE(sc.stream_name, '')))) AS class_name,
                    (SELECT sb.status FROM assignment_submissions sb WHERE sb.assignment_id = a.id AND sb.student_id = st.id AND sb.deleted_at IS NULL
                      ORDER BY FIELD(sb.status, 'returned', 'graded', 'marking', 'submitted', 'in_progress'), sb.id DESC LIMIT 1) AS sub_status,
                    (SELECT MIN(sb.started_at) FROM assignment_submissions sb WHERE sb.assignment_id = a.id AND sb.student_id = st.id AND sb.deleted_at IS NULL) AS started_at,
                    (SELECT MAX(sb.submitted_at) FROM assignment_submissions sb WHERE sb.assignment_id = a.id AND sb.student_id = st.id AND sb.deleted_at IS NULL) AS submitted_at,
                    (SELECT MAX(sb.total_score) FROM assignment_submissions sb WHERE sb.assignment_id = a.id AND sb.student_id = st.id AND sb.deleted_at IS NULL) AS score,
                    $viewCols
             FROM assignments a
             JOIN subjects s ON s.id = a.subject_id
             JOIN student_department_enrollments sde ON sde.department_id = s.department_id
                  AND sde.deleted_at IS NULL AND sde.status = 'active'
                  AND COALESCE(a.published_at, a.created_at) BETWEEN LEAST(sde.start_date, COALESCE((SELECT ay_w.start_date FROM academic_years ay_w WHERE ay_w.name = sde.academic_year AND ay_w.deleted_at IS NULL LIMIT 1), sde.start_date)) AND COALESCE(sde.end_date, NOW())
             LEFT JOIN classes sc ON sc.id = sde.class_id
             JOIN students st ON st.id = sde.student_id AND st.deleted_at IS NULL
             $viewJoin
             WHERE a.id = :id
               AND (sde.class_id = a.class_id
                    OR (a.class_group_name IS NOT NULL AND sc.name = a.class_group_name)
                    OR EXISTS (SELECT 1 FROM assignment_classes ac WHERE ac.assignment_id = a.id AND ac.class_id = sde.class_id))
               AND NOT EXISTS (SELECT 1 FROM student_teacher_enrollments ste
                               WHERE ste.student_id = st.id AND ste.teacher_id = a.teacher_id
                                 AND ste.department_id = s.department_id AND ste.status = 'withdrawn')
             GROUP BY st.id
             ORDER BY class_name, st.last_name, st.first_name"
        );
        $stmt->execute(['id' => $id]);
        return array_map(function ($r) {
            $sub = $r['sub_status'];
            if (in_array($sub, ['submitted', 'marking', 'graded', 'returned'], true)) {
                $state = 'handed_in';
            } elseif ($sub === 'in_progress') {
                $state = 'started';
            } elseif ($r['first_viewed_at']) {
                $state = 'opened';
            } else {
                $state = 'not_opened';
            }
            return [
                'id' => (int) $r['id'],
                'name' => trim($r['first_name'] . ' ' . $r['last_name']),
                'admission_number' => $r['admission_number'],
                'class' => $r['class_name'],
                'state' => $state,
                'marked' => in_array($sub, ['graded', 'returned'], true),
                'first_opened_at' => $r['first_viewed_at'],
                'last_opened_at' => $r['last_viewed_at'],
                'times_opened' => (int) $r['view_count'],
                'started_at' => $r['started_at'],
                'submitted_at' => $r['submitted_at'],
                'score' => $r['score'] !== null ? (float) $r['score'] : null,
            ];
        }, $stmt->fetchAll());
    }

    /**
     * Saves the admin's changes. Returns [ok, message or error list, list of what changed].
     * A new total recalculates the percentage of every marked script, so report cards follow it.
     */
    public function update(int $id, array $in, ?int $adminId): array
    {
        $db = $this->db();
        $stmt = $db->prepare('SELECT id, title, teacher_id, instructions, open_at, due_date, deadline_at, allow_late_submission, total_marks, pass_mark FROM assignments WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$id]);
        $cur = $stmt->fetch();
        if (!$cur) {
            return [false, 'not_found', []];
        }

        $set = [];
        $errors = [];
        $changed = [];

        if (array_key_exists('title', $in)) {
            $title = trim((string) $in['title']);
            if ($title === '') $errors['title'] = 'Give the assessment a title';
            elseif (mb_strlen($title) > 200) $errors['title'] = 'Keep the title under 200 characters';
            elseif ($title !== $cur['title']) { $set['title'] = $title; $changed[] = 'title'; }
        }
        if (array_key_exists('instructions', $in)) {
            $instructions = trim((string) ($in['instructions'] ?? ''));
            $instructions = $instructions === '' ? null : $instructions;
            if ($instructions !== $cur['instructions']) { $set['instructions'] = $instructions; $changed[] = 'instructions'; }
        }

        $openAt = array_key_exists('open_at', $in) ? self::dateOrNull($in['open_at']) : $cur['open_at'];
        $dueDate = array_key_exists('due_date', $in) ? self::dateOrNull($in['due_date']) : $cur['due_date'];
        if ($openAt === false) $errors['open_at'] = 'Not a valid date and time';
        if ($dueDate === false) $errors['due_date'] = 'Not a valid date and time';
        if ($openAt && $dueDate && strtotime($dueDate) <= strtotime($openAt)) {
            $errors['due_date'] = 'The deadline must be after the opening time';
        }
        if (array_key_exists('open_at', $in) && $openAt !== false && $openAt !== self::norm($cur['open_at'])) {
            $set['open_at'] = $openAt;
            $changed[] = $openAt ? 'opening time' : 'opening time (now open as soon as published)';
        }
        if (array_key_exists('due_date', $in) && $dueDate !== false
            && ($dueDate !== self::norm($cur['due_date']) || $dueDate !== self::norm($cur['deadline_at']))) {
            $set['due_date'] = $dueDate;
            $set['deadline_at'] = $dueDate;
            $changed[] = $dueDate ? 'deadline' : 'deadline removed';
        }
        if (array_key_exists('allow_late_submission', $in)) {
            $late = !empty($in['allow_late_submission']) ? 1 : 0;
            if ($late !== (int) $cur['allow_late_submission']) { $set['allow_late_submission'] = $late; $changed[] = $late ? 'late work allowed' : 'late work not allowed'; }
        }

        $total = (float) $cur['total_marks'];
        if (array_key_exists('total_marks', $in)) {
            $t = is_numeric($in['total_marks']) ? round((float) $in['total_marks'], 2) : null;
            if ($t === null || $t <= 0 || $t > 999) {
                $errors['total_marks'] = 'Total marks must be a number between 1 and 999';
            } else {
                $stmt = $db->prepare('SELECT MAX(total_score) FROM assignment_submissions WHERE assignment_id = ? AND deleted_at IS NULL AND total_score IS NOT NULL');
                $stmt->execute([$id]);
                $highest = $stmt->fetchColumn();
                if ($highest !== null && $highest !== false && $t < (float) $highest) {
                    $errors['total_marks'] = 'A student already scored ' . rtrim(rtrim(number_format((float) $highest, 2, '.', ''), '0'), '.') . ': the total cannot be lower than that';
                } elseif (abs($t - $total) > 0.001) {
                    $set['total_marks'] = $t;
                    $changed[] = 'total marks';
                    $total = $t;
                }
            }
        }
        if (array_key_exists('pass_mark', $in)) {
            $p = ($in['pass_mark'] === '' || $in['pass_mark'] === null) ? null : (is_numeric($in['pass_mark']) ? round((float) $in['pass_mark'], 2) : false);
            if ($p === false || ($p !== null && ($p < 0 || $p > $total))) {
                $errors['pass_mark'] = 'The pass mark must be between 0 and the total marks';
            } elseif ($p !== ($cur['pass_mark'] !== null ? (float) $cur['pass_mark'] : null)) {
                $set['pass_mark'] = $p;
                $changed[] = 'pass mark';
            }
        } elseif (isset($set['total_marks']) && $cur['pass_mark'] !== null && (float) $cur['pass_mark'] > $total) {
            $errors['pass_mark'] = 'The pass mark is above the new total: lower it too';
        }

        if ($errors) {
            return [false, $errors, []];
        }
        // Each question's own marks (what students and every preview show on the question): set
        // one by one by the admin, or, with a new total and nothing set, scaled by the same ratio
        $questionMarks = $this->questionMarksFromInput($id, $in['question_marks'] ?? null, $errors);
        if ($errors) {
            return [false, $errors, []];
        }
        if ($questionMarks === null && isset($set['total_marks']) && (float) $cur['total_marks'] > 0) {
            $questionMarks = $this->scaledQuestionMarks($id, $total / (float) $cur['total_marks']);
        }
        if ($questionMarks) {
            $changed[] = 'question marks';
        }
        if (!$set && !$questionMarks) {
            return [true, 'Nothing changed', []];
        }

        $db->beginTransaction();
        try {
            if ($set) {
                $cols = [];
                foreach ($set as $k => $v) {
                    $cols[] = "$k = :$k";
                }
                $set['id'] = $id;
                $db->prepare('UPDATE assignments SET ' . implode(', ', $cols) . ', updated_at = NOW() WHERE id = :id')->execute($set);
            } else {
                $db->prepare('UPDATE assignments SET updated_at = NOW() WHERE id = ?')->execute([$id]);
            }
            if ($questionMarks) {
                $this->saveQuestionMarks($id, $questionMarks);
            }

            if (isset($set['total_marks'])) {
                $rows = $db->prepare('SELECT id, total_score FROM assignment_submissions WHERE assignment_id = ? AND deleted_at IS NULL AND total_score IS NOT NULL');
                $rows->execute([$id]);
                $upd = $db->prepare('UPDATE assignment_submissions SET percentage = ?, updated_at = NOW() WHERE id = ?');
                foreach ($rows->fetchAll() as $r) {
                    $upd->execute([Grading::computeSummary((float) $r['total_score'], $total)['percentage'], (int) $r['id']]);
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('Admin assessment update failed: ' . $e->getMessage());
            return [false, 'failed', []];
        }

        // Tell the teacher who set it what the office changed
        try {
            (new NotificationService())->notify(
                (int) $cur['teacher_id'], 'teacher', 'assessment_changed_by_admin',
                'The school office changed your assessment',
                '"' . ($set['title'] ?? $cur['title']) . '": ' . implode(', ', $changed) . '.'
            );
        } catch (\Throwable $e) {
            error_log('Admin assessment change notice: ' . $e->getMessage());
        }
        return [true, 'Saved', $changed];
    }

    /**
     * The questions whose marks can be set (a question with parts is set through its parts), in
     * paper order, numbered as on the paper ("2", "3 (b)") with the start of their wording.
     */
    private function questionList(int $id): array
    {
        $stmt = $this->db()->prepare(
            "SELECT id, parent_question_id, question_text, marks FROM assignment_questions
             WHERE assignment_id = ? AND deleted_at IS NULL ORDER BY display_order, id"
        );
        $stmt->execute([$id]);
        $rows = $stmt->fetchAll();
        $children = [];
        foreach ($rows as $r) {
            if ($r['parent_question_id']) $children[(int) $r['parent_question_id']][] = $r;
        }
        $snippet = function ($html) {
            $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            return mb_strlen($t) > 90 ? mb_substr($t, 0, 90) . '...' : $t;
        };
        $out = [];
        $n = 0;
        foreach ($rows as $r) {
            if ($r['parent_question_id']) continue;
            $n++;
            $parts = $children[(int) $r['id']] ?? [];
            if (!$parts) {
                $out[] = ['id' => (int) $r['id'], 'label' => (string) $n, 'text' => $snippet($r['question_text']), 'marks' => (float) $r['marks']];
                continue;
            }
            foreach ($parts as $i => $p) {
                $out[] = ['id' => (int) $p['id'], 'label' => $n . ' (' . chr(97 + ($i % 26)) . ')', 'text' => $snippet($p['question_text']), 'marks' => (float) $p['marks']];
            }
        }
        return $out;
    }

    /** The leaf questions (a question with parts counts through its parts), in paper order */
    private function leafQuestions(int $id): array
    {
        $stmt = $this->db()->prepare(
            "SELECT q.id, q.marks FROM assignment_questions q
             WHERE q.assignment_id = ? AND q.deleted_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM assignment_questions ch WHERE ch.parent_question_id = q.id AND ch.deleted_at IS NULL)
             ORDER BY COALESCE(q.parent_question_id, q.id), q.display_order, q.id"
        );
        $stmt->execute([$id]);
        return $stmt->fetchAll();
    }

    /**
     * The admin's marks per question ({question id: marks}, leaf questions of this assessment
     * only), keeping only real changes; null when none were sent.
     */
    private function questionMarksFromInput(int $id, $raw, array &$errors): ?array
    {
        if (!is_array($raw) || !$raw) return null;
        $current = [];
        foreach ($this->leafQuestions($id) as $q) {
            $current[(int) $q['id']] = (float) $q['marks'];
        }
        $out = [];
        foreach ($raw as $qid => $m) {
            $qid = (int) $qid;
            if (!array_key_exists($qid, $current)) continue;
            if (!is_numeric($m) || (float) $m < 0 || (float) $m > 999) {
                $errors['question_marks'] = 'Each question needs marks between 0 and 999';
                return null;
            }
            $m = round((float) $m, 2);
            if (abs($m - $current[$qid]) > 0.001) $out[$qid] = $m;
        }
        return $out ?: null;
    }

    /**
     * Every question's marks times the ratio of the new total to the old one, to 2 decimals. When
     * the questions added up to the old total, the rounding goes on the biggest one so they add up
     * to the new total exactly.
     */
    private function scaledQuestionMarks(int $id, float $ratio): ?array
    {
        $leaves = $this->leafQuestions($id);
        if (!$leaves || abs($ratio - 1) < 0.0001) return null;
        $oldSum = array_sum(array_map(fn ($q) => (float) $q['marks'], $leaves));
        $new = [];
        foreach ($leaves as $q) {
            $new[(int) $q['id']] = round((float) $q['marks'] * $ratio, 2);
        }
        $target = round($oldSum * $ratio, 2);
        $diff = round($target - array_sum($new), 2);
        if ($oldSum > 0 && abs($diff) > 0 && abs($diff) < 0.05 * count($new)) {
            $biggest = array_keys($new, max($new))[0];
            $new[$biggest] = round($new[$biggest] + $diff, 2);
        }
        return $new;
    }

    /** Saves marks on leaf questions; a question with parts then carries the sum of its parts */
    private function saveQuestionMarks(int $id, array $marks): void
    {
        $db = $this->db();
        $upd = $db->prepare('UPDATE assignment_questions SET marks = ?, updated_at = NOW() WHERE id = ? AND assignment_id = ?');
        foreach ($marks as $qid => $m) {
            $upd->execute([$m, (int) $qid, $id]);
        }
        $db->prepare(
            "UPDATE assignment_questions p
             JOIN (SELECT parent_question_id AS pid, SUM(marks) AS s FROM assignment_questions
                   WHERE assignment_id = ? AND parent_question_id IS NOT NULL AND deleted_at IS NULL GROUP BY parent_question_id) c ON c.pid = p.id
             SET p.marks = c.s, p.updated_at = NOW()
             WHERE p.assignment_id = ?"
        )->execute([$id, $id]);
    }

    /** '' / null -> null; a date-time string -> 'Y-m-d H:i:s'; anything else -> false */
    private static function dateOrNull($v)
    {
        if ($v === null || $v === '' ) return null;
        $ts = strtotime(str_replace('T', ' ', (string) $v));
        return $ts === false ? false : date('Y-m-d H:i:s', $ts);
    }

    private static function norm($v): ?string
    {
        return $v === null || $v === '' ? null : date('Y-m-d H:i:s', strtotime((string) $v));
    }
}
