<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\SubmissionScriptService;
use eSpace\App\Services\AssignmentPreviewService;
use eSpace\App\Services\AdminAssessmentManager;

/**
 * Admin Assignment Controller
 *
 * Read-only, school-wide oversight of every assignment, including a "Preview as Student" view
 * identical to what a teacher sees for their own assignment. Admin can't create/edit/delete/grade.
 */
class AssignmentController extends Controller
{
    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /**
     * GET /admin/assignments?status=&department_id=
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $status = $this->query('status', '');
        $departmentId = $this->query('department_id', '');

        $db = $this->getDb();
        $where = ['a.deleted_at IS NULL'];
        // assessments of a deleted teacher are closed (marks kept) - not listed for managing
        if ($this->hasRemovedColumn($db)) {
            $where[] = 'a.removed_at IS NULL';
        }
        $params = [];

        if (!empty($status)) {
            $where[] = 'a.status = :status';
            $params['status'] = $status;
        }

        if (!empty($departmentId)) {
            $where[] = 't.department_id = :department_id';
            $params['department_id'] = $departmentId;
        }

        $whereClause = implode(' AND ', $where);

        $sql = "SELECT a.id, a.title, a.status, a.due_date, a.total_marks, a.category,
                       a.open_at, a.allow_late_submission, COALESCE(a.deadline_at, a.due_date) AS deadline,
                       -- whether its students can see it now (the server's clock, not the browser's)
                       (a.open_at IS NOT NULL AND a.open_at > NOW()) AS not_open_yet,
                       (COALESCE(a.deadline_at, a.due_date) IS NOT NULL AND COALESCE(a.deadline_at, a.due_date) < NOW()) AS past_deadline,
                       s.name as subject_name, c.name as class_name, c.stream_name as class_stream_name,
                       a.class_group_name,
                       -- every stream it is set for: its own class plus any extra ticked streams
                       (SELECT GROUP_CONCAT(DISTINCT x.stream_name ORDER BY x.stream_name SEPARATOR ',') FROM classes x
                         WHERE x.id = a.class_id OR x.id IN (SELECT ac.class_id FROM assignment_classes ac WHERE ac.assignment_id = a.id)) AS target_streams,
                       -- how many streams its class has this year, to tell 'all streams ticked' apart
                       (SELECT COUNT(*) FROM classes y WHERE y.name = COALESCE(a.class_group_name, c.name) AND y.deleted_at IS NULL
                         AND y.academic_year_id = COALESCE(c.academic_year_id, (SELECT ay.id FROM academic_years ay WHERE ay.is_current = 1 LIMIT 1))) AS class_stream_count,
                       d.name as department_name,
                       CONCAT(t.first_name, ' ', t.last_name) as teacher_name,
                       (SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = a.id AND deleted_at IS NULL AND status IN ('submitted','marking','graded','returned')) as submissions_count
                FROM assignments a
                INNER JOIN teachers t ON a.teacher_id = t.id
                LEFT JOIN subjects s ON a.subject_id = s.id
                LEFT JOIN classes c ON a.class_id = c.id
                LEFT JOIN departments d ON t.department_id = d.id
                WHERE {$whereClause}
                ORDER BY a.updated_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['visibility'] = AdminAssessmentManager::visibility((string) $r['status'], (bool) $r['not_open_yet'], (bool) $r['past_deadline'], (bool) $r['allow_late_submission']);
            unset($r['not_open_yet'], $r['past_deadline']);
        }
        unset($r);

        $this->success(['assignments' => $rows]);
    }

    /**
     * Where an assessment went, whether its students can see it now, and each student's place
     * with it (handed in, started, opened, not opened).
     * GET /admin/assignments/{id}/monitor
     */
    public function monitor($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $data = (new AdminAssessmentManager())->monitor((int) $id);
        if ($data === null) {
            $this->notFound('Assessment not found');
            return;
        }
        $this->success($data);
    }

    /**
     * The admin changes an assessment's title, instructions, opening time, deadline (moved or
     * removed), late work, total or pass mark. The teacher is told what changed.
     * PUT /admin/assignments/{id}
     */
    public function update($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $allowed = ['title', 'instructions', 'open_at', 'due_date', 'allow_late_submission', 'total_marks', 'pass_mark', 'question_marks'];
        $input = array_intersect_key((array) $this->input(), array_flip($allowed));
        $adminId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        [$ok, $result, $changed] = (new AdminAssessmentManager())->update((int) $id, $input, $adminId);
        if (!$ok) {
            if ($result === 'not_found') {
                $this->notFound('Assessment not found');
            } elseif (is_array($result)) {
                $this->validationError($result);
            } else {
                $this->error('Could not save the changes', 500);
            }
            return;
        }
        $this->success(['changed' => $changed], $changed ? 'Saved: ' . implode(', ', $changed) : 'Nothing changed');
    }

    private function hasRemovedColumn($db): bool
    {
        try {
            return (bool) $db->query("SHOW COLUMNS FROM assignments LIKE 'removed_at'")->fetch();
        } catch (\PDOException $e) {
            return false;
        }
    }

    /**
     * Delete any assessment school-wide. It disappears for its teacher and students, and its
     * results no longer count on report cards (those read only assessments that aren't deleted).
     * DELETE /admin/assignments/{id}
     */
    public function delete($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare('SELECT id, title FROM assignments WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([(int) $id]);
        $assignment = $stmt->fetch();
        if (!$assignment) {
            $this->notFound('Assessment not found');
            return;
        }

        try {
            $db->prepare('UPDATE assignments SET deleted_at = NOW() WHERE id = ?')->execute([(int) $id]);
        } catch (\PDOException $e) {
            error_log('Admin assessment delete failed: ' . $e->getMessage());
            $this->error('Failed to delete assessment', 500);
            return;
        }
        $this->success([], "\"{$assignment['title']}\" deleted");
    }

    /**
     * Publish a teacher's assessment left in draft: the same checks and student notices as when
     * the teacher publishes it themselves (Teacher\AssignmentController::publishById), and the
     * teacher is told an admin published it.
     * POST /admin/assignments/{id}/publish
     */
    public function publish($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare('SELECT id, title, status, teacher_id FROM assignments WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([(int) $id]);
        $assignment = $stmt->fetch();
        if (!$assignment) {
            $this->notFound('Assessment not found');
            return;
        }
        if ($assignment['status'] === 'published') {
            $this->success([], "\"{$assignment['title']}\" is already published");
            return;
        }

        $result = (new \eSpace\App\Controllers\Teacher\AssignmentController())->publishById((int) $id);
        if (!empty($result['errors'])) {
            $this->validationError($result['errors'], 'This assessment cannot be published yet');
            return;
        }
        if (!empty($result['failed'])) {
            $this->error('Failed to publish assessment', 500);
            return;
        }

        if (!empty($assignment['teacher_id'])) {
            try {
                (new \eSpace\App\Services\NotificationService())->notify(
                    (int) $assignment['teacher_id'],
                    'teacher',
                    'assessment_published_by_admin',
                    'Assessment published',
                    "An admin published your draft \"{$assignment['title']}\". Your students can now see it.",
                    ['assignment_id' => (int) $id]
                );
            } catch (\Throwable $e) {
                error_log('Telling the teacher about an admin publish failed: ' . $e->getMessage());
            }
        }

        $this->success(['status' => 'published'], "\"{$assignment['title']}\" published");
    }

    /**
     * Put a published assessment back in draft: students stop seeing it (their work is kept, and
     * comes back with it if it is published again), and the teacher is told.
     * POST /admin/assignments/{id}/unpublish
     */
    public function unpublish($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare('SELECT id, title, status, teacher_id FROM assignments WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([(int) $id]);
        $assignment = $stmt->fetch();
        if (!$assignment) {
            $this->notFound('Assessment not found');
            return;
        }
        if ($assignment['status'] === 'draft') {
            $this->success([], "\"{$assignment['title']}\" is already a draft");
            return;
        }

        try {
            $db->prepare("UPDATE assignments SET status = 'draft', is_published = 0, updated_at = NOW() WHERE id = ?")->execute([(int) $id]);
        } catch (\PDOException $e) {
            error_log('Admin assessment unpublish failed: ' . $e->getMessage());
            $this->error('Failed to move the assessment back to draft', 500);
            return;
        }

        if (!empty($assignment['teacher_id'])) {
            try {
                (new \eSpace\App\Services\NotificationService())->notify(
                    (int) $assignment['teacher_id'],
                    'teacher',
                    'assessment_unpublished_by_admin',
                    'Assessment moved to draft',
                    "An admin moved your assessment \"{$assignment['title']}\" back to draft. Students can't see it until it is published again.",
                    ['assignment_id' => (int) $id]
                );
            } catch (\Throwable $e) {
                error_log('Telling the teacher about an admin unpublish failed: ' . $e->getMessage());
            }
        }

        $this->success(['status' => 'draft'], "\"{$assignment['title']}\" moved back to draft");
    }

    /**
     * "Preview as Student" for any assignment school-wide
     * GET /admin/assignments/{id}/preview
     */
    public function preview(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $assignmentId = (int) $this->routeParam('id');

        $service = new AssignmentPreviewService();
        $assignment = $service->getAssignmentMeta($assignmentId);

        if (!$assignment) {
            $this->notFound('Assignment not found');
            return;
        }

        $questions = $service->getQuestionsForPreview($assignmentId);
        $this->success($service->buildPreviewPayload($assignment, $questions));
    }

    /**
     * An assessment's submissions and stats, for viewing the marked scripts (read-only).
     * GET /admin/assignments/{id}/submissions
     */
    public function submissions($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT a.id, a.title, sub.department_id AS subject_department_id, t.department_id AS teacher_department_id
             FROM assignments a INNER JOIN teachers t ON t.id = a.teacher_id LEFT JOIN subjects sub ON sub.id = a.subject_id
             WHERE a.id = ? AND a.deleted_at IS NULL"
        );
        $stmt->execute([(int) $id]);
        $assignment = $stmt->fetch();
        if (!$assignment) {
            $this->notFound('Assessment not found');
            return;
        }
        $departmentId = $assignment['subject_department_id'] ?? $assignment['teacher_department_id'];
        $this->success(SubmissionScriptService::submissions($db, (int) $id, $departmentId !== null ? (int) $departmentId : null)
            + ['assignment' => ['id' => (int) $assignment['id'], 'title' => $assignment['title']]]);
    }

    /**
     * Super admin only: return a marked script to its student, as its teacher would.
     * POST /admin/assignments/{id}/submissions/{submissionId}/return
     */
    public function returnScript($id, $submissionId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        if ($this->getCurrentUserRole() !== 'super_admin') {
            $this->forbidden('Only a super admin can return a script');
            return;
        }
        $db = $this->getDb();
        $stmt = $db->prepare('SELECT * FROM assignment_submissions WHERE id = ? AND assignment_id = ? AND deleted_at IS NULL');
        $stmt->execute([(int) $submissionId, (int) $id]);
        $submission = $stmt->fetch();
        if (!$submission) {
            $this->notFound('Submission not found');
            return;
        }
        if ($submission['status'] !== 'graded') {
            $this->error('Only a marked script that has not been returned can be returned', 400);
            return;
        }
        try {
            SubmissionScriptService::release($db, $submission);
            $this->success([], 'Script returned to the student');
        } catch (\Exception $e) {
            error_log('Admin returnScript failed: ' . $e->getMessage());
            $this->serverError('Failed to return the script');
        }
    }

    /**
     * One student's marked script - questions, answers, marks, feedback and the teacher's
     * marks on the page. Read-only.
     * GET /admin/assignments/{id}/submissions/{submissionId}
     */
    public function submissionDetail($id, $submissionId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $script = SubmissionScriptService::detail($this->getDb(), (int) $id, (int) $submissionId);
        if (!$script) {
            $this->notFound('Submission not found');
            return;
        }
        $this->success($script);
    }

    /**
     * Turn a learner's handed-in photo a quarter turn, with every mark on it (AnswerFileRotation).
     * POST /admin/assignments/{id}/submissions/{submissionId}/rotate-answer-file
     */
    public function rotateAnswerFile($id, $submissionId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $stmt = $this->getDb()->prepare('SELECT 1 FROM assignment_submissions WHERE id = ? AND assignment_id = ?');
        $stmt->execute([(int) $submissionId, (int) $id]);
        if (!$stmt->fetchColumn()) {
            $this->notFound('Submission not found');
            return;
        }
        $data = $this->input();
        try {
            $attachmentId = !empty($data['attachment_id']) ? (int) $data['attachment_id'] : null;
            $this->success(\eSpace\App\Services\AnswerFileRotation::rotate($this->getDb(), (int) $submissionId, (int) ($data['question_id'] ?? 0), $attachmentId, (string) ($data['direction'] ?? '')));
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 422);
        } catch (\Throwable $e) {
            error_log('Rotate answer file: ' . $e->getMessage());
            $this->error('The picture could not be turned. Try again.', 500);
        }
    }
}
