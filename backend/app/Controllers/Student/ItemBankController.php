<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Utils\ItemBankCover;
use eSpace\App\Utils\ItemBankDownload;
use eSpace\App\Support\StudentAccess;

/**
 * Student Item Bank Controller
 *
 * Read-only access to PDF item bank resources - identical in shape and behavior to
 * Student\LibraryController, just backed by item_bank_questions instead of library_books. A
 * resource is visible once published if the student is enrolled in its department, and (when the
 * resource targets a specific class) the student's class in that department matches.
 */
class ItemBankController extends Controller
{
    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    private function getStudentId(): ?int
    {
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return null;
        }

        $db = $this->getDb();
        $stmt = $db->prepare("SELECT id FROM students WHERE id = :user_id AND deleted_at IS NULL");
        $stmt->execute(['user_id' => $userId]);
        $student = $stmt->fetch();

        return $student ? (int) $student['id'] : null;
    }

    /**
     * Visibility rule shared by index() and show(): the resource must be published, and the
     * student must have a department enrollment matching the resource's department (any class or
     * stream: papers are for the whole department, as eLibrary books are). The enrollment
     * must also have existed by the time the resource was published (no lower bound - content
     * from before a student joined still shows; a closed enrollment stops surfacing anything
     * published after the student left). See 068_extend_student_department_enrollments.sql.
     */
    public static function visibilityClause(): string
    {
        $db = \eSpace\Config\Database::getInstance();
        // Item bank papers are for the whole department, like eLibrary books: every learner taking
        // the subject's department sees them, whatever class or stream the teacher picked
        return "q.status = 'published' AND q.deleted_at IS NULL AND EXISTS (
            SELECT 1 FROM student_department_enrollments sde
            WHERE sde.student_id = :student_id
              AND sde.department_id = q.department_id
              AND sde.deleted_at IS NULL
              AND " . \eSpace\App\Support\StudentAccess::keptEnrollmentSql() . "
              AND q.published_at <= COALESCE(sde.end_date, NOW())
              AND " . StudentAccess::contentClassScopeSql($db, 'q') . "
        ) AND NOT EXISTS (
            SELECT 1 FROM student_teacher_enrollments ste
            WHERE ste.student_id = :student_id_te
              AND ste.teacher_id = q.created_by
              AND ste.department_id = q.department_id
              AND ste.status = 'withdrawn'
        )";
    }

    /**
     * Get all item bank resources visible to the student
     * GET /student/itembank
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }

        $search = $this->query('search', '');
        $subjectId = $this->query('subject_id', '');

        $db = $this->getDb();

        $where = [$this->visibilityClause()];
        $params = ['student_id' => $studentId, 'student_id_te' => $studentId];

        if (!empty($search)) {
            $where[] = '(q.question_text LIKE :search OR q.explanation LIKE :search)';
            $params['search'] = "%{$search}%";
        }

        if (!empty($subjectId)) {
            $where[] = 'q.subject_id = :subject_id';
            $params['subject_id'] = $subjectId;
        }

        $whereClause = implode(' AND ', $where);

        $cover = ItemBankCover::select($db);
        $download = ItemBankDownload::select($db);
        $sql = "SELECT q.id, q.subject_id, q.class_id, q.question_text as title, q.explanation as description,
                       q.file_path, q.file_type, q.file_size, q.question_type, {$cover}, {$download}, q.published_at, q.created_at,
                       s.name as subject_name, s.code as subject_code,
                       t.first_name as teacher_first_name, t.last_name as teacher_last_name
                FROM item_bank_questions q
                LEFT JOIN subjects s ON q.subject_id = s.id
                LEFT JOIN teachers t ON q.created_by = t.id
                WHERE {$whereClause}
                ORDER BY q.published_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $resources = $stmt->fetchAll();

        $this->success(['resources' => $resources, 'subjects' => $this->enrolledSubjects($db, $studentId)]);
    }

    /**
     * Get a single resource
     * GET /student/itembank/{id}
     */
    public function show($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }

        $id = (int) $id;
        $db = $this->getDb();

        $whereClause = $this->visibilityClause();

        $cover = ItemBankCover::select($db);
        $download = ItemBankDownload::select($db);
        $sql = "SELECT q.id, q.subject_id, q.class_id, q.question_text as title, q.explanation as description,
                       q.file_path, q.file_type, q.file_size, q.question_type, {$cover}, {$download}, q.published_at, q.created_at,
                       s.name as subject_name, s.code as subject_code,
                       t.first_name as teacher_first_name, t.last_name as teacher_last_name
                FROM item_bank_questions q
                LEFT JOIN subjects s ON q.subject_id = s.id
                LEFT JOIN teachers t ON q.created_by = t.id
                WHERE q.id = :id AND {$whereClause}";

        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $id, 'student_id' => $studentId, 'student_id_te' => $studentId]);
        $resource = $stmt->fetch();

        if (!$resource) {
            $this->notFound('Resource not found or not accessible');
            return;
        }

        $this->recordOpen($db, $id, $studentId);

        $this->success($resource);
    }

    /**
     * Marks a resource as opened for engagement analytics (Teacher/HOD/Admin engagement
     * dashboards). item_bank_attempts has no unique key (it's an attempt log, not a progress
     * table), so this is a check-then-insert rather than an upsert - one "opened" row per
     * (question_id, student_id), simple "opened at least once" tracking per the scope decision in
     * the engagement-analytics plan (this item bank is document resources, not interactive
     * questions with a real answer/is_correct to record).
     */
    private function recordOpen($db, int $questionId, int $studentId): void
    {
        $exists = $db->prepare(
            "SELECT 1 FROM item_bank_attempts WHERE question_id = :question_id AND student_id = :student_id LIMIT 1"
        );
        $exists->execute(['question_id' => $questionId, 'student_id' => $studentId]);
        if ($exists->fetch()) {
            return;
        }

        $stmt = $db->prepare(
            "INSERT INTO item_bank_attempts (question_id, student_id, mode, attempted_at)
             VALUES (:question_id, :student_id, 'practice', NOW())"
        );
        $stmt->execute(['question_id' => $questionId, 'student_id' => $studentId]);
    }

    /**
     * Every subject the student is enrolled in (the subjects of their departments), so the shelf
     * page can show an empty docket for a subject that has no resources yet.
     */
    private function enrolledSubjects($db, int $studentId): array
    {
        $stmt = $db->prepare(
            "SELECT DISTINCT s.id, s.name, s.code
             FROM subjects s
             INNER JOIN student_department_enrollments sde ON sde.department_id = s.department_id
             WHERE sde.student_id = :student_id AND sde.deleted_at IS NULL AND " . \eSpace\App\Support\StudentAccess::keptEnrollmentSql() . " AND s.deleted_at IS NULL
             ORDER BY s.name"
        );
        $stmt->execute(['student_id' => $studentId]);
        return $stmt->fetchAll();
    }
}
