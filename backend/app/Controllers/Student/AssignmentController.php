<?php

namespace eSpace\App\Controllers\Student;

use eSpace\App\Utils\MimeType;
use eSpace\App\Support\AssignmentRemoval;
use eSpace\App\Controllers\Controller;
use eSpace\Config\Database;
use eSpace\App\Services\ENoteAssessmentReach;
use eSpace\App\Utils\Grading;

class AssignmentController extends Controller
{
    private $pdo;

    public function __construct()
    {
        parent::__construct();
        $this->pdo = Database::getInstance();
    }

    private function assignmentClassScopeSql(): string
    {
        return \eSpace\App\Support\StudentAccess::assignmentClassScopeSql($this->pdo);
    }

    /**
     * Get student's assignments
     */
    public function index()
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();

        // duplicated eNote topics' LOA/AOI, once after deploy (see ENoteAssessmentReach)
        ENoteAssessmentReach::backfillOnce(Database::getInstance());

        try {
            \eSpace\App\Utils\AssignmentRedo::ensureSchema($this->pdo);
            // timed papers whose time ran out while the page was closed: handed in (and objectives
            // marked) now, so the list says done and shows the score
            \eSpace\App\Utils\TimedAttempt::closeExpired($this->pdo, (int) $studentId);
            $sql = "SELECT
                a.id,
                a.title,
                a.instructions,
                a.open_at,
                COALESCE(a.published_at, a.created_at) AS set_at,
                " . \eSpace\App\Utils\AssignmentRedo::dueSql((string) (int) $studentId) . " AS due_date,
                a.total_marks,
                a.pass_mark,
                a.duration_minutes,
                a.allow_late_submission,
                a.attempts_allowed,
                a.status as assignment_status,
                a.assessment_category,
                a.category,
                a.subject_id,
                s.name as subject_name,
                CONCAT(t.first_name, ' ', t.last_name) as teacher_name,
                sub.id as submission_id,
                COALESCE(sub.status, 'new') as submission_status,
                sub.total_score,
                sub.percentage,
                sub.submitted_at,
                sub.released_at
                FROM assignments a
                INNER JOIN subjects s ON a.subject_id = s.id
                INNER JOIN teachers t ON a.teacher_id = t.id
                LEFT JOIN (
                    SELECT * FROM assignment_submissions
                    WHERE student_id = :student_id_sub
                    ORDER BY attempt_number DESC
                ) sub ON a.id = sub.assignment_id
                WHERE a.status = 'published'
                AND a.deleted_at IS NULL" . AssignmentRemoval::openOrSubmitted((string) (int) $studentId) . "
                AND (a.open_at IS NULL OR a.open_at <= NOW())
                AND EXISTS (
                    SELECT 1 FROM student_department_enrollments sde
                    LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                    WHERE sde.student_id = :student_id_enroll
                      AND " . $this->assignmentClassScopeSql() . "
                      AND sde.department_id = s.department_id
                      AND sde.deleted_at IS NULL
                      AND " . \eSpace\App\Support\StudentAccess::keptEnrollmentSql() . "
                      AND COALESCE(a.published_at, a.created_at) BETWEEN LEAST(sde.start_date, COALESCE((SELECT ay_w.start_date FROM academic_years ay_w WHERE ay_w.name = sde.academic_year AND ay_w.deleted_at IS NULL LIMIT 1), sde.start_date)) AND COALESCE(sde.end_date, NOW())
                )
                AND NOT EXISTS (
                    SELECT 1 FROM student_teacher_enrollments ste
                    WHERE ste.student_id = :student_id_te
                      AND ste.teacher_id = a.teacher_id
                      AND ste.department_id = s.department_id
                      AND ste.status = 'withdrawn'
                )
                ORDER BY COALESCE(a.due_date, a.published_at, a.created_at) DESC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['student_id_sub' => $studentId, 'student_id_enroll' => $studentId, 'student_id_te' => $studentId]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            // submission_status carries in_progress/submitted/marking/graded/returned (or 'new' when
            // no submission exists yet); map it onto the status vocabulary the frontend actually
            // renders buttons for. Only 'returned' becomes 'marked' - that's the one state
            // getResult() actually allows (released_at IS NOT NULL), set exactly when the teacher
            // clicks "Return to Student". 'graded' means marking is done but not yet released, so it
            // must NOT show a "View Result" button the student would just bounce off of; 'marking'
            // is likewise still in-progress from the student's point of view. Mark unsubmitted
            // assignments past their deadline as overdue.
            $statusMap = [
                'marking' => 'submitted',
                'graded' => 'submitted',
                'returned' => 'marked',
            ];
            $now = new \DateTime((string) $this->pdo->query('SELECT NOW()')->fetchColumn());
            $assignments = array_map(function ($row) use ($now, $statusMap) {
                $status = $statusMap[$row['submission_status']] ?? $row['submission_status'];

                if (in_array($status, ['new', 'in_progress'], true) && !empty($row['due_date'])) {
                    if ($now > new \DateTime($row['due_date'])) {
                        $status = 'overdue';
                    }
                }

                // The score itself must stay hidden until release too (matches getResult()'s
                // released_at gate) - otherwise completeMarking() setting total_score on a still-
                // 'graded' (not yet returned) submission would leak the score here before the
                // teacher ever clicks "Return to Student".
                $released = $status === 'marked';

                $row['status'] = $status;
                $row['submission'] = $row['submission_id'] ? [
                    'id' => (int) $row['submission_id'],
                    'total_score' => ($released && $row['total_score'] !== null) ? (float) $row['total_score'] : null,
                    'percentage' => ($released && $row['percentage'] !== null) ? (float) $row['percentage'] : null,
                    'submitted_at' => $row['submitted_at'],
                    // when it came back marked - the "Finished work" list is newest first
                    'released_at' => $released ? $row['released_at'] : null,
                ] : null;

                unset($row['submission_id'], $row['submission_status'], $row['total_score'], $row['percentage'], $row['submitted_at'], $row['released_at']);

                return $row;
            }, $rows);

            $this->success($assignments, 'Assignments retrieved successfully');
        } catch (\Exception $e) {
            error_log("Failed to fetch assignments: " . $e->getMessage());
            $this->error('Failed to fetch assignments: ' . $e->getMessage(), 500);
        }
    }

    /**
     * How many assessments are waiting that the student has not started - open now, not past
     * their deadline, nothing handed in - for the red count on Assessments in the menu.
     * GET /student/assignments/new-count
     */
    public function newCount()
    {
        $this->requireAuth();
        $this->requireRole('student');
        $studentId = (int) $this->getCurrentUserId();

        try {
            \eSpace\App\Utils\AssignmentRedo::ensureSchema($this->pdo);
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(DISTINCT a.id)
                 FROM assignments a
                 INNER JOIN subjects s ON a.subject_id = s.id
                 WHERE a.status = 'published' AND a.deleted_at IS NULL" . AssignmentRemoval::openOrSubmitted((string) $studentId) . "
                   AND (a.open_at IS NULL OR a.open_at <= NOW())
                   AND (" . \eSpace\App\Utils\AssignmentRedo::dueSql((string) $studentId) . " IS NULL OR " . \eSpace\App\Utils\AssignmentRedo::dueSql((string) $studentId) . " > NOW())
                   AND NOT EXISTS (SELECT 1 FROM assignment_submissions sb WHERE sb.assignment_id = a.id AND sb.student_id = ? AND sb.deleted_at IS NULL)
                   AND " . \eSpace\App\Services\AssignmentAccess::clause()
            );
            $stmt->execute([$studentId, $studentId, $studentId]);
            $this->success(['count' => (int) $stmt->fetchColumn()]);
        } catch (\Exception $e) {
            error_log('Assessment count failed: ' . $e->getMessage());
            $this->success(['count' => 0]);
        }
    }

    /**
     * True once the deadline has gone by, on the database's clock. No deadline: never. A learner
     * whose work the teacher deleted to be done again has until the redo date instead.
     */
    private function pastDeadline(int $assignmentId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(deadline_at, due_date) < NOW() FROM assignments WHERE id = :id');
        $stmt->execute(['id' => $assignmentId]);
        if (!(bool) $stmt->fetchColumn()) {
            return false;
        }
        return \eSpace\App\Utils\AssignmentRedo::until($this->pdo, $assignmentId, (int) $this->getCurrentUserId()) === null;
    }

    /** The refusal the answering page recognises, so it can lock instead of retrying */
    private function deadlineRefused(): void
    {
        $this->error('The deadline has passed - this can no longer be handed in', 403, ['deadline_passed' => true]);
    }


    /**
     * Get single assignment for student to answer
     */
    public function show()
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $assignmentId = $this->routeParam('id');

        try {
            // Check if student has access to this assignment
            $checkSql = "SELECT a.*, 
                s.name as subject_name,
                CONCAT(t.first_name, ' ', t.last_name) as teacher_name
                FROM assignments a
                INNER JOIN subjects s ON a.subject_id = s.id
                INNER JOIN teachers t ON a.teacher_id = t.id
                WHERE a.id = :assignment_id
                AND a.status = 'published'
                AND a.deleted_at IS NULL
                AND (a.open_at IS NULL OR a.open_at <= NOW())" . AssignmentRemoval::openOrSubmitted((string) (int) $studentId) . "
                AND EXISTS (
                    SELECT 1 FROM student_department_enrollments sde
                    LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                    WHERE sde.student_id = :student_id
                      AND " . $this->assignmentClassScopeSql() . "
                      AND sde.department_id = s.department_id
                      AND sde.deleted_at IS NULL
                      AND " . \eSpace\App\Support\StudentAccess::keptEnrollmentSql() . "
                      AND COALESCE(a.published_at, a.created_at) BETWEEN LEAST(sde.start_date, COALESCE((SELECT ay_w.start_date FROM academic_years ay_w WHERE ay_w.name = sde.academic_year AND ay_w.deleted_at IS NULL LIMIT 1), sde.start_date)) AND COALESCE(sde.end_date, NOW())
                )
                AND NOT EXISTS (
                    SELECT 1 FROM student_teacher_enrollments ste
                    WHERE ste.student_id = :student_id_te
                      AND ste.teacher_id = a.teacher_id
                      AND ste.department_id = s.department_id
                      AND ste.status = 'withdrawn'
                )";

            $stmt = $this->pdo->prepare($checkSql);
            $stmt->execute([
                'assignment_id' => $assignmentId,
                'student_id' => $studentId,
                'student_id_te' => $studentId
            ]);
            $assignment = $stmt->fetch();

            if (!$assignment) {
                $this->notFound('Assignment not found or access denied');
                return;
            }
            // the admin's "opened but not handed in" list
            \eSpace\App\Utils\AssignmentViews::record($this->pdo, (int) $assignmentId, (int) $studentId);
            // the marking rubric is for teachers
            unset($assignment['rubric'], $assignment['ai_marking']);
            // work deleted by the teacher to be done again: the redo date is this learner's deadline
            $redoUntil = \eSpace\App\Utils\AssignmentRedo::until($this->pdo, (int) $assignmentId, (int) $studentId);
            if ($redoUntil !== null) {
                $assignment['due_date'] = $redoUntil;
                $assignment['deadline_at'] = $redoUntil;
                $assignment['redo_until'] = $redoUntil;
            }

            // A timed paper: the questions come only once the student begins, and that starts the
            // clock. Time already run out: what was saved is handed in.
            if ((int) ($assignment['duration_minutes'] ?? 0) > 0) {
                $stmt = $this->pdo->prepare('SELECT id FROM assignment_submissions WHERE assignment_id = :assignment_id AND student_id = :student_id LIMIT 1');
                $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId]);
                $startedId = $stmt->fetchColumn();
                if (!$startedId) {
                    if (!$this->query('begin')) {
                        $this->success(['assignment' => $assignment, 'questions' => [], 'not_started' => true, 'submission_id' => null, 'submission_status' => null]);
                        return;
                    }
                    if (!$this->pastDeadline((int) $assignmentId)) {
                        $this->pdo->prepare(
                            "INSERT IGNORE INTO assignment_submissions (assignment_id, student_id, attempt_number, started_at, status, created_at, updated_at)
                             VALUES (:assignment_id, :student_id, 1, NOW(), 'in_progress', NOW(), NOW())"
                        )->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId]);
                    }
                } else {
                    \eSpace\App\Utils\TimedAttempt::closeExpired($this->pdo, (int) $studentId, (int) $assignmentId);
                }
            }

            // Get questions
            $questionsSql = "SELECT * FROM assignment_questions 
                            WHERE assignment_id = :assignment_id 
                            AND parent_question_id IS NULL
                            ORDER BY display_order ASC";
            
            $stmt = $this->pdo->prepare($questionsSql);
            $stmt->execute(['assignment_id' => $assignmentId]);
            $questions = $this->withoutGuides($stmt->fetchAll());

            // Get options for objective questions, and sub-questions for scenario questions
            foreach ($questions as &$question) {
                if (in_array($question['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'])) {
                    // Never is_correct: this goes to the learner's browser, where anyone can read it
                    $optionsSql = "SELECT id, question_id, option_text, display_order FROM assignment_question_options
                                  WHERE question_id = :question_id
                                  ORDER BY display_order ASC";
                    $stmt = $this->pdo->prepare($optionsSql);
                    $stmt->execute(['question_id' => $question['id']]);
                    $question['options'] = $stmt->fetchAll();
                }

                if ($question['question_type'] === 'scenario') {
                    $subQuestionsSql = "SELECT * FROM assignment_questions
                                        WHERE parent_question_id = :parent_question_id
                                        AND deleted_at IS NULL
                                        ORDER BY display_order ASC";
                    $stmt = $this->pdo->prepare($subQuestionsSql);
                    $stmt->execute(['parent_question_id' => $question['id']]);
                    $question['sub_questions'] = $this->withoutGuides($stmt->fetchAll());
                }

                // Teacher's authoring annotations (read-only layer) - relevant for any non-objective
                // question, since every free-response question now offers a drawing/annotation layer
                // alongside its typed answer, not just questions locked to canvas/pdf_annotation.
                if (!in_array($question['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'], true)) {
                    $qaStmt = $this->pdo->prepare("SELECT page_number, annotation_data FROM question_annotations WHERE question_id = :question_id ORDER BY page_number ASC");
                    $qaStmt->execute(['question_id' => $question['id']]);
                    $questionPages = [];
                    foreach ($qaStmt->fetchAll() as $qaRow) {
                        $questionPages[(int) $qaRow['page_number']] = json_decode($qaRow['annotation_data'] ?? '[]', true) ?: [];
                    }
                    $question['question_annotations'] = $questionPages;
                }
            }

            // Check for existing submission
            $submissionSql = "SELECT * FROM assignment_submissions 
                              WHERE assignment_id = :assignment_id 
                              AND student_id = :student_id
                              ORDER BY attempt_number DESC LIMIT 1";
            
            $stmt = $this->pdo->prepare($submissionSql);
            $stmt->execute([
                'assignment_id' => $assignmentId,
                'student_id' => $studentId
            ]);
            $submission = $stmt->fetch();

            $submissionId = $submission ? $submission['id'] : null;
            $existingAnswers = [];
            $answerAnnotationsByQuestion = [];
            $answerAttachmentsByQuestion = [];
            $practicalFilesByQuestion = [];

            if ($submission) {
                $answersSql = "SELECT * FROM assignment_answers
                              WHERE submission_id = :submission_id";
                $stmt = $this->pdo->prepare($answersSql);
                $stmt->execute(['submission_id' => $submission['id']]);
                $existingAnswers = $stmt->fetchAll();

                // ICT practicals: the learner's file in each app they used
                $answerByQuestion = array_column($existingAnswers, null, 'question_id');
                foreach ($questions as $pq) {
                    if (!empty($pq['practical_app'])) {
                        $practicalFilesByQuestion[(int) $pq['id']] = \eSpace\App\Utils\Practical::files($this->pdo, (int) $submission['id'], $pq, $answerByQuestion[$pq['id']] ?? null);
                    }
                }

                $aaStmt = $this->pdo->prepare("SELECT question_id, page_number, annotation_data FROM student_answer_annotations WHERE submission_id = :submission_id");
                $aaStmt->execute(['submission_id' => $submission['id']]);
                foreach ($aaStmt->fetchAll() as $aaRow) {
                    $qId = (int) $aaRow['question_id'];
                    if (!isset($answerAnnotationsByQuestion[$qId])) {
                        $answerAnnotationsByQuestion[$qId] = [];
                    }
                    $answerAnnotationsByQuestion[$qId][(int) $aaRow['page_number']] = json_decode($aaRow['annotation_data'] ?? '[]', true) ?: [];
                }

                // Supplementary "additional files" gallery (independent of the single primary
                // attachment already included per-row in $existingAnswers above).
                $afStmt = $this->pdo->prepare(
                    "SELECT id, question_id, file_path, original_name, file_type FROM assignment_answer_attachments
                     WHERE submission_id = :submission_id ORDER BY display_order ASC, id ASC"
                );
                $afStmt->execute(['submission_id' => $submission['id']]);
                foreach ($afStmt->fetchAll() as $afRow) {
                    $qId = (int) $afRow['question_id'];
                    if (!isset($answerAttachmentsByQuestion[$qId])) {
                        $answerAttachmentsByQuestion[$qId] = [];
                    }
                    $answerAttachmentsByQuestion[$qId][] = [
                        'id' => (int) $afRow['id'],
                        'path' => $afRow['file_path'],
                        'original_name' => $afRow['original_name'],
                        'file_type' => $afRow['file_type'],
                    ];
                }
            }

            // A timed assessment counts from when the student first started, not from each visit -
            // worked out by the database, whose clock started_at was written with
            $secondsUsed = null;
            if ($submission && ($submission['status'] ?? null) === 'in_progress' && !empty($submission['started_at']) && !empty($assignment['duration_minutes'])) {
                $t = $this->pdo->prepare('SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, started_at, NOW())) FROM assignment_submissions WHERE id = ?');
                $t->execute([$submission['id']]);
                $secondsUsed = (int) $t->fetchColumn();
            }

            // Support files the teacher attached (ICT: starter files, archives...) to download, and
            // whether Office files may be handed in
            $resources = [];
            try {
                // question_id: a file for that question only (shown with it), else for the whole assessment
                \eSpace\App\Controllers\Teacher\AssignmentResourceController::ensureQuestionColumn($this->pdo);
                $r = $this->pdo->prepare('SELECT id, question_id, file_path, original_name, file_size FROM assignment_resources WHERE assignment_id = ? ORDER BY id');
                $r->execute([$assignmentId]);
                $resources = $r->fetchAll();
            } catch (\PDOException $e) {
                // migration 154 not run yet
            }

            $this->success([
                'assignment' => $assignment,
                'deadline_passed' => $this->pastDeadline((int) $assignmentId),
                'questions' => $questions,
                'curriculum' => $this->getCurriculumStructure((int) $assignmentId, $assignment['assessment_category'], $assignment['construct_id'] ?? null),
                'submission_id' => $submissionId,
                'submission_status' => $submission['status'] ?? null,
                'seconds_used' => $secondsUsed,
                'resources' => $resources,
                'office_uploads' => \eSpace\App\Utils\FileKinds::assignmentIsIct($this->pdo, (int) $assignmentId),
                'answers' => $existingAnswers,
                'answer_annotations' => $answerAnnotationsByQuestion,
                'answer_attachments' => $answerAttachmentsByQuestion,
                'practical_files' => $practicalFilesByQuestion
            ]);
        } catch (\Exception $e) {
            $this->serverError('Failed to load assignment: ' . $e->getMessage());
        }
    }

    /**
     * Read-only curriculum context for the student's assessment view - null for any assignment
     * without an assessment_category (every assignment created before this feature). For LOA:
     * the single Topic's theme/competence plus the specific Learning Outcomes being assessed. For
     * AOI/EOC: the list of linked Topics (with theme_branch, so EOC can group by Theme -> Topic).
     * Questions already carry their own curriculum_topic_id/learning_outcome_id (see the `questions`
     * array above) - this is purely the human-readable structure to group them by.
     */
    private function getCurriculumStructure(int $assignmentId, ?string $category, $constructId = null): ?array
    {
        if ($category === null) {
            return null;
        }

        if ($category === 'LOA') {
            $stmt = $this->pdo->prepare(
                'SELECT ct.id, ct.theme_branch, ct.topic, ct.competence
                 FROM assignment_curriculum_topics act
                 INNER JOIN enote_curriculum_topics ct ON act.curriculum_topic_id = ct.id
                 WHERE act.assignment_id = :id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $assignmentId]);
            $topic = $stmt->fetch();

            $outcomesStmt = $this->pdo->prepare(
                'SELECT lo.id, lo.learning_outcome, lo.order_number
                 FROM assignment_learning_outcomes alo
                 INNER JOIN enote_learning_outcomes lo ON alo.learning_outcome_id = lo.id
                 WHERE alo.assignment_id = :id
                 ORDER BY lo.order_number ASC'
            );
            $outcomesStmt->execute(['id' => $assignmentId]);

            return [
                'category' => 'LOA',
                'topic' => $topic ?: null,
                'learning_outcomes' => $outcomesStmt->fetchAll()
            ];
        }

        $stmt = $this->pdo->prepare(
            'SELECT ct.id, ct.theme_branch, ct.topic
             FROM assignment_curriculum_topics act
             INNER JOIN enote_curriculum_topics ct ON act.curriculum_topic_id = ct.id
             WHERE act.assignment_id = :id
             ORDER BY ct.theme_branch ASC, ct.topic ASC'
        );
        $stmt->execute(['id' => $assignmentId]);

        $result = [
            'category' => $category,
            'topics' => $stmt->fetchAll()
        ];

        // EOC is assessed against the Construct's Assessment Objective as a whole (the builder
        // adds every question under one "Assessment Objective (AO#)" group) - the student view
        // groups by that instead of the raw Theme/Topic text.
        if ($category === 'EOC' && $constructId) {
            $constructStmt = $this->pdo->prepare('SELECT assessment_objective, name FROM constructs WHERE id = :id');
            $constructStmt->execute(['id' => (int) $constructId]);
            $construct = $constructStmt->fetch();
            if ($construct) {
                $result['assessment_objective'] = $construct['assessment_objective'];
                $result['construct_name'] = $construct['name'];
            }
        }

        return $result;
    }

    /** assignment_answers.answer_style (migration 154), added here the first time it is needed */
    private ?bool $answerStyleColumn = null;

    private function ensureAnswerStyle(): bool
    {
        if ($this->answerStyleColumn === null) {
            try {
                if (!\eSpace\App\Support\Schema::hasColumn($this->pdo, 'assignment_answers', 'answer_style')) {
                    $this->pdo->exec("ALTER TABLE assignment_answers ADD COLUMN IF NOT EXISTS answer_style VARCHAR(20) NULL DEFAULT NULL");
                    // the first time: answers no teacher has marked on yet move to the app's font
                    $this->pdo->exec(\eSpace\App\Support\AnswerStyle::UNMARKED_TO_PRINT_SQL);
                }
                $this->answerStyleColumn = true;
            } catch (\Throwable $e) {
                error_log('answer_style column unavailable: ' . $e->getMessage());
                $this->answerStyleColumn = false;
            }
        }
        return $this->answerStyleColumn;
    }

    /** Whether assignment_answers.parts_order exists yet (migration 101) */
    private ?bool $partsOrderColumn = null;

    private function hasPartsOrder(): bool
    {
        if ($this->partsOrderColumn === null) {
            try {
                $this->partsOrderColumn = \eSpace\App\Support\Schema::hasColumn($this->pdo, 'assignment_answers', 'parts_order');
            } catch (\Throwable $e) {
                $this->partsOrderColumn = false;
            }
        }
        return $this->partsOrderColumn;
    }

    /**
     * Submit or update assignment answers
     */
    public function submit()
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $data = $this->input();

        // Two routes share this handler:
        //  POST /assignments/{id}/submit           -> {id} is the assignment id, no submission yet
        //  PUT  /assignments/submissions/{submission_id} -> {submission_id} identifies an existing submission
        $routeSubmissionId = $this->routeParam('submission_id');
        $assignmentId = $this->routeParam('id');
        // before the transaction: adding a column commits whatever transaction is open
        $integrity = \eSpace\App\Utils\AnswerIntegrity::ensureSchema($this->pdo);

        try {
            $this->pdo->beginTransaction();

            if ($routeSubmissionId) {
                $ownerStmt = $this->pdo->prepare(
                    "SELECT assignment_id, status FROM assignment_submissions WHERE id = :submission_id AND student_id = :student_id"
                );
                $ownerStmt->execute(['submission_id' => $routeSubmissionId, 'student_id' => $studentId]);
                $owned = $ownerStmt->fetch();

                if (!$owned) {
                    $this->pdo->rollBack();
                    $this->notFound('Submission not found');
                    return;
                }

                // Once submitted, the attempt is locked until a teacher reopens it (status back to in_progress).
                if ($owned['status'] !== 'in_progress') {
                    $this->pdo->rollBack();
                    $this->error('This attempt has already been submitted and can no longer be edited', 403);
                    return;
                }

                $assignmentId = $owned['assignment_id'];
            }

            // Validate assignment access
            $checkSql = "SELECT * FROM assignments WHERE id = :assignment_id AND status = 'published' AND (open_at IS NULL OR open_at <= NOW())"
                . AssignmentRemoval::openOrSubmitted((string) (int) $studentId, 'assignments');
            $stmt = $this->pdo->prepare($checkSql);
            $stmt->execute(['assignment_id' => $assignmentId]);
            $assignment = $stmt->fetch();

            if (!$assignment) {
                $this->pdo->rollBack();
                $this->notFound('Assignment not found');
                return;
            }

            // Past the deadline nothing more is taken. The clock is the database's: deadlines are
            // written in its time, and PHP here runs in UTC, three hours behind it.
            if ($this->pastDeadline((int) $assignmentId)) {
                $this->pdo->rollBack();
                // A timed paper begun before the deadline is not left open for ever: what was
                // saved is handed in (and objectives marked), as when its time runs out
                if ((int) ($assignment['duration_minutes'] ?? 0) > 0) {
                    $open = $this->pdo->prepare("SELECT id FROM assignment_submissions WHERE assignment_id = ? AND student_id = ? AND status = 'in_progress' AND started_at IS NOT NULL LIMIT 1");
                    $open->execute([$assignmentId, $studentId]);
                    $openId = (int) $open->fetchColumn();
                    $handed = $openId ? \eSpace\App\Utils\TimedAttempt::handIn($this->pdo, $openId, (int) $assignmentId) : null;
                    if ($handed !== null) {
                        $this->success([
                            'id' => $openId,
                            'status' => $handed['auto_marked'] ? 'returned' : 'submitted',
                            'submission_timing' => 'on_time',
                            'auto_marked' => $handed['auto_marked'],
                            'time_up' => true
                        ], 'The deadline has passed - what you saved has been handed in');
                        return;
                    }
                }
                $this->deadlineRefused();
                return;
            }
            $now = new \DateTime((string) $this->pdo->query('SELECT NOW()')->fetchColumn());

            // Get or create submission. Look this up authoritatively by (assignment_id,
            // student_id) rather than trusting a client-supplied submission_id: the
            // canvas/PDF answer-annotation autosave can create this row independently
            // (before the client-side page state learns its id), and
            // assignment_submissions.unique_assignment_student means there is only ever
            // one row per student per assignment - so a stale client belief that no
            // submission exists yet must not lead to a duplicate INSERT.
            $status = ($data['status'] ?? '') === 'submitted' ? 'submitted' : 'in_progress';

            $existingStmt = $this->pdo->prepare(
                "SELECT id, attempt_number, status FROM assignment_submissions WHERE assignment_id = :assignment_id AND student_id = :student_id"
            );
            $existingStmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId]);
            $existingSubmission = $existingStmt->fetch();

            // The time limit is kept here, not just by the page's clock: after it, nothing more is
            // accepted and what was saved is handed in
            if ($existingSubmission && $existingSubmission['status'] === 'in_progress' && $this->attemptTimeIsUp((int) $existingSubmission['id'])) {
                $status = 'submitted';
                unset($data['answers']);
            }

            // Guard against resubmitting a locked attempt even via the "create" (POST) route,
            // e.g. if the client's local state is stale and still thinks no submission exists.
            if ($existingSubmission && !$routeSubmissionId && $existingSubmission['status'] !== 'in_progress') {
                $this->pdo->rollBack();
                $this->error('This attempt has already been submitted and can no longer be edited', 403);
                return;
            }

            $timeUp = $existingSubmission && $existingSubmission['status'] === 'in_progress' && $this->attemptTimeIsUp((int) $existingSubmission['id']);
            if ($timeUp) {
                $status = 'submitted';
                unset($data['answers']);
            }

            if ($existingSubmission) {
                $submissionId = $existingSubmission['id'];
                $attemptNumber = (int) $existingSubmission['attempt_number'];

                $updateSql = "UPDATE assignment_submissions
                              SET status = :status, updated_at = NOW()
                              WHERE id = :submission_id AND student_id = :student_id";
                $stmt = $this->pdo->prepare($updateSql);
                $stmt->execute([
                    'status' => $status,
                    'submission_id' => $submissionId,
                    'student_id' => $studentId
                ]);
            } else {
                $attemptNumber = 1;

                $insertSql = "INSERT INTO assignment_submissions
                              (assignment_id, student_id, attempt_number, started_at, status, created_at, updated_at)
                              VALUES (:assignment_id, :student_id, :attempt_number, NOW(), :status, NOW(), NOW())";
                $stmt = $this->pdo->prepare($insertSql);
                $stmt->execute([
                    'assignment_id' => $assignmentId,
                    'student_id' => $studentId,
                    'attempt_number' => $attemptNumber,
                    'status' => $status
                ]);
                $submissionId = $this->pdo->lastInsertId();
            }

            // Save answers. A free-response question offers typed text, a canvas drawing, AND an
            // uploaded PDF/image together (not mutually exclusive alternatives), so saving the
            // typed answer must only touch answer_text - it must NOT clobber answer_mode /
            // student_attachment_path that uploadAnswerAttachment() may have already set for this
            // same row via a separate request. UPSERT per question instead of the previous
            // blanket delete+reinsert, which unconditionally reset answer_mode to 'typed' and
            // dropped student_attachment_path/original_name, silently discarding an already-
            // uploaded PDF/image every time the student typed anything afterward.
            if (isset($data['answers']) && is_array($data['answers']) && count($data['answers']) > 0) {
                $existingStmt = $this->pdo->prepare(
                    "SELECT id FROM assignment_answers WHERE submission_id = :submission_id AND question_id = :question_id"
                );
                $updateStmt = $this->pdo->prepare(
                    "UPDATE assignment_answers SET answer_text = :answer_text, updated_at = NOW() WHERE id = :id"
                );
                $insertStmt = $this->pdo->prepare(
                    "INSERT INTO assignment_answers (submission_id, question_id, answer_text, answer_mode, created_at, updated_at)
                     VALUES (:submission_id, :question_id, :answer_text, 'typed', NOW(), NOW())"
                );

                $ownQuestions = $this->pdo->prepare('SELECT id FROM assignment_questions WHERE assignment_id = ? AND deleted_at IS NULL');
                $ownQuestions->execute([$assignmentId]);
                $ownQuestionIds = array_map('intval', $ownQuestions->fetchAll(\PDO::FETCH_COLUMN));

                foreach ($data['answers'] as $answer) {
                    $questionId = (int) ($answer['question_id'] ?? 0);
                    if (!in_array($questionId, $ownQuestionIds, true)) {
                        continue;
                    }
                    $existingStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
                    $existingAnswer = $existingStmt->fetch();

                    if (!array_key_exists('answer_text', $answer)) {
                        // Only the arranged order was sent (the answer is written/uploaded, not typed)
                    } elseif ($existingAnswer) {
                        $updateStmt->execute(['answer_text' => $answer['answer_text'], 'id' => $existingAnswer['id']]);
                    } else {
                        $insertStmt->execute([
                            'submission_id' => $submissionId,
                            'question_id' => $questionId,
                            'answer_text' => $answer['answer_text']
                        ]);
                    }

                    // The order the student arranged their answer's parts in (typed text, the page
                    // they wrote on, uploaded files) - only part keys are kept
                    // print or handwriting for the mark sheet - what every marker and viewer then sees
                    if (array_key_exists('answer_style', $answer) && $this->ensureAnswerStyle()) {
                        $style = str_starts_with((string) $answer['answer_style'], 'handwriting') ? \eSpace\App\Support\AnswerStyle::HANDWRITING : \eSpace\App\Support\AnswerStyle::PRINT;
                        $this->pdo->prepare("UPDATE assignment_answers SET answer_style = :style WHERE submission_id = :submission_id AND question_id = :question_id")
                            ->execute(['style' => $style, 'submission_id' => $submissionId, 'question_id' => $questionId]);
                    } elseif (array_key_exists('answer_text', $answer) && $this->ensureAnswerStyle()) {
                        // typed text saved without a choice: print, in the app's font
                        $this->pdo->prepare("UPDATE assignment_answers SET answer_style = 'print_wide' WHERE submission_id = :submission_id AND question_id = :question_id AND answer_style IS NULL")
                            ->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
                    }

                    // how the typed answer got there (typed, pasted, time spent) - running totals
                    // from the page; each count only goes up
                    if ($integrity && isset($answer['typing_stats']) && is_array($answer['typing_stats'])) {
                        $saved = $this->pdo->prepare('SELECT id, typing_stats FROM assignment_answers WHERE submission_id = ? AND question_id = ?');
                        $saved->execute([$submissionId, $questionId]);
                        if ($row = $saved->fetch()) {
                            $this->pdo->prepare('UPDATE assignment_answers SET typing_stats = ? WHERE id = ?')
                                ->execute([\eSpace\App\Utils\AnswerIntegrity::merge($row['typing_stats'] ?? null, $answer['typing_stats']), $row['id']]);
                        }
                    }

                    if (array_key_exists('parts_order', $answer) && $this->hasPartsOrder()) {
                        $order = is_array($answer['parts_order']) ? $answer['parts_order'] : [];
                        $order = array_values(array_filter(array_map('strval', $order), fn($k) => preg_match('/^(typed|primary|af-\d+)$/', $k)));
                        $this->pdo->prepare("UPDATE assignment_answers SET parts_order = :order WHERE submission_id = :submission_id AND question_id = :question_id")
                            ->execute(['order' => $order ? json_encode($order) : null, 'submission_id' => $submissionId, 'question_id' => $questionId]);
                    }
                }
            }

            // If submitting, update submission with submitted_at
            if ($status === 'submitted') {
                $submitSql = "UPDATE assignment_submissions 
                              SET submitted_at = NOW(), updated_at = NOW()
                              WHERE id = :submission_id";
                $stmt = $this->pdo->prepare($submitSql);
                $stmt->execute(['submission_id' => $submissionId]);
                // where it was handed in from, for the exam fairness checks (Utils\ExamFairness)
                if (\eSpace\App\Support\Schema::hasColumn($this->pdo, 'assignment_submissions', 'submitted_device')) {
                    $this->pdo->prepare("UPDATE assignment_submissions SET submitted_ip = ?, submitted_device = ? WHERE id = ?")
                        ->execute([$this->getClientIp(), \eSpace\App\Support\DeviceId::get(), $submissionId]);
                }
            }

            $this->pdo->commit();

            // Classify submission timing relative to the deadline for display (not persisted as
            // a separate column - submitted_at + due_date already fully determine it).
            $submissionTiming = null;
            if ($status === 'submitted') {
                $hoursBeforeDue = !empty($assignment['due_date'])
                    ? ((new \DateTime($assignment['due_date']))->getTimestamp() - $now->getTimestamp()) / 3600
                    : 0;
                if ($hoursBeforeDue >= 24) {
                    $submissionTiming = 'early';
                } else {
                    $submissionTiming = 'on_time';
                }
            }

            // Only objective questions: marked now, and the learner sees their mark straight away
            $autoMarked = null;
            if ($status === 'submitted') {
                try {
                    $autoMarked = \eSpace\App\Services\ObjectiveAutoMark::markAndRelease($this->pdo, (int) $submissionId, (int) $assignmentId);
                } catch (\Throwable $e) {
                    error_log('Objective auto-marking failed: ' . $e->getMessage());
                }
            }

            // Answering counts towards the student's learning streak
            \eSpace\App\Services\RewardService::recordLearningDay((int) $studentId);
            $this->success([
                'id' => $submissionId,
                'status' => $autoMarked ? 'returned' : $status,
                'attempt_number' => $attemptNumber,
                'submission_timing' => $submissionTiming,
                'auto_marked' => $autoMarked,
                'time_up' => $timeUp
            ], $timeUp ? 'Time is up - what you saved has been handed in' : ($autoMarked ? 'Marked - see your result' : 'Assignment saved successfully'));
        } catch (\Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('Assignment submit failed: ' . $e->getMessage());
            $this->serverError('Failed to save assignment: ' . $e->getMessage());
        }
    }

    /**
     * Load each top-level question for an assignment plus its canvas/pdf layers:
     * the teacher's authoring annotations (always read-only), the student's own
     * answer annotations for this submission, and - only when $includeMarking is
     * true (the result has been released) - the teacher's marking annotations
     * and awarded marks/feedback for that question.
     */
    private function loadQuestionsWithLayers(int $assignmentId, int $submissionId, bool $includeMarking): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM assignment_questions WHERE assignment_id = :assignment_id AND parent_question_id IS NULL AND deleted_at IS NULL ORDER BY display_order ASC"
        );
        $stmt->execute(['assignment_id' => $assignmentId]);
        $questions = $this->withoutGuides($stmt->fetchAll());

        foreach ($questions as &$question) {
            $question = $this->questionWithLayers($question, $submissionId, $includeMarking);
            // A scenario's answers are on its parts (a), (b)... - each part gets the same answer,
            // files, drawings and (once released) marks, or its script looks empty
            if (!empty($question['sub_questions'])) {
                $question['sub_questions'] = array_map(fn ($sub) => $this->questionWithLayers($sub, $submissionId, $includeMarking), $question['sub_questions']);
            }
        }
        unset($question);

        return $questions;
    }

    /** Questions as learners may have them: the teacher's marking guide never leaves the server */
    private function withoutGuides(array $questions): array
    {
        foreach ($questions as &$q) {
            unset($q['marking_guide']);
        }
        return $questions;
    }

    /** One question with this submission's answer and layers (see loadQuestionsWithLayers) */
    private function questionWithLayers(array $question, int $submissionId, bool $includeMarking): array
    {
        $questionId = (int) $question['id'];

        if (in_array($question['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'], true)) {
            $optStmt = $this->pdo->prepare("SELECT id, question_id, option_text, display_order FROM assignment_question_options WHERE question_id = :question_id ORDER BY display_order ASC");
            $optStmt->execute(['question_id' => $questionId]);
            $question['options'] = $optStmt->fetchAll();
        }

        if ($question['question_type'] === 'scenario') {
            $subStmt = $this->pdo->prepare("SELECT * FROM assignment_questions WHERE parent_question_id = :parent_id AND deleted_at IS NULL ORDER BY display_order ASC");
            $subStmt->execute(['parent_id' => $questionId]);
            $question['sub_questions'] = $this->withoutGuides($subStmt->fetchAll());
        }

        // Fetch this question's own answer row up front - exposed directly, and every
        // non-objective question also gets a drawing/annotation layer below regardless of
        // whether the student actually used it (every free-response question offers typed,
        // drawn, and PDF-upload input together, not as a locked single mode).
        $ansStmt = $this->pdo->prepare("SELECT * FROM assignment_answers WHERE submission_id = :submission_id AND question_id = :question_id");
        $ansStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
        $questionAnswer = $ansStmt->fetch();
        $question['answer'] = $questionAnswer ?: null;
        $question['practical_files'] = \eSpace\App\Utils\Practical::files($this->pdo, $submissionId, $question, $question['answer']);

        if (!in_array($question['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'], true)) {
            $qaStmt = $this->pdo->prepare("SELECT page_number, annotation_data FROM question_annotations WHERE question_id = :question_id ORDER BY page_number ASC");
            $qaStmt->execute(['question_id' => $questionId]);
            $questionPages = [];
            foreach ($qaStmt->fetchAll() as $row) {
                $questionPages[(int) $row['page_number']] = json_decode($row['annotation_data'] ?? '[]', true) ?: [];
            }
            $question['question_annotations'] = $questionPages;

            $saStmt = $this->pdo->prepare("SELECT page_number, annotation_data FROM student_answer_annotations WHERE submission_id = :submission_id AND question_id = :question_id ORDER BY page_number ASC");
            $saStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
            $answerPages = [];
            foreach ($saStmt->fetchAll() as $row) {
                $answerPages[(int) $row['page_number']] = json_decode($row['annotation_data'] ?? '[]', true) ?: [];
            }
            $question['answer_annotations'] = $answerPages;

            if ($includeMarking) {
                // attachment_id IS NULL scopes this to the primary evidence file only - each
                // supplementary file below gets its own marking_annotations, keyed separately,
                // matching Teacher\MarkingController::getSubmissionForMarking().
                $maStmt = $this->pdo->prepare("SELECT page_number, annotation_data FROM assignment_annotations WHERE submission_id = :submission_id AND question_id = :question_id AND attachment_id IS NULL ORDER BY page_number ASC");
                $maStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
                $markingPages = [];
                foreach ($maStmt->fetchAll() as $row) {
                    $markingPages[(int) $row['page_number']] = json_decode($row['annotation_data'] ?? '[]', true) ?: [];
                }
                $question['marking_annotations'] = $markingPages;
            }

            // Supplementary "additional files" - every extra file the student attached,
            // independent of the single primary attachment above, each with any marks the
            // teacher has made on it (view-only here, matching the rest of this page).
            $afStmt = $this->pdo->prepare(
                "SELECT id, file_path, original_name, file_type FROM assignment_answer_attachments
                 WHERE submission_id = :submission_id AND question_id = :question_id ORDER BY display_order ASC, id ASC"
            );
            $afStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
            $question['answer_attachments'] = array_map(function ($row) use ($includeMarking, $submissionId, $questionId) {
                $file = [
                    'id' => (int) $row['id'],
                    'path' => $row['file_path'],
                    'original_name' => $row['original_name'],
                    'file_type' => $row['file_type'],
                ];
                if ($includeMarking) {
                    $fileMaStmt = $this->pdo->prepare(
                        "SELECT page_number, annotation_data FROM assignment_annotations
                         WHERE submission_id = :submission_id AND question_id = :question_id AND attachment_id = :attachment_id
                         ORDER BY page_number ASC"
                    );
                    $fileMaStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId, 'attachment_id' => $row['id']]);
                    $filePages = [];
                    foreach ($fileMaStmt->fetchAll() as $faRow) {
                        $filePages[(int) $faRow['page_number']] = json_decode($faRow['annotation_data'] ?? '[]', true) ?: [];
                    }
                    $file['marking_annotations'] = $filePages;
                }
                return $file;
            }, $afStmt->fetchAll());
        }

        if ($includeMarking) {
            $qmStmt = $this->pdo->prepare("SELECT marks_awarded, feedback FROM question_marks WHERE submission_id = :submission_id AND question_id = :question_id");
            $qmStmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
            $question['question_mark'] = $qmStmt->fetch() ?: null;
        }

        return $question;
    }

    /**
     * Get student's submission for an assignment
     */
    public function getSubmission()
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $assignmentId = $this->routeParam('assignment_id');
        $submissionId = $this->routeParam('submission_id');

        try {
            $sql = "SELECT sub.*, a.title as assignment_title, a.total_marks
                    FROM assignment_submissions sub
                    INNER JOIN assignments a ON sub.assignment_id = a.id
                    WHERE sub.id = :submission_id
                    AND sub.student_id = :student_id
                    AND sub.assignment_id = :assignment_id";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'submission_id' => $submissionId,
                'student_id' => $studentId,
                'assignment_id' => $assignmentId
            ]);
            $submission = $stmt->fetch();

            if (!$submission) {
                $this->notFound('Submission not found');
                return;
            }

            // Get answers
            $answersSql = "SELECT ans.*, q.question_text, q.question_type, q.marks as max_marks
                           FROM assignment_answers ans
                           INNER JOIN assignment_questions q ON ans.question_id = q.id
                           WHERE ans.submission_id = :submission_id";

            $stmt = $this->pdo->prepare($answersSql);
            $stmt->execute(['submission_id' => $submissionId]);
            $answers = $stmt->fetchAll();

            $questions = $this->loadQuestionsWithLayers((int) $assignmentId, (int) $submissionId, false);

            $this->success([
                'submission' => $submission,
                'answers' => $answers,
                'questions' => $questions
            ]);
        } catch (\Exception $e) {
            $this->serverError('Failed to load submission: ' . $e->getMessage());
        }
    }

    /**
     * Get student's result for an assignment
     */
    public function getResult()
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $assignmentId = $this->routeParam('assignment_id');
        $submissionId = $this->routeParam('submission_id');

        try {
            $sql = "SELECT sub.*, a.title as assignment_title, a.total_marks, a.pass_mark,
                           a.due_date AS assignment_due_date, a.attempts_allowed, a.show_answers_after_submission,
                           (a.due_date IS NULL OR a.due_date <= NOW()) AS assignment_past_due,
                           (SELECT MAX(s2.attempt_number) FROM assignment_submissions s2
                             WHERE s2.assignment_id = a.id AND s2.student_id = sub.student_id AND s2.deleted_at IS NULL) AS attempts_used
                    FROM assignment_submissions sub
                    INNER JOIN assignments a ON sub.assignment_id = a.id
                    WHERE sub.id = :submission_id
                    AND sub.student_id = :student_id
                    AND sub.assignment_id = :assignment_id
                    AND sub.released_at IS NOT NULL";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'submission_id' => $submissionId,
                'student_id' => $studentId,
                'assignment_id' => $assignmentId
            ]);
            $submission = $stmt->fetch();

            if (!$submission) {
                $this->notFound('Result not found or not yet released');
                return;
            }

            // Get answers with marks and feedback
            $answersSql = "SELECT ans.*, q.question_text, q.question_type, q.marks as max_marks
                           FROM assignment_answers ans
                           INNER JOIN assignment_questions q ON ans.question_id = q.id
                           WHERE ans.submission_id = :submission_id";

            $stmt = $this->pdo->prepare($answersSql);
            $stmt->execute(['submission_id' => $submissionId]);
            $answers = $stmt->fetchAll();

            $questions = $this->loadQuestionsWithLayers((int) $assignmentId, (int) $submissionId, true);

            // The correct answer to each multiple-choice / true-false question, as soon as this learner has
            // handed in their last try (with a try left, it waits, so it cannot be copied into the next).
            $attemptsLeft = (int) ($submission['attempts_allowed'] ?? 1) > (int) ($submission['attempts_used'] ?? 1);
            $revealAnswers = !$attemptsLeft;
            if ($revealAnswers) {
                $correctStmt = $this->pdo->prepare('SELECT id FROM assignment_question_options WHERE question_id = :qid AND is_correct = 1 ORDER BY display_order ASC');
                foreach ($questions as &$question) {
                    if (in_array($question['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'], true)) {
                        $correctStmt->execute(['qid' => $question['id']]);
                        $question['correct_option_ids'] = array_map('intval', $correctStmt->fetchAll(\PDO::FETCH_COLUMN));
                    }
                }
                unset($question);
            }
            $answersReveal = [
                'shown' => $revealAnswers,
                'after' => $revealAnswers || $attemptsLeft ? null : $submission['assignment_due_date'],
                'attempts_left' => $attemptsLeft,
            ];
            unset($submission['attempts_allowed'], $submission['attempts_used'], $submission['assignment_past_due'], $submission['assignment_due_date'], $submission['show_answers_after_submission']);

            $summary = Grading::computeSummary(
                (float) ($submission['total_score'] ?? 0),
                (float) ($submission['total_marks'] ?? 0)
            );

            // the school's name and crest, for the result's certificate header
            $school = null;
            try {
                $school = $this->pdo->query('SELECT school_name AS name, logo_path AS logo FROM school_settings ORDER BY id LIMIT 1')->fetch(\PDO::FETCH_ASSOC) ?: null;
            } catch (\PDOException $e) {
                // no settings table on this database
            }

            $this->success([
                'submission' => $submission,
                'answers' => $answers,
                'questions' => $questions,
                'summary' => $summary,
                'school' => $school,
                'answers_reveal' => $answersReveal
            ]);
        } catch (\Exception $e) {
            $this->serverError('Failed to load result: ' . $e->getMessage());
        }
    }

    /**
     * Autosave the student's own drawing/writing layer for one page of a canvas/pdf_annotation question.
     * Creates the in-progress submission on first save, same as submit() does for text answers.
     * POST /student/assignments/questions/{questionId}/answer-annotations
     */
    public function saveAnswerAnnotations(): void
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $questionId = (int) $this->routeParam('questionId');
        $data = $this->input();
        $assignmentId = (int) ($data['assignment_id'] ?? 0);
        $pageNumber = (int) ($data['page_number'] ?? 1);
        $annotationData = is_array($data['annotation_data'] ?? null) ? $data['annotation_data'] : [];

        try {
            $this->pdo->beginTransaction();

            // Verify the assignment is published and the student is enrolled in its class
            $stmt = $this->pdo->prepare(
                "SELECT id FROM assignments a WHERE a.id = :assignment_id AND a.status = 'published'" . AssignmentRemoval::openOrSubmitted((string) (int) $studentId) . "
                 AND EXISTS (
                     SELECT 1 FROM student_department_enrollments sde
                     LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                     WHERE sde.student_id = :student_id
                       AND " . $this->assignmentClassScopeSql() . "
                       AND sde.department_id = (SELECT department_id FROM subjects WHERE id = a.subject_id)
                       AND sde.deleted_at IS NULL
                       AND " . \eSpace\App\Support\StudentAccess::keptEnrollmentSql() . "
                       AND COALESCE(a.published_at, a.created_at) BETWEEN LEAST(sde.start_date, COALESCE((SELECT ay_w.start_date FROM academic_years ay_w WHERE ay_w.name = sde.academic_year AND ay_w.deleted_at IS NULL LIMIT 1), sde.start_date)) AND COALESCE(sde.end_date, NOW())
                 )
                 AND NOT EXISTS (
                     SELECT 1 FROM student_teacher_enrollments ste
                     WHERE ste.student_id = :student_id_te
                       AND ste.teacher_id = a.teacher_id
                       AND ste.department_id = (SELECT department_id FROM subjects WHERE id = a.subject_id)
                       AND ste.status = 'withdrawn'
                 )"
            );
            $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId, 'student_id_te' => $studentId]);
            if (!$stmt->fetch()) {
                $this->pdo->rollBack();
                $this->notFound('Assignment not found or access denied');
                return;
            }

            // Verify the question actually belongs to this assignment
            $stmt = $this->pdo->prepare("SELECT id, response_type FROM assignment_questions WHERE id = :question_id AND assignment_id = :assignment_id AND deleted_at IS NULL");
            $stmt->execute(['question_id' => $questionId, 'assignment_id' => $assignmentId]);
            $question = $stmt->fetch();
            if (!$question) {
                $this->pdo->rollBack();
                $this->notFound('Question not found');
                return;
            }

            if ($this->pastDeadline($assignmentId)) {
                $this->pdo->rollBack();
                $this->deadlineRefused();
                return;
            }

            // Get or create the in-progress submission
            $stmt = $this->pdo->prepare(
                "SELECT id, status FROM assignment_submissions WHERE assignment_id = :assignment_id AND student_id = :student_id ORDER BY attempt_number DESC LIMIT 1"
            );
            $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId]);
            $submission = $stmt->fetch();

            if ($submission && ($submission['status'] !== 'in_progress' || $this->attemptTimeIsUp((int) $submission['id']))) {
                $this->pdo->rollBack();
                $this->error('This attempt is no longer editable', 403);
                return;
            }

            $closed = $this->attemptClosedMessage($assignmentId, $submission ? (int) $submission['id'] : null);
            if ($closed !== null) {
                $this->pdo->rollBack();
                $this->error($closed, 403);
                return;
            }

            if ($submission) {
                $submissionId = $submission['id'];
            } else {
                $stmt = $this->pdo->prepare(
                    "SELECT COALESCE(MAX(attempt_number), 0) + 1 as next_attempt FROM assignment_submissions WHERE assignment_id = :assignment_id AND student_id = :student_id"
                );
                $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId]);
                $attemptNumber = $stmt->fetch()['next_attempt'];

                $stmt = $this->pdo->prepare(
                    "INSERT INTO assignment_submissions (assignment_id, student_id, attempt_number, started_at, status, created_at, updated_at)
                     VALUES (:assignment_id, :student_id, :attempt_number, NOW(), 'in_progress', NOW(), NOW())"
                );
                $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId, 'attempt_number' => $attemptNumber]);
                $submissionId = $this->pdo->lastInsertId();
            }

            // Upsert this page's annotation layer
            $stmt = $this->pdo->prepare(
                "SELECT id FROM student_answer_annotations WHERE submission_id = :submission_id AND question_id = :question_id AND page_number = :page_number"
            );
            $stmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId, 'page_number' => $pageNumber]);
            $existing = $stmt->fetch();

            if ($existing) {
                $stmt = $this->pdo->prepare("UPDATE student_answer_annotations SET annotation_data = :data, updated_at = NOW() WHERE id = :id");
                $stmt->execute(['data' => json_encode($annotationData), 'id' => $existing['id']]);
            } else {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO student_answer_annotations (submission_id, question_id, student_id, page_number, annotation_data, created_at, updated_at)
                     VALUES (:submission_id, :question_id, :student_id, :page_number, :data, NOW(), NOW())"
                );
                $stmt->execute([
                    'submission_id' => $submissionId,
                    'question_id' => $questionId,
                    'student_id' => $studentId,
                    'page_number' => $pageNumber,
                    'data' => json_encode($annotationData),
                ]);
            }

            // For a student-chosen mode (question isn't teacher-locked to canvas/pdf_annotation),
            // record 'canvas' as the answer_mode so the teacher-marking view knows to render this
            // question via the canvas even if the student never typed anything for it. Only do
            // this when there's no existing pdf_upload attachment for the question - annotating
            // on top of an uploaded PDF should not overwrite that mode back to 'canvas'.
            if (!in_array($question['response_type'] ?? 'text', ['canvas', 'pdf_annotation'], true)) {
                $stmt = $this->pdo->prepare("SELECT id, student_attachment_path FROM assignment_answers WHERE submission_id = :submission_id AND question_id = :question_id");
                $stmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
                $existingAnswer = $stmt->fetch();

                if (!$existingAnswer) {
                    $stmt = $this->pdo->prepare(
                        "INSERT INTO assignment_answers (submission_id, question_id, answer_mode, created_at, updated_at)
                         VALUES (:submission_id, :question_id, 'canvas', NOW(), NOW())"
                    );
                    $stmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);
                } elseif (empty($existingAnswer['student_attachment_path'])) {
                    $stmt = $this->pdo->prepare("UPDATE assignment_answers SET answer_mode = 'canvas', updated_at = NOW() WHERE id = :id");
                    $stmt->execute(['id' => $existingAnswer['id']]);
                }
            }

            $this->pdo->commit();

            $this->success(['submission_id' => (int) $submissionId], 'Annotations saved successfully');
        } catch (\Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->serverError('Failed to save answer annotations: ' . $e->getMessage());
        }
    }

    /**
     * Reload the student's own saved annotations for a question (e.g. after a refresh).
     * GET /student/assignments/questions/{questionId}/answer-annotations/{submissionId}
     */
    public function getAnswerAnnotations(): void
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $questionId = (int) $this->routeParam('questionId');
        $submissionId = (int) $this->routeParam('submissionId');

        try {
            $stmt = $this->pdo->prepare("SELECT id FROM assignment_submissions WHERE id = :submission_id AND student_id = :student_id");
            $stmt->execute(['submission_id' => $submissionId, 'student_id' => $studentId]);
            if (!$stmt->fetch()) {
                $this->forbidden('You do not have access to this submission');
                return;
            }

            $stmt = $this->pdo->prepare(
                "SELECT page_number, annotation_data FROM student_answer_annotations WHERE submission_id = :submission_id AND question_id = :question_id ORDER BY page_number ASC"
            );
            $stmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId]);

            $pages = [];
            foreach ($stmt->fetchAll() as $row) {
                $pages[(int) $row['page_number']] = json_decode($row['annotation_data'] ?? '[]', true) ?: [];
            }

            $this->success(['pages' => $pages]);
        } catch (\Exception $e) {
            $this->serverError('Failed to load answer annotations');
        }
    }


    /**
     * The learner's in-progress attempt at an assignment they can see, for an answer to one of its
     * questions - created on the first save. Must be called inside an open transaction; on failure
     * it sends the error, rolls back and returns null.
     */
    private function attemptTimeIsUp(int $submissionId): bool
    {
        // a minute and a half's grace: the page's own hand-in at time-up has to arrive
        $stmt = $this->pdo->prepare(
            'SELECT a.duration_minutes * 60 + ' . \eSpace\App\Utils\TimedAttempt::GRACE_SECONDS . ' < TIMESTAMPDIFF(SECOND, s.started_at, NOW())
             FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id
             WHERE s.id = ? AND a.duration_minutes > 0 AND s.started_at IS NOT NULL'
        );
        $stmt->execute([$submissionId]);
        return (bool) $stmt->fetchColumn();
    }

    /** Why no more work can be saved on this attempt (the deadline, or its time limit), or null */
    private function attemptClosedMessage(int $assignmentId, ?int $submissionId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT due_date IS NOT NULL AND due_date < NOW() AND NOT allow_late_submission FROM assignments WHERE id = ?');
        $stmt->execute([$assignmentId]);
        if ((bool) $stmt->fetchColumn() && \eSpace\App\Utils\AssignmentRedo::until($this->pdo, $assignmentId, (int) $this->getCurrentUserId()) === null) {
            return 'The deadline has passed and late work is not allowed.';
        }
        return $submissionId !== null && $this->attemptTimeIsUp($submissionId) ? 'Time is up for this assessment.' : null;
    }

    private function openSubmission(int $questionId, int $assignmentId, int $studentId): ?int
    {
        // Verify the assignment is published and the student is enrolled in its class
        $stmt = $this->pdo->prepare(
            "SELECT id FROM assignments a WHERE a.id = :assignment_id AND a.status = 'published'" . AssignmentRemoval::openOrSubmitted((string) (int) $studentId) . "
             AND EXISTS (
                 SELECT 1 FROM student_department_enrollments sde
                 LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                 WHERE sde.student_id = :student_id
                   AND " . $this->assignmentClassScopeSql() . "
                   AND sde.department_id = (SELECT department_id FROM subjects WHERE id = a.subject_id)
                   AND sde.deleted_at IS NULL
                   AND " . \eSpace\App\Support\StudentAccess::keptEnrollmentSql() . "
                   AND COALESCE(a.published_at, a.created_at) BETWEEN LEAST(sde.start_date, COALESCE((SELECT ay_w.start_date FROM academic_years ay_w WHERE ay_w.name = sde.academic_year AND ay_w.deleted_at IS NULL LIMIT 1), sde.start_date)) AND COALESCE(sde.end_date, NOW())
             )
             AND NOT EXISTS (
                 SELECT 1 FROM student_teacher_enrollments ste
                 WHERE ste.student_id = :student_id_te
                   AND ste.teacher_id = a.teacher_id
                   AND ste.department_id = (SELECT department_id FROM subjects WHERE id = a.subject_id)
                   AND ste.status = 'withdrawn'
             )"
        );
        $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId, 'student_id_te' => $studentId]);
        if (!$stmt->fetch()) {
            $this->pdo->rollBack();
            $this->notFound('Assignment not found or access denied');
            return null;
        }

        // Verify the question actually belongs to this assignment
        $stmt = $this->pdo->prepare("SELECT id FROM assignment_questions WHERE id = :question_id AND assignment_id = :assignment_id AND deleted_at IS NULL");
        $stmt->execute(['question_id' => $questionId, 'assignment_id' => $assignmentId]);
        if (!$stmt->fetch()) {
            $this->pdo->rollBack();
            $this->notFound('Question not found');
            return null;
        }

        if ($this->pastDeadline($assignmentId)) {
            $this->pdo->rollBack();
            $this->deadlineRefused();
            return null;
        }

        // Get or create the in-progress submission
        $stmt = $this->pdo->prepare(
            "SELECT id, status FROM assignment_submissions WHERE assignment_id = :assignment_id AND student_id = :student_id ORDER BY attempt_number DESC LIMIT 1"
        );
        $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId]);
        $submission = $stmt->fetch();

        if ($submission && ($submission['status'] !== 'in_progress' || $this->attemptTimeIsUp((int) $submission['id']))) {
            $this->pdo->rollBack();
            $this->error('This attempt is no longer editable', 403);
            return null;
        }

        $closed = $this->attemptClosedMessage($assignmentId, $submission ? (int) $submission['id'] : null);
        if ($closed !== null) {
            $this->pdo->rollBack();
            $this->error($closed, 403);
            return null;
        }

        if ($submission) {
            $submissionId = $submission['id'];
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT COALESCE(MAX(attempt_number), 0) + 1 as next_attempt FROM assignment_submissions WHERE assignment_id = :assignment_id AND student_id = :student_id"
            );
            $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId]);
            $attemptNumber = $stmt->fetch()['next_attempt'];

            $stmt = $this->pdo->prepare(
                "INSERT INTO assignment_submissions (assignment_id, student_id, attempt_number, started_at, status, created_at, updated_at)
                 VALUES (:assignment_id, :student_id, :attempt_number, NOW(), 'in_progress', NOW(), NOW())"
            );
            $stmt->execute(['assignment_id' => $assignmentId, 'student_id' => $studentId, 'attempt_number' => $attemptNumber]);
            $submissionId = $this->pdo->lastInsertId();
        }

        return (int) $submissionId;
    }

    /**
     * Save a learner's ICT practical (their document, workbook, slides or database, worked on in
     * Tusome). A learner may answer in any of the apps, one file per app (Utils/Practical); each is
     * saved again on every autosave until it, or the whole assessment, is handed in.
     * POST /student/assignments/questions/{questionId}/practical   multipart: file, assignment_id, app
     */
    public function savePractical(): void
    {
        $this->requireAuth();
        $this->requireRole('student');
        \eSpace\App\Utils\Practical::ensureSchema($this->pdo);

        $studentId = (int) $this->getCurrentUserId();
        $questionId = (int) $this->routeParam('questionId');
        $assignmentId = (int) $this->input('assignment_id', 0);

        $stmt = $this->pdo->prepare('SELECT practical_app FROM assignment_questions WHERE id = ? AND assignment_id = ? AND deleted_at IS NULL');
        $stmt->execute([$questionId, $assignmentId]);
        $main = \eSpace\App\Utils\Practical::app($stmt->fetchColumn());
        if (!$main) {
            $this->notFound('Practical not found');
            return;
        }
        // the teacher's app unless the learner chose another
        $app = \eSpace\App\Utils\Practical::app($this->input('app', $main));
        if (!$app) {
            $this->error('Unknown app', 400);
            return;
        }
        if (!isset($_FILES['file'])) {
            $this->error('No work was sent', 400);
            return;
        }

        try {
            $this->pdo->beginTransaction();
            $submissionId = $this->openSubmission($questionId, $assignmentId, $studentId);
            if ($submissionId === null) {
                return;
            }

            $stmt = $this->pdo->prepare('SELECT id, path, handed_in_at FROM assignment_practical_files WHERE submission_id = ? AND question_id = ? AND app = ? FOR UPDATE');
            $stmt->execute([$submissionId, $questionId, $app]);
            $fileRow = $stmt->fetch();
            if ($fileRow && $fileRow['handed_in_at']) {
                $this->pdo->rollBack();
                $this->error('This file is already handed in', 409);
                return;
            }

            $error = null;
            $path = \eSpace\App\Utils\Practical::store($_FILES['file'], $app, 'work_' . $questionId . '_' . $studentId, $error);
            if (!$path) {
                $this->pdo->rollBack();
                $this->error($error ?? 'The work could not be saved', 400);
                return;
            }
            $name = mb_substr(trim((string) $this->input('name', '')), 0, 200) ?: null;

            if ($fileRow) {
                $this->pdo->prepare('UPDATE assignment_practical_files SET path = ?, original_name = ?, updated_at = NOW() WHERE id = ?')
                    ->execute([$path, $name, $fileRow['id']]);
            } else {
                $this->pdo->prepare('INSERT INTO assignment_practical_files (submission_id, question_id, app, path, original_name, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())')
                    ->execute([$submissionId, $questionId, $app, $path, $name]);
            }

            // The answer row: what marks are given against, and (for the teacher's app) the file
            $stmt = $this->pdo->prepare('SELECT id, student_attachment_path FROM assignment_answers WHERE submission_id = ? AND question_id = ?');
            $stmt->execute([$submissionId, $questionId]);
            $existing = $stmt->fetch();
            if ($app === $main) {
                if ($existing) {
                    $this->pdo->prepare("UPDATE assignment_answers SET answer_mode = 'practical', student_attachment_path = ?, student_attachment_original_name = ?, updated_at = NOW() WHERE id = ?")
                        ->execute([$path, $name, $existing['id']]);
                } else {
                    $this->pdo->prepare("INSERT INTO assignment_answers (submission_id, question_id, answer_mode, student_attachment_path, student_attachment_original_name, created_at, updated_at)
                                         VALUES (?, ?, 'practical', ?, ?, NOW(), NOW())")
                        ->execute([$submissionId, $questionId, $path, $name]);
                }
            } elseif ($existing) {
                $this->pdo->prepare("UPDATE assignment_answers SET answer_mode = 'practical', updated_at = NOW() WHERE id = ?")->execute([$existing['id']]);
            } else {
                $this->pdo->prepare("INSERT INTO assignment_answers (submission_id, question_id, answer_mode, created_at, updated_at) VALUES (?, ?, 'practical', NOW(), NOW())")
                    ->execute([$submissionId, $questionId]);
            }
            $this->pdo->commit();

            // the previous save of this app is replaced by this one
            $previous = $fileRow['path'] ?? ($app === $main ? ($existing['student_attachment_path'] ?? null) : null);
            if ($previous && $previous !== $path) {
                \eSpace\App\Utils\Practical::discard($previous);
            }
            $this->success(['submission_id' => $submissionId, 'path' => $path, 'app' => $app], 'Saved');
        } catch (\Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->serverError('Could not save the work: ' . $e->getMessage());
        }
    }

    /**
     * Hand in one app's file of a practical on its own, before the rest of the assessment. It can
     * no longer be changed; the teacher marks it with the rest once the assessment is handed in.
     * POST /student/assignments/questions/{questionId}/practical/hand-in   assignment_id, app
     */
    public function handInPractical(): void
    {
        $this->requireAuth();
        $this->requireRole('student');
        \eSpace\App\Utils\Practical::ensureSchema($this->pdo);

        $studentId = (int) $this->getCurrentUserId();
        $questionId = (int) $this->routeParam('questionId');
        $assignmentId = (int) $this->input('assignment_id', 0);
        $app = \eSpace\App\Utils\Practical::app($this->input('app', ''));
        if (!$app) {
            $this->error('Unknown app', 400);
            return;
        }

        try {
            $this->pdo->beginTransaction();
            $submissionId = $this->openSubmission($questionId, $assignmentId, $studentId);
            if ($submissionId === null) {
                return;
            }
            $stmt = $this->pdo->prepare('UPDATE assignment_practical_files SET handed_in_at = NOW() WHERE submission_id = ? AND question_id = ? AND app = ? AND handed_in_at IS NULL');
            $stmt->execute([$submissionId, $questionId, $app]);
            if (!$stmt->rowCount()) {
                $this->pdo->rollBack();
                $this->error('There is no saved work in this app to hand in', 404);
                return;
            }
            $this->pdo->commit();
            $at = $this->pdo->prepare('SELECT handed_in_at FROM assignment_practical_files WHERE submission_id = ? AND question_id = ? AND app = ?');
            $at->execute([$submissionId, $questionId, $app]);
            $this->success(['app' => $app, 'handed_in_at' => $at->fetchColumn()], 'Handed in');
        } catch (\Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->serverError('Could not hand in the work: ' . $e->getMessage());
        }
    }

    /**
     * Shared validation, enrollment/submission lookup, and on-disk file save for a student's
     * free-response file upload - used by both the single "primary" upload slot
     * (uploadAnswerAttachment) and the multi-file "additional files" gallery
     * (uploadAnswerAttachmentFile). Must be called inside an already-open transaction; on any
     * failure this sends the error response itself, rolls back, and returns null so callers can
     * just `if (!$ctx) return;`. On success the transaction is left open for the caller to do its
     * own table-specific write (upsert vs insert) before committing.
     */
    private function prepareAnswerFileUpload(int $questionId, int $assignmentId, int $studentId, bool $allowDocuments = false): ?array
    {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->error('No file uploaded or upload error occurred', 400);
            return null;
        }

        $file = $_FILES['file'];
        $maxSize = 20 * 1024 * 1024; // 20MB

        if ($file['size'] > $maxSize) {
            $this->error('File exceeds maximum size of 20MB', 400);
            return null;
        }

        $mimeType = MimeType::detect($file['tmp_name'], $file['name'] ?? null);

        $imageExtensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $isPdf = $mimeType === 'application/pdf';
        $isImage = isset($imageExtensions[$mimeType]);

        // ICT: Word, PowerPoint, Excel, Publisher and Access files too, as extra answer files
        // ('document' - checked by name and content, see FileKinds)
        $documentExt = null;
        if (!$isPdf && !$isImage && $allowDocuments && \eSpace\App\Utils\FileKinds::assignmentIsIct($this->pdo, $assignmentId)) {
            $documentExt = \eSpace\App\Utils\FileKinds::check($file['tmp_name'], (string) ($file['name'] ?? ''), \eSpace\App\Utils\FileKinds::STUDENT_OFFICE);
        }

        if (!$isPdf && !$isImage && !$documentExt) {
            $this->error($allowDocuments && \eSpace\App\Utils\FileKinds::assignmentIsIct($this->pdo, $assignmentId)
                ? 'Only PDF, pictures, or Word, PowerPoint, Excel, Publisher and Access files can be handed in'
                : 'Only PDF, JPG, PNG, or WEBP files are allowed', 400);
            return null;
        }

        $submissionId = $this->openSubmission($questionId, $assignmentId, $studentId);
        if ($submissionId === null) {
            return null;
        }

        $uploadDir = __DIR__ . '/../../../public/uploads/assignment_submissions/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Never trust the original filename; generate a unique one from random bytes.
        $extension = $documentExt ?? ($isPdf ? 'pdf' : $imageExtensions[$mimeType]);
        $filename = 'answer_' . $questionId . '_' . $studentId . '_' . bin2hex(random_bytes(8)) . '_' . time() . '.' . $extension;
        $filepath = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            $this->pdo->rollBack();
            $this->serverError('Failed to save uploaded file');
            return null;
        }

        // Re-validate actual file content after the move (MIME sniffing can be spoofed pre-upload).
        if ($documentExt) {
            $isValid = \eSpace\App\Utils\FileKinds::check($filepath, 'x.' . $documentExt, [$documentExt]) !== null;
        } elseif ($isPdf) {
            $isValid = substr((string) file_get_contents($filepath, false, null, 0, 5), 0, 5) === '%PDF-';
        } else {
            $isValid = @getimagesize($filepath) !== false;
        }

        if (!$isValid) {
            unlink($filepath);
            $this->pdo->rollBack();
            $this->error('Uploaded file is not a valid ' . ($isPdf ? 'PDF' : 'image'), 400);
            return null;
        }

        return [
            'submission_id' => (int) $submissionId,
            'url' => '/uploads/assignment_submissions/' . $filename,
            'original_name' => basename((string) $file['name']),
            'is_pdf' => $isPdf,
            'kind' => $documentExt ? 'document' : ($isPdf ? 'pdf' : 'image'),
        ];
    }

    /**
     * Upload the student's own PDF or image as their answer to a free-response question, so
     * they can then write/draw on top of it via saveAnswerAnnotations(). Creates the in-progress
     * submission on first save, same as submit()/saveAnswerAnnotations() do.
     * POST /student/assignments/questions/{questionId}/upload-answer-pdf
     */
    public function uploadAnswerAttachment(): void
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $questionId = (int) $this->routeParam('questionId');
        $assignmentId = (int) $this->input('assignment_id', 0);

        try {
            $this->pdo->beginTransaction();

            $ctx = $this->prepareAnswerFileUpload($questionId, $assignmentId, $studentId);
            if (!$ctx) {
                return;
            }

            $answerMode = $ctx['is_pdf'] ? 'pdf_upload' : 'image_upload';

            $stmt = $this->pdo->prepare("SELECT id, student_attachment_path FROM assignment_answers WHERE submission_id = :submission_id AND question_id = :question_id");
            $stmt->execute(['submission_id' => $ctx['submission_id'], 'question_id' => $questionId]);
            $existingAnswer = $stmt->fetch();

            if ($existingAnswer) {
                $stmt = $this->pdo->prepare(
                    "UPDATE assignment_answers SET answer_mode = :answer_mode, student_attachment_path = :path, student_attachment_original_name = :name, updated_at = NOW() WHERE id = :id"
                );
                $stmt->execute(['answer_mode' => $answerMode, 'path' => $ctx['url'], 'name' => $ctx['original_name'], 'id' => $existingAnswer['id']]);

                // Replacing a previous upload for the same question - remove the old file.
                if (!empty($existingAnswer['student_attachment_path']) && $existingAnswer['student_attachment_path'] !== $ctx['url']) {
                    $oldPath = __DIR__ . '/../../../public' . $existingAnswer['student_attachment_path'];
                    if (is_file($oldPath)) {
                        unlink($oldPath);
                    }
                }
            } else {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO assignment_answers (submission_id, question_id, answer_mode, student_attachment_path, student_attachment_original_name, created_at, updated_at)
                     VALUES (:submission_id, :question_id, :answer_mode, :path, :name, NOW(), NOW())"
                );
                $stmt->execute(['submission_id' => $ctx['submission_id'], 'question_id' => $questionId, 'answer_mode' => $answerMode, 'path' => $ctx['url'], 'name' => $ctx['original_name']]);
            }

            $this->pdo->commit();

            $this->success([
                'submission_id' => $ctx['submission_id'],
                'path' => $ctx['url'],
                'original_name' => $ctx['original_name'],
                'kind' => $ctx['is_pdf'] ? 'pdf' : 'image',
            ], ($ctx['is_pdf'] ? 'PDF' : 'Image') . ' uploaded successfully');
        } catch (\Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->serverError('Failed to upload file: ' . $e->getMessage());
        }
    }

    /**
     * Add one supplementary file to a question's answer, independent of the single "primary"
     * upload slot above (never touches assignment_answers.student_attachment_path) - the student
     * can attach any number of these, e.g. several photos of handwritten work. One file per
     * request; the frontend loops a multi-select FileList, calling this once per file.
     * POST /student/assignments/questions/{questionId}/answer-attachments
     */
    public function uploadAnswerAttachmentFile(): void
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $questionId = (int) $this->routeParam('questionId');
        $assignmentId = (int) $this->input('assignment_id', 0);

        try {
            $this->pdo->beginTransaction();

            // extra answer files may also be Office documents on an ICT assessment
            $ctx = $this->prepareAnswerFileUpload($questionId, $assignmentId, $studentId, true);
            if (!$ctx) {
                return;
            }

            $stmt = $this->pdo->prepare(
                "INSERT INTO assignment_answer_attachments (submission_id, question_id, file_path, original_name, file_type, created_at)
                 VALUES (:submission_id, :question_id, :path, :name, :file_type, NOW())"
            );
            $stmt->execute([
                'submission_id' => $ctx['submission_id'],
                'question_id' => $questionId,
                'path' => $ctx['url'],
                'name' => $ctx['original_name'],
                'file_type' => $ctx['kind'],
            ]);
            $attachmentId = (int) $this->pdo->lastInsertId();

            $this->pdo->commit();

            $this->success([
                'id' => $attachmentId,
                'submission_id' => $ctx['submission_id'],
                'path' => $ctx['url'],
                'original_name' => $ctx['original_name'],
                'kind' => $ctx['kind'],
            ], 'File uploaded successfully');
        } catch (\Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->serverError('Failed to upload file: ' . $e->getMessage());
        }
    }

    /**
     * List a question's supplementary files for a submission - used to restore state after a
     * page reload (the main assignment-load response also inlines this per-question, this
     * endpoint exists as the direct read counterpart to uploadAnswerAttachmentFile).
     * GET /student/assignments/questions/{questionId}/answer-attachments/{submissionId}
     */
    public function listAnswerAttachments(): void
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $questionId = (int) $this->routeParam('questionId');
        $submissionId = (int) $this->routeParam('submissionId');

        try {
            $stmt = $this->pdo->prepare(
                "SELECT aa.id, aa.file_path, aa.original_name, aa.file_type
                 FROM assignment_answer_attachments aa
                 INNER JOIN assignment_submissions s ON s.id = aa.submission_id
                 WHERE aa.submission_id = :submission_id AND aa.question_id = :question_id AND s.student_id = :student_id
                 ORDER BY aa.display_order ASC, aa.id ASC"
            );
            $stmt->execute(['submission_id' => $submissionId, 'question_id' => $questionId, 'student_id' => $studentId]);

            $this->success(['files' => $stmt->fetchAll()]);
        } catch (\Exception $e) {
            $this->serverError('Failed to load files');
        }
    }

    /**
     * Remove one supplementary file. Verifies the attachment's submission belongs to the current
     * student and is still editable before deleting the DB row and the file on disk.
     * DELETE /student/assignments/questions/{questionId}/answer-attachments/{attachmentId}
     */
    public function deleteAnswerAttachment(): void
    {
        $this->requireAuth();
        $this->requireRole('student');

        $studentId = $this->getCurrentUserId();
        $attachmentId = (int) $this->routeParam('attachmentId');

        try {
            $stmt = $this->pdo->prepare(
                "SELECT aa.id, aa.file_path, s.id AS submission_id, s.assignment_id FROM assignment_answer_attachments aa
                 INNER JOIN assignment_submissions s ON s.id = aa.submission_id
                 WHERE aa.id = :id AND s.student_id = :student_id AND s.status = 'in_progress'"
            );
            $stmt->execute(['id' => $attachmentId, 'student_id' => $studentId]);
            $attachment = $stmt->fetch();

            if (!$attachment || $this->attemptTimeIsUp((int) $attachment['submission_id']) || $this->pastDeadline((int) $attachment['assignment_id'])) {
                $this->notFound('File not found or this attempt is no longer editable');
                return;
            }

            $stmt = $this->pdo->prepare("DELETE FROM assignment_answer_attachments WHERE id = :id");
            $stmt->execute(['id' => $attachmentId]);

            $filepath = __DIR__ . '/../../../public' . $attachment['file_path'];
            if (is_file($filepath)) {
                unlink($filepath);
            }

            $this->success([], 'File removed');
        } catch (\Exception $e) {
            $this->serverError('Failed to remove file');
        }
    }
}
