<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\App\Support\Schema;

/**
 * School data checks for the admin's Checks page (Admin\DataChecksController): things to put right
 * before releasing reports, when setting up a term, in accounts, and marks changed after release.
 * Each check only reads. Each one returns a title, why it matters, how many it found and the first
 * rows, so the admin can go and fix them. A check that fails is reported as such and the others
 * still run.
 */
final class DataChecks
{
    private const ROWS = 100;

    public function __construct(private \PDO $db)
    {
    }

    /** @return array<int, array{key: string, group: string, title: string, why: string, fix: string, count: int, columns: array, rows: array, error?: bool}> */
    public function all(): array
    {
        $term = $this->db->query("SELECT id, name, academic_year_id, start_date, end_date FROM terms WHERE is_current = 1 AND deleted_at IS NULL LIMIT 1")->fetch(\PDO::FETCH_ASSOC) ?: null;
        $year = $this->db->query("SELECT id, name FROM academic_years WHERE is_current = 1 AND deleted_at IS NULL LIMIT 1")->fetch(\PDO::FETCH_ASSOC) ?: null;

        $checks = [
            ['marks_above_max', 'reports', fn () => $this->marksAboveMax()],
            ['missing_marks', 'reports', fn () => $this->missingMarks($term)],
            ['no_class', 'reports', fn () => $this->learnersWithoutClass()],
            ['empty_report_subjects', 'reports', fn () => $this->emptyReportSubjects($term)],
            ['classes_no_teacher', 'term', fn () => $this->classesWithoutTeacher($year)],
            ['departments_no_teacher', 'term', fn () => $this->departmentsWithoutTeacher()],
            ['overdue_unmarked', 'term', fn () => $this->overdueUnmarked()],
            ['duplicate_learners', 'accounts', fn () => $this->duplicateLearners()],
            ['leavers_signing_in', 'accounts', fn () => $this->leaversStillSigningIn()],
            ['first_password_teachers', 'accounts', fn () => $this->teachersOnFirstPassword()],
            ['marks_changed', 'fairness', fn () => $this->marksChangedAfterRelease()],
        ];
        $out = [];
        foreach ($checks as [$key, $group, $run]) {
            try {
                $result = $run();
            } catch (\Throwable $e) {
                error_log("DataChecks {$key}: " . $e->getMessage());
                $result = ['title' => $key, 'why' => '', 'fix' => '', 'count' => 0, 'columns' => [], 'rows' => [], 'error' => true];
            }
            $out[] = ['key' => $key, 'group' => $group] + $result;
        }
        return $out;
    }

    /** @return array{count: int, rows: array} */
    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return ['count' => count($rows), 'rows' => array_slice($rows, 0, self::ROWS)];
    }

    private function marksAboveMax(): array
    {
        $r = $this->rows(
            "SELECT CONCAT(s.first_name, ' ', s.last_name) AS learner, s.admission_number, a.title AS assessment,
                    CONCAT(sub.total_score, ' / ', a.total_marks) AS mark
               FROM assignment_submissions sub
               JOIN assignments a ON a.id = sub.assignment_id AND a.deleted_at IS NULL
               JOIN students s ON s.id = sub.student_id AND s.deleted_at IS NULL
              WHERE sub.deleted_at IS NULL AND a.total_marks > 0 AND sub.total_score > a.total_marks
             UNION ALL
             SELECT CONCAT(s.first_name, ' ', s.last_name), s.admission_number, CONCAT(a.title, ' (one question)'),
                    CONCAT(qm.marks_awarded, ' / ', q.marks)
               FROM question_marks qm
               JOIN assignment_questions q ON q.id = qm.question_id AND q.deleted_at IS NULL
               JOIN assignment_submissions sub ON sub.id = qm.submission_id AND sub.deleted_at IS NULL
               JOIN assignments a ON a.id = sub.assignment_id AND a.deleted_at IS NULL
               JOIN students s ON s.id = sub.student_id AND s.deleted_at IS NULL
              WHERE q.marks > 0 AND qm.marks_awarded > q.marks
             ORDER BY assessment, learner"
        );
        return $r + [
            'title' => 'Marks above the most possible',
            'why' => 'A mark higher than the assessment (or question) is out of pushes report card averages up.',
            'fix' => 'Open the assessment, then the script, and correct the mark.',
            'columns' => ['learner' => 'Learner', 'admission_number' => 'Adm. no.', 'assessment' => 'Assessment', 'mark' => 'Mark'],
        ];
    }

    private function missingMarks(?array $term): array
    {
        $meta = [
            'title' => 'Report card assessments with learners who have no mark',
            'why' => 'This term\'s report card assessments (LOA and AOI) whose deadline has passed (or that have none), with learners in the class who have no mark. Their report card leaves these out.',
            'fix' => 'Mark what was handed in, or give a mark for learners who sat it on paper.',
            'columns' => ['assessment' => 'Assessment', 'class' => 'Class', 'teacher' => 'Teacher', 'learners' => 'In class', 'marked' => 'Marked', 'missing' => 'No mark'],
        ];
        if ($term === null) {
            return $meta + ['count' => 0, 'rows' => []];
        }
        $r = $this->rows(
            "SELECT * FROM (
                SELECT a.title AS assessment,
                       COALESCE(CONCAT(c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT(' ', c.stream_name))), a.class_group_name, '') AS class,
                       CONCAT(t.first_name, ' ', t.last_name) AS teacher,
                       (SELECT COUNT(DISTINCT sde.student_id) FROM student_department_enrollments sde
                         LEFT JOIN classes sc ON sc.id = sde.class_id
                         WHERE sde.status = 'active' AND sde.deleted_at IS NULL AND sde.department_id = subj.department_id
                           AND (sde.class_id = a.class_id OR (a.class_group_name IS NOT NULL AND sc.name = a.class_group_name AND sc.academic_year_id = c2.academic_year_id)
                                OR EXISTS (SELECT 1 FROM assignment_classes ac WHERE ac.assignment_id = a.id AND ac.class_id = sde.class_id))) AS learners,
                       (SELECT COUNT(DISTINCT sub.student_id) FROM assignment_submissions sub
                         WHERE sub.assignment_id = a.id AND sub.deleted_at IS NULL AND sub.total_score IS NOT NULL) AS marked
                  FROM assignments a
                  JOIN subjects subj ON subj.id = a.subject_id
                  LEFT JOIN classes c ON c.id = a.class_id
                  LEFT JOIN classes c2 ON c2.id = COALESCE(a.class_id, (SELECT MIN(ac.class_id) FROM assignment_classes ac WHERE ac.assignment_id = a.id))
                  LEFT JOIN teachers t ON t.id = a.teacher_id
                 WHERE a.deleted_at IS NULL AND a.status = 'published' AND a.assessment_category IS NOT NULL
                   AND a.term_id = ? AND (COALESCE(a.deadline_at, a.due_date) IS NULL OR COALESCE(a.deadline_at, a.due_date) < NOW())
             ) x WHERE x.learners > x.marked
             ORDER BY (x.learners - x.marked) DESC",
            [(int) $term['id']]
        );
        foreach ($r['rows'] as &$row) {
            $row['missing'] = (int) $row['learners'] - (int) $row['marked'];
        }
        return $r + $meta;
    }

    private function learnersWithoutClass(): array
    {
        $standing = PromotionService::hasStanding($this->db) ? " AND s.standing = 'active'" : '';
        $contentOnly = Schema::hasColumn($this->db, 'students', 'is_content_only') ? ' AND s.is_content_only = 0' : '';
        $r = $this->rows(
            "SELECT CONCAT(s.first_name, ' ', s.last_name) AS learner, s.admission_number,
                    IF(s.class_id IS NULL, 'No class', 'No subjects') AS problem,
                    COALESCE(CONCAT(c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT(' ', c.stream_name))), '') AS class
               FROM students s LEFT JOIN classes c ON c.id = s.class_id
              WHERE s.deleted_at IS NULL AND s.is_active = 1{$standing}{$contentOnly}
                AND (s.class_id IS NULL OR NOT EXISTS (
                    SELECT 1 FROM student_department_enrollments sde WHERE sde.student_id = s.id AND sde.status = 'active' AND sde.deleted_at IS NULL))
              ORDER BY problem, s.last_name, s.first_name"
        );
        return $r + [
            'title' => 'Learners with no class or no subjects',
            'why' => 'They see no notes or assessments, and get no report card.',
            'fix' => 'Place them in a class on People, Students, and enrol their subjects with Bulk enrolment.',
            'columns' => ['learner' => 'Learner', 'admission_number' => 'Adm. no.', 'problem' => 'Problem', 'class' => 'Class'],
        ];
    }

    private function emptyReportSubjects(?array $term): array
    {
        $meta = [
            'title' => 'Report card subjects with no marks',
            'why' => 'This term\'s report cards list these subjects with nothing behind them, so they print empty.',
            'fix' => 'Check the subject\'s teacher has set and marked an LOA or AOI for the class, then make the report cards again.',
            'columns' => ['class' => 'Class', 'subject' => 'Subject', 'cards' => 'Report cards'],
        ];
        if ($term === null) {
            return $meta + ['count' => 0, 'rows' => []];
        }
        return $this->rows(
            "SELECT COALESCE(CONCAT(c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT(' ', c.stream_name))), '') AS class,
                    subj.name AS subject, COUNT(*) AS cards
               FROM report_card_subjects rcs
               JOIN report_cards rc ON rc.id = rcs.report_card_id AND rc.term_id = ?
               LEFT JOIN classes c ON c.id = rc.class_id
               JOIN subjects subj ON subj.id = rcs.subject_id
              WHERE rcs.avg_weight IS NULL OR rcs.assignments_included_count = 0
              GROUP BY rc.class_id, rcs.subject_id, class, subject
              ORDER BY class, subject",
            [(int) $term['id']]
        ) + $meta;
    }

    private function classesWithoutTeacher(?array $year): array
    {
        $meta = [
            'title' => 'Classes with no class teacher',
            'why' => 'Report cards need the class teacher\'s comment, and nobody follows the class up.',
            'fix' => 'Open School setup, Classes, and choose a class teacher.',
            'columns' => ['class' => 'Class', 'learners' => 'Learners'],
        ];
        if ($year === null) {
            return $meta + ['count' => 0, 'rows' => []];
        }
        return $this->rows(
            "SELECT CONCAT(c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT(' ', c.stream_name))) AS class,
                    (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND s.deleted_at IS NULL AND s.is_active = 1) AS learners
               FROM classes c
              WHERE c.deleted_at IS NULL AND c.academic_year_id = ? AND c.class_teacher_id IS NULL
                AND EXISTS (SELECT 1 FROM students s WHERE s.class_id = c.id AND s.deleted_at IS NULL AND s.is_active = 1)
              ORDER BY c.name, c.stream_name",
            [(int) $year['id']]
        ) + $meta;
    }

    private function departmentsWithoutTeacher(): array
    {
        return $this->rows(
            "SELECT d.name AS department,
                    (SELECT COUNT(DISTINCT sde.student_id) FROM student_department_enrollments sde
                      WHERE sde.department_id = d.id AND sde.status = 'active' AND sde.deleted_at IS NULL) AS learners
               FROM departments d
              WHERE d.deleted_at IS NULL
                AND EXISTS (SELECT 1 FROM student_department_enrollments sde WHERE sde.department_id = d.id AND sde.status = 'active' AND sde.deleted_at IS NULL)
                AND NOT EXISTS (SELECT 1 FROM teachers t WHERE t.deleted_at IS NULL AND t.is_active = 1 AND (t.department_id = d.id OR EXISTS (
                    SELECT 1 FROM teacher_department_assignments tda WHERE tda.teacher_id = t.id AND tda.department_id = d.id AND tda.deleted_at IS NULL)))
              ORDER BY learners DESC"
        ) + [
            'title' => 'Subjects with learners but no teacher',
            'why' => 'Learners are enrolled, but no active teacher is in the department, so nobody sets notes or assessments for them.',
            'fix' => 'Open People, Teachers, and add a teacher to the department.',
            'columns' => ['department' => 'Subject (department)', 'learners' => 'Learners'],
        ];
    }

    private function overdueUnmarked(): array
    {
        return $this->rows(
            "SELECT a.title AS assessment, CONCAT(t.first_name, ' ', t.last_name) AS teacher,
                    DATE(COALESCE(a.deadline_at, a.due_date)) AS deadline,
                    COUNT(*) AS waiting
               FROM assignments a
               JOIN assignment_submissions sub ON sub.assignment_id = a.id AND sub.deleted_at IS NULL
                AND sub.submitted_at IS NOT NULL AND sub.total_score IS NULL AND sub.status NOT IN ('graded', 'returned')
               LEFT JOIN teachers t ON t.id = a.teacher_id
              WHERE a.deleted_at IS NULL AND a.status = 'published'
                AND COALESCE(a.deadline_at, a.due_date) < NOW() - INTERVAL 7 DAY
              GROUP BY a.id, a.title, teacher, deadline
              ORDER BY deadline"
        ) + [
            'title' => 'Assessments a week past the deadline, not yet marked',
            'why' => 'Learners are waiting for feedback, and the marks are missing from report cards.',
            'fix' => 'Remind the teacher. Marking by question is the quickest way through a pile.',
            'columns' => ['assessment' => 'Assessment', 'teacher' => 'Teacher', 'deadline' => 'Deadline', 'waiting' => 'Scripts waiting'],
        ];
    }

    private function duplicateLearners(): array
    {
        $standing = PromotionService::hasStanding($this->db) ? " AND s.standing = 'active'" : '';
        $lin = Schema::hasColumn($this->db, 'students', 'lin');
        $byLin = $lin ? "
             UNION ALL
             SELECT GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name) ORDER BY s.id SEPARATOR ', '),
                    GROUP_CONCAT(s.admission_number ORDER BY s.id SEPARATOR ', '), CONCAT('Same LIN ', s.lin), COUNT(*)
               FROM students s
              WHERE s.deleted_at IS NULL AND s.is_active = 1{$standing} AND s.lin IS NOT NULL AND s.lin <> ''
              GROUP BY s.lin HAVING COUNT(*) > 1" : '';
        return $this->rows(
            "SELECT GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name) ORDER BY s.id SEPARATOR ', ') AS learners,
                    GROUP_CONCAT(s.admission_number ORDER BY s.id SEPARATOR ', ') AS admission_numbers,
                    CONCAT('Same name in ', c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT(' ', c.stream_name))) AS reason,
                    COUNT(*) AS accounts
               FROM students s JOIN classes c ON c.id = s.class_id
              WHERE s.deleted_at IS NULL AND s.is_active = 1{$standing}
              GROUP BY s.class_id, LOWER(TRIM(s.first_name)), LOWER(TRIM(s.last_name)), c.name, c.stream_name
             HAVING COUNT(*) > 1{$byLin}
             ORDER BY reason"
        ) + [
            'title' => 'Possible duplicate learners',
            'why' => 'One learner with two accounts splits their work and marks between them.',
            'fix' => 'Check the admission numbers. Keep the account the learner uses and turn the other off.',
            'columns' => ['learners' => 'Learners', 'admission_numbers' => 'Adm. nos.', 'reason' => 'Why', 'accounts' => 'Accounts'],
        ];
    }

    private function leaversStillSigningIn(): array
    {
        $meta = [
            'title' => 'Learners who left over a year ago and can still sign in',
            'why' => 'Learners who finished S.6 or left the school stay read-only so they can see their work. After a year, most schools turn the account off.',
            'fix' => 'On People, Students, tick them and turn the accounts off. Their work is kept.',
            'columns' => ['learner' => 'Learner', 'admission_number' => 'Adm. no.', 'standing' => 'Standing', 'since' => 'Since', 'last_login' => 'Last signed in'],
        ];
        if (!PromotionService::hasStanding($this->db)) {
            return $meta + ['count' => 0, 'rows' => []];
        }
        return $this->rows(
            "SELECT CONCAT(s.first_name, ' ', s.last_name) AS learner, s.admission_number,
                    IF(s.standing = 'left', 'Left school', 'Finished S.6') AS standing,
                    DATE(s.standing_changed_at) AS since, DATE(s.last_login_at) AS last_login
               FROM students s
              WHERE s.deleted_at IS NULL AND s.is_active = 1 AND s.standing IN ('left', 'completed_a')
                AND s.standing_changed_at < NOW() - INTERVAL 1 YEAR
              ORDER BY s.standing_changed_at"
        ) + $meta;
    }

    private function teachersOnFirstPassword(): array
    {
        return $this->rows(
            "SELECT CONCAT(t.first_name, ' ', t.last_name) AS teacher, t.username,
                    COALESCE(DATE(t.last_login_at), 'Never') AS last_login
               FROM teachers t
              WHERE t.deleted_at IS NULL AND t.is_active = 1 AND t.must_change_password = 1
              ORDER BY t.last_name, t.first_name"
        ) + [
            'title' => 'Teachers still on their first password',
            'why' => 'A first password is often shared or easy to guess. Tusome asks them to change it at their next sign-in.',
            'fix' => 'Ask them to sign in and choose their own password.',
            'columns' => ['teacher' => 'Teacher', 'username' => 'Username', 'last_login' => 'Last signed in'],
        ];
    }

    private function marksChangedAfterRelease(): array
    {
        $meta = [
            'title' => 'Marks changed after release (last 60 days)',
            'why' => 'A mark changed after the learner had it back. Usually a fair correction, but worth knowing who changed what.',
            'fix' => 'Nothing to fix unless a change looks wrong: then ask the person who made it.',
            'columns' => ['learner' => 'Learner', 'assessment' => 'Assessment', 'change' => 'Change', 'by' => 'By', 'at' => 'When'],
        ];
        if (!Schema::hasTable($this->db, 'mark_changes')) {
            return $meta + ['count' => 0, 'rows' => []];
        }
        return $this->rows(
            "SELECT CONCAT(s.first_name, ' ', s.last_name) AS learner, a.title AS assessment,
                    CONCAT(COALESCE(mc.old_score, 'none'), ' to ', COALESCE(mc.new_score, 'none')) AS `change`,
                    COALESCE(mc.changed_by_name, IF(mc.source = 'auto-marking', 'Auto-marking', 'Unknown')) AS `by`,
                    DATE_FORMAT(mc.changed_at, '%Y-%m-%d %H:%i') AS `at`
               FROM mark_changes mc
               JOIN students s ON s.id = mc.student_id
               JOIN assignments a ON a.id = mc.assignment_id
              WHERE mc.changed_at > NOW() - INTERVAL 60 DAY
              ORDER BY mc.changed_at DESC"
        ) + $meta;
    }
}
