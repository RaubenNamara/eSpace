<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Utils\MimeType;
use eSpace\App\Controllers\Controller;
USE eSpace\Config\Database;
use eSpace\App\Services\ENoteAssessmentReach;
use eSpace\App\Services\NotificationService;
use eSpace\App\Services\AssignmentAccess;
use Exception;

/**
 * Teacher Assignment Controller
 * 
 * Handles assignment management for teachers including CRUD operations,
 * question management, and submission grading.
 */
class AssignmentController extends Controller
{
    private const OBJECTIVE_TYPES = ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'];

    // Every free-response question a teacher creates starts the student off with this document
    // pre-loaded in "Your Answer Space" (see FreeResponseAnswer.vue's autoCreateBlankCanvas()),
    // instead of a blank page - the teacher can still replace it per-question via the builder.
    private const DEFAULT_ANSWER_DOCUMENT_PATH = '/uploads/defaults/default_answer_sheet.pdf';
    private const DEFAULT_ANSWER_DOCUMENT_TYPE = 'pdf';

    /**
     * Get database instance
     */
    private function getDb()
    {
        return Database::getInstance();
    }

    /**
     * Get current teacher ID from session
     */
    private function getTeacherId(): ?int
    {
        if (($_SESSION['role'] ?? null) === 'hod') {
            return $_SESSION['teacher_id'] ?? null;
        }
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Verify teacher owns the assignment
     */
    private function verifyAssignmentOwnership(int $assignmentId, int $teacherId): bool
    {
        $db = $this->getDb();
        $stmt = $db->prepare("SELECT id FROM assignments WHERE id = :assignment_id AND teacher_id = :teacher_id AND deleted_at IS NULL");
        $stmt->execute(['assignment_id' => $assignmentId, 'teacher_id' => $teacherId]);
        return $stmt->fetch() !== false;
    }

    /**
     * A colleague's published assessment in this teacher's active department (its subject's
     * department). Only lets the teacher open the student preview - the Department list on the
     * Assessments page; every other route still needs ownership.
     */
    private function isDepartmentColleaguesPublished(int $assignmentId, int $teacherId): bool
    {
        $departmentId = (int) $this->getActiveDepartmentId();
        if (!$departmentId) return false;
        $stmt = $this->getDb()->prepare(
            "SELECT 1 FROM assignments a JOIN subjects s ON s.id = a.subject_id
             WHERE a.id = ? AND a.teacher_id <> ? AND a.status = 'published' AND a.deleted_at IS NULL AND s.department_id = ?"
        );
        $stmt->execute([$assignmentId, $teacherId, $departmentId]);
        return $stmt->fetch() !== false;
    }

    /** The assignment's current subject_id, for re-validating an enote_topic_id link in update() when subject_id itself isn't part of this same request. */
    private function getAssignmentSubjectId($db, int $assignmentId): ?int
    {
        $stmt = $db->prepare('SELECT subject_id FROM assignments WHERE id = :id');
        $stmt->execute(['id' => $assignmentId]);
        $subjectId = $stmt->fetchColumn();
        return $subjectId !== false && $subjectId !== null ? (int) $subjectId : null;
    }

    /** The assignment's current enote_topic_id, for re-validating an enote_page_id link in update() when enote_topic_id itself isn't part of this same request. */
    private function getAssignmentEnoteTopicId($db, int $assignmentId): ?int
    {
        $stmt = $db->prepare('SELECT enote_topic_id FROM assignments WHERE id = :id');
        $stmt->execute(['id' => $assignmentId]);
        $topicId = $stmt->fetchColumn();
        return $topicId !== false && $topicId !== null ? (int) $topicId : null;
    }

    /**
     * The file a practical opens with for every learner (a letter to format, data to chart...),
     * made in the same Tusome editor the learners use. An empty request (or DELETE) removes it.
     * POST   /teacher/assignments/questions/{questionId}/practical-starter   multipart: file
     * DELETE /teacher/assignments/questions/{questionId}/practical-starter
     */
    public function savePracticalStarter(): void
    {
        $this->requireAuth();
        $teacherId = (int) $this->getTeacherId();
        $questionId = (int) $this->routeParam('questionId');
        if (!$teacherId || !$this->verifyQuestionOwnership($questionId, $teacherId)) {
            $this->notFound('Question not found');
            return;
        }
        $db = $this->getDb();
        \eSpace\App\Utils\Practical::ensureSchema($db);
        $stmt = $db->prepare('SELECT practical_app, practical_starter_path FROM assignment_questions WHERE id = ?');
        $stmt->execute([$questionId]);
        $q = $stmt->fetch();
        $app = \eSpace\App\Utils\Practical::app($q['practical_app'] ?? null);
        if (!$app) {
            $this->error('This question is not a practical', 422);
            return;
        }

        $path = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'POST') !== 'DELETE' && isset($_FILES['file'])) {
            $error = null;
            $path = \eSpace\App\Utils\Practical::store($_FILES['file'], $app, 'starter_' . $questionId, $error);
            if (!$path) {
                $this->error($error ?? 'The starting file could not be saved', 400);
                return;
            }
        }
        $db->prepare('UPDATE assignment_questions SET practical_starter_path = ?, updated_at = NOW() WHERE id = ?')->execute([$path, $questionId]);
        // a copied assessment may still use the old file, so it is only removed when nothing does
        $old = $q['practical_starter_path'] ?? null;
        if ($old && $old !== $path) {
            $stmt = $db->prepare('SELECT COUNT(*) FROM assignment_questions WHERE practical_starter_path = ?');
            $stmt->execute([$old]);
            if (!(int) $stmt->fetchColumn()) {
                \eSpace\App\Utils\Practical::discard($old);
            }
        }
        $this->success(['practical_starter_path' => $path], $path ? 'Starting file saved' : 'Starting file removed');
    }

    /**
     * Verify teacher owns the assignment a question belongs to.
     * Returns the owning assignment_id, or null if not owned/not found.
     */
    private function verifyQuestionOwnership(int $questionId, int $teacherId): ?int
    {
        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT a.id AS assignment_id
             FROM assignment_questions q
             INNER JOIN assignments a ON q.assignment_id = a.id
             WHERE q.id = :question_id AND a.teacher_id = :teacher_id
             AND a.deleted_at IS NULL AND q.deleted_at IS NULL"
        );
        $stmt->execute(['question_id' => $questionId, 'teacher_id' => $teacherId]);
        $row = $stmt->fetch();
        return $row ? (int) $row['assignment_id'] : null;
    }

    /**
     * Validates the optional assessment_category value. Returns null for "not curriculum-aligned"
     * (every assignment created before this feature, and any teacher who opts out), the
     * upper-cased LOA/AOI/EOC string when valid, or false when the caller passed something else
     * (the route handler turns that into a validation error).
     * @return string|null|false
     */
    private function normalizeAssessmentCategory($rawValue)
    {
        if ($rawValue === null || $rawValue === '') {
            return null;
        }
        $value = strtoupper(trim((string) $rawValue));
        return in_array($value, ['LOA', 'AOI', 'EOC'], true) ? $value : false;
    }

    /**
     * A curriculum topic is only linkable to an assignment if it was authored for that
     * assignment's own subject - prevents a teacher from wiring in another department's
     * curriculum data by editing the request (subject_id itself is already re-validated against
     * the teacher's own department in create()/update(), so this check transitively keeps
     * curriculum linkage within that same boundary).
     */
    private function curriculumTopicMatchesSubject(int $curriculumTopicId, $subjectId): bool
    {
        if (empty($subjectId)) {
            return false;
        }
        $stmt = $this->getDb()->prepare(
            'SELECT id FROM enote_curriculum_topics WHERE id = :id AND subject_id = :subject_id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $curriculumTopicId, 'subject_id' => (int) $subjectId]);
        return (bool) $stmt->fetch();
    }

    /**
     * A Construct is only linkable to an assignment if it was authored for that assignment's own
     * subject - same boundary rule as curriculumTopicMatchesSubject().
     */
    private function constructBelongsToSubject(int $constructId, $subjectId): bool
    {
        if (empty($subjectId)) {
            return false;
        }
        $stmt = $this->getDb()->prepare(
            'SELECT id FROM constructs WHERE id = :id AND subject_id = :subject_id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $constructId, 'subject_id' => (int) $subjectId]);
        return (bool) $stmt->fetch();
    }

    /**
     * @param int[] $outcomeIds
     */
    private function learningOutcomesBelongToTopic(array $outcomeIds, int $curriculumTopicId): bool
    {
        if (empty($outcomeIds)) {
            return false;
        }
        $placeholders = implode(',', array_fill(0, count($outcomeIds), '?'));
        $stmt = $this->getDb()->prepare(
            "SELECT COUNT(*) AS c FROM enote_learning_outcomes WHERE id IN ({$placeholders}) AND curriculum_topic_id = ?"
        );
        $stmt->execute([...$outcomeIds, $curriculumTopicId]);
        return (int) $stmt->fetch()['c'] === count(array_unique($outcomeIds));
    }

    /**
     * Publish-time curriculum completeness check (never trust the frontend for this - see
     * publish()). Returns a field=>message map, empty when everything required is satisfied.
     * LOA needs >=1 selected Learning Outcome and every top-level question linked to one of them.
     * AOI/EOC need >=1 selected Topic and every selected Topic to have >=1 top-level question.
     */
    private function validateCurriculumCompleteness(int $assignmentId, string $category): array
    {
        $db = $this->getDb();
        $errors = [];

        if ($category === 'LOA') {
            $loCount = $db->prepare('SELECT COUNT(*) AS c FROM assignment_learning_outcomes WHERE assignment_id = :id');
            $loCount->execute(['id' => $assignmentId]);
            if ((int) $loCount->fetch()['c'] === 0) {
                $errors['learning_outcomes'] = 'Select at least one Learning Outcome to assess.';
                return $errors;
            }

            $qCount = $db->prepare(
                'SELECT COUNT(*) AS c FROM assignment_questions
                 WHERE assignment_id = :id AND parent_question_id IS NULL AND deleted_at IS NULL'
            );
            $qCount->execute(['id' => $assignmentId]);
            if ((int) $qCount->fetch()['c'] === 0) {
                $errors['questions'] = 'Add at least one question before publishing.';
                return $errors;
            }

            $unlinked = $db->prepare(
                'SELECT COUNT(*) AS c FROM assignment_questions
                 WHERE assignment_id = :id AND parent_question_id IS NULL AND deleted_at IS NULL
                   AND learning_outcome_id IS NULL'
            );
            $unlinked->execute(['id' => $assignmentId]);
            if ((int) $unlinked->fetch()['c'] > 0) {
                $errors['questions'] = 'Every question must be linked to one of the selected Learning Outcomes.';
            }
        } elseif ($category === 'AOI' || $category === 'EOC') {
            $topics = $db->prepare(
                'SELECT act.curriculum_topic_id, ct.topic AS topic_name,
                        (SELECT COUNT(*) FROM assignment_questions aq
                         WHERE aq.assignment_id = :sub_id AND aq.curriculum_topic_id = act.curriculum_topic_id
                           AND aq.parent_question_id IS NULL AND aq.deleted_at IS NULL) AS question_count
                 FROM assignment_curriculum_topics act
                 INNER JOIN enote_curriculum_topics ct ON act.curriculum_topic_id = ct.id
                 WHERE act.assignment_id = :id'
            );
            $topics->execute(['id' => $assignmentId, 'sub_id' => $assignmentId]);
            $rows = $topics->fetchAll();

            if (empty($rows)) {
                $errors['topics'] = 'Select at least one Topic.';
                return $errors;
            }

            if ($category === 'EOC') {
                // EOC is assessed against the Construct/Assessment Objective as a whole (the
                // builder shows one "Add Question" card, not one per topic) - just needs >=1
                // question across any of the construct's topics, not full per-topic coverage.
                $totalQuestions = array_sum(array_map(fn($row) => (int) $row['question_count'], $rows));
                if ($totalQuestions === 0) {
                    $errors['topics'] = 'Add at least one question before publishing.';
                }
            } else {
                $missing = [];
                foreach ($rows as $row) {
                    if ((int) $row['question_count'] === 0) {
                        $missing[] = $row['topic_name'];
                    }
                }
                if (!empty($missing)) {
                    $errors['topics'] = implode(' ', array_map(
                        fn($name) => "\"{$name}\" requires at least one question before this {$category} assessment can be published.",
                        $missing
                    ));
                }
            }
        }

        return $errors;
    }

    /**
     * Current curriculum linkage for an assignment - lets the builder reconstruct its
     * category/Topic/Learning-Outcome selection state when reopening a draft.
     * GET /teacher/assignments/{id}/curriculum
     */
    public function getCurriculum(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to view this assignment');
            return;
        }

        $db = $this->getDb();

        $topicsStmt = $db->prepare(
            'SELECT ct.id, ct.theme_branch, ct.topic, ct.class_id, ct.academic_year_id, ct.term_id
             FROM assignment_curriculum_topics act
             INNER JOIN enote_curriculum_topics ct ON act.curriculum_topic_id = ct.id
             WHERE act.assignment_id = :id
             ORDER BY ct.theme_branch ASC, ct.topic ASC'
        );
        $topicsStmt->execute(['id' => $assignmentId]);
        $topics = $topicsStmt->fetchAll();

        $outcomesStmt = $db->prepare(
            'SELECT alo.curriculum_topic_id, alo.learning_outcome_id, lo.learning_outcome, lo.order_number
             FROM assignment_learning_outcomes alo
             INNER JOIN enote_learning_outcomes lo ON alo.learning_outcome_id = lo.id
             WHERE alo.assignment_id = :id
             ORDER BY lo.order_number ASC'
        );
        $outcomesStmt->execute(['id' => $assignmentId]);
        $learningOutcomes = $outcomesStmt->fetchAll();

        $constructStmt = $db->prepare(
            'SELECT a.construct_id, c.name AS construct_name
             FROM assignments a
             LEFT JOIN constructs c ON c.id = a.construct_id
             WHERE a.id = :id'
        );
        $constructStmt->execute(['id' => $assignmentId]);
        $constructRow = $constructStmt->fetch();

        $this->success([
            'topics' => $topics,
            'learning_outcomes' => $learningOutcomes,
            'construct_id' => $constructRow ? ($constructRow['construct_id'] !== null ? (int) $constructRow['construct_id'] : null) : null,
            'construct_name' => $constructRow['construct_name'] ?? null
        ]);
    }

    /**
     * Replaces the assignment's curriculum linkage in one call (delete-then-reinsert, same
     * pattern as ENoteCurriculumController's learning-outcomes replace on edit). For LOA, expects
     * `curriculum_topic_id` (single) + `learning_outcome_ids[]`. For AOI/EOC, expects
     * `topic_ids[]`. Does not touch existing questions' own curriculum_topic_id/learning_outcome_id
     * - the teacher builder is responsible for re-pointing/removing those before unselecting a
     * Topic/Learning Outcome (see section 10 of the spec: never silently orphan question data).
     * PUT /teacher/assignments/{id}/curriculum
     */
    public function updateCurriculum(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to edit this assignment');
            return;
        }

        $data = $this->input();
        $db = $this->getDb();

        $assignmentStmt = $db->prepare('SELECT assessment_category, subject_id FROM assignments WHERE id = :id');
        $assignmentStmt->execute(['id' => $assignmentId]);
        $assignmentRow = $assignmentStmt->fetch();
        $category = $assignmentRow['assessment_category'] ?? null;
        $subjectId = $assignmentRow['subject_id'] ?? null;

        if ($category === null) {
            $this->validationError(['assessment_category' => 'Set an assessment category (LOA/AOI/EOC) before linking curriculum']);
            return;
        }

        try {
            Database::beginTransaction();

            $db->prepare('DELETE FROM assignment_learning_outcomes WHERE assignment_id = :id')->execute(['id' => $assignmentId]);
            $db->prepare('DELETE FROM assignment_curriculum_topics WHERE assignment_id = :id')->execute(['id' => $assignmentId]);

            if ($category === 'LOA') {
                $topicId = !empty($data['curriculum_topic_id']) ? (int) $data['curriculum_topic_id'] : null;
                $outcomeIds = is_array($data['learning_outcome_ids'] ?? null) ? array_map('intval', $data['learning_outcome_ids']) : [];

                if ($topicId === null || empty($outcomeIds)) {
                    Database::rollback();
                    $this->validationError(['learning_outcome_ids' => 'Select a Topic and at least one Learning Outcome']);
                    return;
                }

                // Never trust a curriculum_topic_id/learning_outcome_id straight from the client -
                // reject anything that doesn't actually belong to this assignment's own subject
                // (a teacher could otherwise link curriculum data from another department/subject
                // by editing the request).
                if (!$this->curriculumTopicMatchesSubject($topicId, $subjectId)) {
                    Database::rollback();
                    $this->validationError(['curriculum_topic_id' => 'That Topic does not belong to this assignment\'s Subject']);
                    return;
                }
                if (!$this->learningOutcomesBelongToTopic($outcomeIds, $topicId)) {
                    Database::rollback();
                    $this->validationError(['learning_outcome_ids' => 'One or more Learning Outcomes do not belong to the selected Topic']);
                    return;
                }

                $db->prepare(
                    'INSERT INTO assignment_curriculum_topics (assignment_id, curriculum_topic_id, created_at)
                     VALUES (:assignment_id, :topic_id, NOW())'
                )->execute(['assignment_id' => $assignmentId, 'topic_id' => $topicId]);

                $insertOutcome = $db->prepare(
                    'INSERT INTO assignment_learning_outcomes (assignment_id, curriculum_topic_id, learning_outcome_id, created_at)
                     VALUES (:assignment_id, :topic_id, :outcome_id, NOW())'
                );
                foreach ($outcomeIds as $outcomeId) {
                    $insertOutcome->execute([
                        'assignment_id' => $assignmentId,
                        'topic_id' => $topicId,
                        'outcome_id' => $outcomeId
                    ]);
                }
            } else {
                $topicIds = is_array($data['topic_ids'] ?? null) ? array_unique(array_map('intval', $data['topic_ids'])) : [];
                if (empty($topicIds)) {
                    Database::rollback();
                    $this->validationError(['topic_ids' => 'Select at least one Topic']);
                    return;
                }

                foreach ($topicIds as $topicId) {
                    if (!$this->curriculumTopicMatchesSubject($topicId, $subjectId)) {
                        Database::rollback();
                        $this->validationError(['topic_ids' => 'One or more Topics do not belong to this assignment\'s Subject']);
                        return;
                    }
                }

                $insertTopic = $db->prepare(
                    'INSERT INTO assignment_curriculum_topics (assignment_id, curriculum_topic_id, created_at)
                     VALUES (:assignment_id, :topic_id, NOW())'
                );
                foreach ($topicIds as $topicId) {
                    $insertTopic->execute(['assignment_id' => $assignmentId, 'topic_id' => $topicId]);
                }
            }

            // EOC records which admin-defined Construct it was built from - the teacher picks
            // exactly one. LOA/AOI (and an EOC payload sent with no construct_id) clear any stale
            // value, so switching an existing draft's category away from EOC never leaves a
            // dangling reference.
            $constructId = null;
            if ($category === 'EOC' && !empty($data['construct_id'])) {
                $constructId = (int) $data['construct_id'];
                if (!$this->constructBelongsToSubject($constructId, $subjectId)) {
                    Database::rollback();
                    $this->validationError(['construct_id' => 'That Construct does not belong to this assignment\'s Subject']);
                    return;
                }
            }
            $db->prepare('UPDATE assignments SET construct_id = :construct_id WHERE id = :id')
                ->execute(['construct_id' => $constructId, 'id' => $assignmentId]);

            Database::commit();
            $this->success([], 'Curriculum linkage updated successfully');
        } catch (Exception $e) {
            Database::rollback();
            error_log('Failed to update assignment curriculum: ' . $e->getMessage());
            $this->serverError('Failed to update curriculum linkage');
        }
    }

    /**
     * The extra class-streams (beyond the single class_id/class_group_name on `assignments`
     * itself) this assignment is also visible to - lets the builder's checkbox multi-select
     * reconstruct which streams were checked when reopening a draft.
     * GET /teacher/assignments/{id}/classes
     */
    public function getClasses(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to view this assignment');
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT ac.class_id, CONCAT(c.name, '-', c.stream_name) AS display_name
             FROM assignment_classes ac
             INNER JOIN classes c ON ac.class_id = c.id
             WHERE ac.assignment_id = :id
             ORDER BY c.level ASC, c.name ASC, c.stream_name ASC"
        );
        $stmt->execute(['id' => $assignmentId]);
        $this->success(['classes' => $stmt->fetchAll()]);
    }

    /**
     * Replaces the assignment's full "visible to" class-stream list (delete-then-reinsert, same
     * pattern as updateCurriculum()). This is additive to, not a replacement for, the existing
     * single class_id/class_group_name on `assignments` itself - create()/update() keep setting
     * those to the first checked stream for backward compatibility with any code that only reads
     * the single-value columns; this table is what actually drives visibility to every OTHER
     * checked stream (see Student\AssignmentController's visibility query).
     * PUT /teacher/assignments/{id}/classes
     */
    public function updateClasses(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to edit this assignment');
            return;
        }

        $data = $this->input();
        $classIds = is_array($data['class_ids'] ?? null) ? array_unique(array_map('intval', $data['class_ids'])) : [];

        if (empty($classIds)) {
            $this->validationError(['class_ids' => 'Select at least one class-stream']);
            return;
        }

        $db = $this->getDb();
        $departmentId = $this->departmentForSubject($this->getAssignmentSubjectId($db, $assignmentId));
        if (!$departmentId) {
            $this->error('Teacher must be assigned to a department', 403);
            return;
        }

        // Never trust class ids straight from the client - each must be a class-stream this
        // teacher's department actually has active students in (same rule create()/update() apply
        // to the single legacy class_id).
        foreach ($classIds as $classId) {
            if (!$this->classBelongsToDepartment($classId, $departmentId)) {
                $this->validationError(['class_ids' => 'One or more selected classes are not in your department']);
                return;
            }
        }

        try {
            Database::beginTransaction();

            $db->prepare('DELETE FROM assignment_classes WHERE assignment_id = :id')->execute(['id' => $assignmentId]);

            $insert = $db->prepare(
                'INSERT INTO assignment_classes (assignment_id, class_id, created_at) VALUES (:assignment_id, :class_id, NOW())'
            );
            foreach ($classIds as $classId) {
                $insert->execute(['assignment_id' => $assignmentId, 'class_id' => $classId]);
            }

            Database::commit();
            $this->success([], 'Visibility updated successfully');
        } catch (Exception $e) {
            Database::rollback();
            error_log('Failed to update assignment classes: ' . $e->getMessage());
            $this->serverError('Failed to update class visibility');
        }
    }

    /**
     * List all assignments for the current teacher
     * GET /teacher/assignments
     */
    public function index(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $db = $this->getDb();

        // ?scope=department: the published assessments of the other teachers in this teacher's
        // (active) department. View only: they can open the student preview (see preview()),
        // never edit, see the submissions or mark.
        if ($this->query('scope', '') === 'department') {
            $departmentId = (int) $this->getActiveDepartmentId();
            if (!$departmentId) {
                $this->success([]);
                return;
            }
            $stmt = $db->prepare(
                "SELECT a.id, a.title, a.status, a.type, a.category, a.assessment_category, a.total_marks,
                        a.class_group_name, a.open_at, a.due_date, a.deadline_at, a.published_at, a.created_at,
                        a.subject_id, s.name AS subject_name, c.name AS class_name, c.stream_name AS stream_name,
                        TRIM(CONCAT(COALESCE(t.first_name, ''), ' ', COALESCE(t.last_name, ''))) AS owner_name,
                        (SELECT COUNT(*) FROM assignment_questions q
                         WHERE q.assignment_id = a.id AND q.deleted_at IS NULL AND q.parent_question_id IS NULL) AS question_count
                 FROM assignments a
                 JOIN subjects s ON s.id = a.subject_id
                 LEFT JOIN classes c ON c.id = a.class_id
                 LEFT JOIN teachers t ON t.id = a.teacher_id
                 WHERE s.department_id = :department_id AND a.teacher_id <> :teacher_id
                   AND a.status = 'published' AND a.deleted_at IS NULL
                 ORDER BY COALESCE(a.published_at, a.created_at) DESC
                 LIMIT 500"
            );
            $stmt->execute(['department_id' => $departmentId, 'teacher_id' => $teacherId]);
            $this->success($stmt->fetchAll());
            return;
        }

        $sql = "SELECT a.*,
                s.name as subject_name,
                c.name as class_name,
                c.stream_name as stream_name,
                COUNT(DISTINCT q.id) as question_count,
                COUNT(DISTINCT CASE WHEN sub.status IN ('submitted','marking','graded','returned') THEN sub.id END) as submission_count,
                COUNT(DISTINCT CASE WHEN sub.status = 'submitted' THEN sub.id END) as pending_submission_count,
                -- Where the class has got: handed in, waiting to be marked (new or part-marked),
                -- marked, and the students it's aimed at (the subject's department, same class rule
                -- students see it by)
                COUNT(DISTINCT CASE WHEN sub.status IN ('submitted','marking','graded','returned') THEN sub.id END) as handed_in_count,
                COUNT(DISTINCT CASE WHEN sub.status IN ('submitted','marking') THEN sub.id END) as to_mark_count,
                COUNT(DISTINCT CASE WHEN sub.status IN ('in_progress','') THEN sub.id END) as started_count,
                COUNT(DISTINCT CASE WHEN sub.status IN ('graded','returned') THEN sub.id END) as marked_count,
                (SELECT COUNT(DISTINCT sde.student_id) FROM student_department_enrollments sde
                 LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                 WHERE sde.department_id = s.department_id AND sde.deleted_at IS NULL AND sde.status = 'active'
                   AND ((a.class_id IS NULL AND a.class_group_name IS NULL)
                        OR sde.class_id = a.class_id
                        OR (a.class_group_name IS NOT NULL AND sde_c.name = a.class_group_name)
                        OR EXISTS (SELECT 1 FROM assignment_classes ac WHERE ac.assignment_id = a.id AND ac.class_id = sde.class_id))) as audience
                FROM assignments a
                LEFT JOIN subjects s ON a.subject_id = s.id
                LEFT JOIN classes c ON a.class_id = c.id
                LEFT JOIN assignment_questions q ON a.id = q.assignment_id AND q.deleted_at IS NULL
                LEFT JOIN assignment_submissions sub ON a.id = sub.assignment_id AND sub.deleted_at IS NULL
                WHERE a.teacher_id = :teacher_id AND a.deleted_at IS NULL
                GROUP BY a.id
                ORDER BY a.created_at DESC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['teacher_id' => $teacherId]);
        $assignments = $stmt->fetchAll();

        $this->success($assignments);
    }

    /**
     * Get a single assignment with questions
     * GET /teacher/assignments/{id}
     */
    public function show(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to access this assignment');
            return;
        }

        $db = $this->getDb();
        
        // Get assignment details
        $sql = "SELECT a.*,
                s.name as subject_name,
                c.name as class_name,
                c.stream_name as stream_name,
                et.title as enote_topic_title
                FROM assignments a
                LEFT JOIN subjects s ON a.subject_id = s.id
                LEFT JOIN classes c ON a.class_id = c.id
                LEFT JOIN enote_topics et ON a.enote_topic_id = et.id
                WHERE a.id = :assignment_id AND a.deleted_at IS NULL";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['assignment_id' => $assignmentId]);
        $assignment = $stmt->fetch();

        if (!$assignment) {
            $this->notFound('Assignment not found');
            return;
        }

        // Get questions
        $sql = "SELECT q.*
                FROM assignment_questions q
                WHERE q.assignment_id = :assignment_id AND q.deleted_at IS NULL
                ORDER BY q.display_order ASC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['assignment_id' => $assignmentId]);
        $questions = $stmt->fetchAll();

        // Get options for each question
        foreach ($questions as &$question) {
            $optionSql = "SELECT o.id, o.option_text, o.is_correct, o.display_order
                          FROM assignment_question_options o
                          WHERE o.question_id = :question_id
                          ORDER BY o.display_order ASC";
            $optionStmt = $db->prepare($optionSql);
            $optionStmt->execute(['question_id' => $question['id']]);
            $question['options'] = $optionStmt->fetchAll();
        }
        unset($question);

        // A scenario's parts (a, b, c...) go inside it as sub_questions, the way the builder saves
        // them. Sent as questions of their own, reopening the scenario showed no parts, and saving
        // it then sent an empty list, which deleted every part.
        $byParent = [];
        $top = [];
        foreach ($questions as $q) {
            if ($q['parent_question_id'] !== null) {
                $byParent[(int) $q['parent_question_id']][] = $q;
            } else {
                $top[] = $q;
            }
        }
        foreach ($top as &$q) {
            if ($q['question_type'] === 'scenario' || isset($byParent[(int) $q['id']])) {
                $q['sub_questions'] = $byParent[(int) $q['id']] ?? [];
            }
        }
        unset($q);

        $assignment['questions'] = $top;

        $this->success($assignment);
    }

    /**
     * "Preview as Student" - returns the assignment in exactly the shape/gating the student
     * "take assignment" screen expects (no answers/correct-answer flags beyond what the student
     * view itself would show), so the teacher can see precisely what a student sees.
     * GET /teacher/assignments/{id}/preview
     */
    public function preview(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');

        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId) && !$this->isDepartmentColleaguesPublished($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to access this assignment');
            return;
        }

        $service = new \eSpace\App\Services\AssignmentPreviewService();
        $assignment = $service->getAssignmentMeta($assignmentId);

        if (!$assignment) {
            $this->notFound('Assignment not found');
            return;
        }

        $questions = $service->getQuestionsForPreview($assignmentId);
        $this->success($service->buildPreviewPayload($assignment, $questions));
    }

    /**
     * Create a new assignment
     * POST /teacher/assignments
     */
    public function create(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $data = $this->input();

        // The deadline is optional - none means it stays open until the teacher closes it
        $required = ['title', 'total_marks'];
        $errors = $this->validateRequired($required, $data);
        
        if (!empty($errors)) {
            $this->validationError($errors);
            return;
        }

        $db = $this->getDb();

        // Subject and class were previously trusted straight from client input with zero
        // verification, unlike every other content module - a teacher could set any subject_id
        // (any department) or class_id (any class) on their own assignment. Both are now
        // re-validated against the teacher's own departments (the chosen subject's, when they
        // teach several): "a teacher cannot target another department."
        $subjectId = (isset($data['subject_id']) && $data['subject_id'] !== '') ? (int) $data['subject_id'] : null;
        $departmentId = $this->departmentForSubject($subjectId);
        if (!$departmentId) {
            $this->error('Teacher must be assigned to a department to create assignments', 403);
            return;
        }

        if ($subjectId !== null) {
            $stmt = $db->prepare('SELECT id FROM subjects WHERE id = :subject_id AND department_id = :department_id');
            $stmt->execute(['subject_id' => $subjectId, 'department_id' => $departmentId]);
            if (!$stmt->fetch()) {
                $this->validationError(['subject_id' => 'Subject not found in your department']);
                return;
            }
        }

        $classTarget = $this->resolveClassTarget($data, $departmentId, false);
        if (!$classTarget['ok']) {
            $this->validationError(['class_id' => $classTarget['message']]);
            return;
        }

        // Optional link to the specific eNote topic this assignment assesses - lets the reader
        // offer a direct "Attempt Assessment" quick-link once a student finishes that topic.
        // Re-validated against this teacher's own topics (not just their department) since
        // enote_topics has no department-level sharing the way subjects/classes do, and against
        // the assignment's own subject so a Physics assignment can't get linked to a Math topic.
        $enoteTopicId = (isset($data['enote_topic_id']) && $data['enote_topic_id'] !== '') ? (int) $data['enote_topic_id'] : null;
        if ($enoteTopicId !== null) {
            // Native (non-emulated) prepared statements can't bind the same named placeholder
            // twice in one query - :subject_id appearing on both sides of the OR needs two
            // separate placeholders bound to the same value, not one reused.
            $stmt = $db->prepare('SELECT id FROM enote_topics WHERE id = :id AND teacher_id = :teacher_id AND deleted_at IS NULL AND (subject_id = :subject_id1 OR :subject_id2 IS NULL)');
            $stmt->execute(['id' => $enoteTopicId, 'teacher_id' => $teacherId, 'subject_id1' => $subjectId, 'subject_id2' => $subjectId]);
            if (!$stmt->fetch()) {
                $this->validationError(['enote_topic_id' => 'That eNote topic does not belong to you or this assignment\'s subject']);
                return;
            }
        }

        // Optional page-level link, one step more specific than enote_topic_id - a Learning
        // Outcome Assessment created from a single eNote page (ENoteBuilder.vue's per-page quick
        // create). Requires enote_topic_id to already be set and valid; the page must belong to
        // that same topic and to this teacher.
        $enotePageId = (isset($data['enote_page_id']) && $data['enote_page_id'] !== '') ? (int) $data['enote_page_id'] : null;
        if ($enotePageId !== null) {
            if ($enoteTopicId === null) {
                $this->validationError(['enote_page_id' => 'enote_topic_id is required when linking a page']);
                return;
            }
            $stmt = $db->prepare(
                'SELECT ep.id FROM enote_pages ep
                 INNER JOIN enote_topics et ON ep.topic_id = et.id
                 WHERE ep.id = :page_id AND et.id = :topic_id AND et.teacher_id = :teacher_id
                   AND ep.deleted_at IS NULL AND et.deleted_at IS NULL'
            );
            $stmt->execute(['page_id' => $enotePageId, 'topic_id' => $enoteTopicId, 'teacher_id' => $teacherId]);
            if (!$stmt->fetch()) {
                $this->validationError(['enote_page_id' => 'That page does not belong to the given eNote topic']);
                return;
            }
        }

        $assessmentCategory = $this->normalizeAssessmentCategory($data['assessment_category'] ?? null);
        if ($assessmentCategory === false) {
            $this->validationError(['assessment_category' => 'Must be one of LOA, AOI, or EOC']);
            return;
        }

        // before the transaction: adding a column commits whatever transaction is open
        $noPasteReady = \eSpace\App\Utils\AnswerIntegrity::ensureSchema($db);

        try {
            Database::beginTransaction();

            $sql = "INSERT INTO assignments (
                teacher_id, subject_id, class_id, class_group_name, enote_topic_id, enote_page_id, title, description, type,
                total_marks, due_date, instructions, attachments, rubric,
                category, assessment_category, weight, academic_year_id, term_id, open_at, deadline_at, duration_minutes, pass_mark,
                allow_late_submission, attempts_allowed, shuffle_questions, shuffle_options,
                show_marks_immediately, show_answers_after_submission, allow_save_resume, status,
                is_published, academic_year, created_at, updated_at
            ) VALUES (
                :teacher_id, :subject_id, :class_id, :class_group_name, :enote_topic_id, :enote_page_id, :title, :description, :type,
                :total_marks, :due_date, :instructions, :attachments, :rubric,
                :category, :assessment_category, :weight, :academic_year_id, :term_id, :open_at, :deadline_at, :duration_minutes, :pass_mark,
                :allow_late_submission, :attempts_allowed, :shuffle_questions, :shuffle_options,
                :show_marks_immediately, :show_answers_after_submission, :allow_save_resume, :status,
                :is_published, :academic_year, NOW(), NOW()
            )";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                'teacher_id' => $teacherId,
                'subject_id' => $subjectId,
                'class_id' => $classTarget['class_id'],
                'class_group_name' => $classTarget['class_group_name'],
                'enote_topic_id' => $enoteTopicId,
                'enote_page_id' => $enotePageId,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'] ?? 'mixed',
                'total_marks' => $data['total_marks'],
                'due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
                'instructions' => $data['instructions'] ?? null,
                'attachments' => $data['attachments'] ?? null,
                'rubric' => $data['rubric'] ?? null,
                'category' => $data['category'] ?? null,
                'assessment_category' => $assessmentCategory,
                'weight' => (isset($data['weight']) && $data['weight'] !== '') ? (float) $data['weight'] : null,
                'academic_year_id' => !empty($data['academic_year_id']) ? (int) $data['academic_year_id'] : null,
                'term_id' => !empty($data['term_id']) ? (int) $data['term_id'] : null,
                'open_at' => $data['open_at'] ?? null,
                'deadline_at' => !empty($data['deadline_at']) ? $data['deadline_at'] : (!empty($data['due_date']) ? $data['due_date'] : null),
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'pass_mark' => $data['pass_mark'] ?? null,
                'allow_late_submission' => $data['allow_late_submission'] ?? 1,
                'attempts_allowed' => $data['attempts_allowed'] ?? 1,
                'shuffle_questions' => $data['shuffle_questions'] ?? 0,
                'shuffle_options' => $data['shuffle_options'] ?? 0,
                'show_marks_immediately' => $data['show_marks_immediately'] ?? 0,
                'show_answers_after_submission' => $data['show_answers_after_submission'] ?? 0,
                'allow_save_resume' => $data['allow_save_resume'] ?? 1,
                'status' => $data['status'] ?? 'draft',
                'is_published' => $data['is_published'] ?? 0,
                'academic_year' => $data['academic_year'] ?? null
            ]);

            $assignmentId = Database::lastInsertId();

            // "No pasting": typed answer boxes refuse pastes
            if ($noPasteReady && !empty($data['no_paste'])) {
                $db->prepare('UPDATE assignments SET no_paste = 1 WHERE id = ?')->execute([$assignmentId]);
            }

            Database::commit();

            // An LOA/AOI set on a duplicated topic reaches every stream the topic's copies are in
            if ($enoteTopicId) {
                ENoteAssessmentReach::trySync($db, $enoteTopicId);
            }

            $this->success(['id' => $assignmentId], 'Assignment created successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Assignment creation failed: ' . $e->getMessage());
            error_log('Stack trace: ' . \eSpace\App\Support\SafeTrace::of($e));
            $this->serverError('Failed to create assignment: ' . $e->getMessage());
        }
    }

    /**
     * Update an existing assignment
     * PUT /teacher/assignments/{id}
     */
    public function update(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to edit this assignment');
            return;
        }

        $data = $this->input();

        $db = $this->getDb();
        // before the transaction: adding a column commits whatever transaction is open
        $noPasteReady = \eSpace\App\Utils\AnswerIntegrity::ensureSchema($db);
        if (array_key_exists('no_paste', $data)) {
            $data['no_paste'] = !empty($data['no_paste']) ? 1 : 0;
        }

        try {
            Database::beginTransaction();

            $updateFields = [];
            $params = ['assignment_id' => $assignmentId];

            $allowedFields = [
                'title', 'description', 'type', 'total_marks', 'due_date', 'instructions',
                'attachments', 'rubric', 'category', 'open_at', 'deadline_at', 'duration_minutes',
                'pass_mark', 'allow_late_submission', 'attempts_allowed', 'shuffle_questions',
                'shuffle_options', 'show_marks_immediately', 'show_answers_after_submission',
                'allow_save_resume', 'status', 'is_published', 'subject_id', 'academic_year',
                'academic_year_id', 'term_id', 'weight'
            ];
            if ($noPasteReady) {
                $allowedFields[] = 'no_paste';
            }

            if (array_key_exists('assessment_category', $data)) {
                $assessmentCategory = $this->normalizeAssessmentCategory($data['assessment_category']);
                if ($assessmentCategory === false) {
                    Database::rollback();
                    $this->validationError(['assessment_category' => 'Must be one of LOA, AOI, or EOC']);
                    return;
                }
                $updateFields[] = 'assessment_category = :assessment_category';
                $params['assessment_category'] = $assessmentCategory;
            }

            // subject_id/class_id/class_group_name are re-validated against the teacher's own
            // department before this generic loop even runs - see create()'s comment on why this
            // was previously trusted raw from the client.
            $departmentId = $this->departmentForSubject(
                isset($data['subject_id']) && $data['subject_id'] !== '' ? (int) $data['subject_id'] : $this->getAssignmentSubjectId($db, $assignmentId)
            );
            if (isset($data['subject_id']) && $data['subject_id'] !== '') {
                if (!$departmentId) {
                    $this->error('Teacher must be assigned to a department', 403);
                    Database::rollback();
                    return;
                }
                $stmt = $db->prepare('SELECT id FROM subjects WHERE id = :subject_id AND department_id = :department_id');
                $stmt->execute(['subject_id' => (int) $data['subject_id'], 'department_id' => $departmentId]);
                if (!$stmt->fetch()) {
                    Database::rollback();
                    $this->validationError(['subject_id' => 'Subject not found in your department']);
                    return;
                }
            } elseif (isset($data['subject_id'])) {
                $data['subject_id'] = null;
            }

            if (array_key_exists('class_id', $data) || array_key_exists('class_group_name', $data) || array_key_exists('scope', $data)) {
                if (!$departmentId) {
                    Database::rollback();
                    $this->error('Teacher must be assigned to a department', 403);
                    return;
                }
                $classTarget = $this->resolveClassTarget($data, $departmentId, false);
                if (!$classTarget['ok']) {
                    Database::rollback();
                    $this->validationError(['class_id' => $classTarget['message']]);
                    return;
                }
                $updateFields[] = 'class_id = :class_id';
                $params['class_id'] = $classTarget['class_id'];
                $updateFields[] = 'class_group_name = :class_group_name';
                $params['class_group_name'] = $classTarget['class_group_name'];
            }

            // Optional eNote topic link - same re-validation as create(), against the assignment's
            // own (possibly just-updated) subject. Empty string clears the link.
            if (array_key_exists('enote_topic_id', $data)) {
                $enoteTopicId = ($data['enote_topic_id'] !== '' && $data['enote_topic_id'] !== null) ? (int) $data['enote_topic_id'] : null;
                if ($enoteTopicId !== null) {
                    $effectiveSubjectId = isset($data['subject_id']) && $data['subject_id'] !== ''
                        ? (int) $data['subject_id']
                        : $this->getAssignmentSubjectId($db, $assignmentId);
                    // Same duplicate-named-placeholder pitfall as create() - see its comment.
                    $stmt = $db->prepare('SELECT id FROM enote_topics WHERE id = :id AND teacher_id = :teacher_id AND deleted_at IS NULL AND (subject_id = :subject_id1 OR :subject_id2 IS NULL)');
                    $stmt->execute(['id' => $enoteTopicId, 'teacher_id' => $teacherId, 'subject_id1' => $effectiveSubjectId, 'subject_id2' => $effectiveSubjectId]);
                    if (!$stmt->fetch()) {
                        Database::rollback();
                        $this->validationError(['enote_topic_id' => 'That eNote topic does not belong to you or this assignment\'s subject']);
                        return;
                    }
                }
                $updateFields[] = 'enote_topic_id = :enote_topic_id';
                $params['enote_topic_id'] = $enoteTopicId;
            }

            // Optional page-level link - same re-validation shape as create(). Requires an
            // effective enote_topic_id (either just set above, or already on the assignment).
            if (array_key_exists('enote_page_id', $data)) {
                $enotePageId = ($data['enote_page_id'] !== '' && $data['enote_page_id'] !== null) ? (int) $data['enote_page_id'] : null;
                if ($enotePageId !== null) {
                    $effectiveTopicId = array_key_exists('enote_topic_id', $data)
                        ? $params['enote_topic_id']
                        : $this->getAssignmentEnoteTopicId($db, $assignmentId);
                    if ($effectiveTopicId === null) {
                        Database::rollback();
                        $this->validationError(['enote_page_id' => 'enote_topic_id is required when linking a page']);
                        return;
                    }
                    $stmt = $db->prepare(
                        'SELECT ep.id FROM enote_pages ep
                         INNER JOIN enote_topics et ON ep.topic_id = et.id
                         WHERE ep.id = :page_id AND et.id = :topic_id AND et.teacher_id = :teacher_id
                           AND ep.deleted_at IS NULL AND et.deleted_at IS NULL'
                    );
                    $stmt->execute(['page_id' => $enotePageId, 'topic_id' => $effectiveTopicId, 'teacher_id' => $teacherId]);
                    if (!$stmt->fetch()) {
                        Database::rollback();
                        $this->validationError(['enote_page_id' => 'That page does not belong to the given eNote topic']);
                        return;
                    }
                }
                $updateFields[] = 'enote_page_id = :enote_page_id';
                $params['enote_page_id'] = $enotePageId;
            }

            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    // Convert empty strings to null for foreign key fields
                    if (in_array($field, ['subject_id', 'academic_year_id', 'term_id', 'weight'], true) && $data[$field] === '') {
                        $data[$field] = null;
                    }
                    // Numeric/date columns: '' means "not set". Booleans: PDO binds false as '',
                    // not 0 - both break MySQL strict mode.
                    // NOT NULL columns just keep their current value.
                    if ($data[$field] === '') {
                        if (in_array($field, ['total_marks', 'attempts_allowed'], true)) {
                            continue;
                        }
                        if (in_array($field, ['due_date', 'open_at', 'deadline_at', 'duration_minutes', 'pass_mark'], true)) {
                            $data[$field] = null;
                        }
                    }
                    if (is_bool($data[$field])) {
                        $data[$field] = (int) $data[$field];
                    }
                    $updateFields[] = "$field = :$field";
                    $params[$field] = $data[$field];
                }
            }
            // The builder sends only due_date; deadline_at follows it, so a changed or removed
            // deadline doesn't leave the old one behind for the screens that read deadline_at first
            if (array_key_exists('due_date', $params) && !array_key_exists('deadline_at', $params)) {
                $updateFields[] = "deadline_at = :deadline_at";
                $params['deadline_at'] = $params['due_date'];
            }

            if (!empty($updateFields)) {
                $updateFields[] = "updated_at = NOW()";
                $sql = "UPDATE assignments SET " . implode(', ', $updateFields) . " WHERE id = :assignment_id AND deleted_at IS NULL";
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
            }

            Database::commit();

            if (!empty($params['enote_topic_id'])) {
                ENoteAssessmentReach::trySync($db, (int) $params['enote_topic_id']);
            }

            $this->success([],'Assignment updated successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Assignment update failed: ' . $e->getMessage());
            $this->serverError('Failed to update assignment');
        }
    }

    /**
     * Delete an assignment (soft delete)
     * DELETE /teacher/assignments/{id}
     */
    public function delete(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to delete this assignment');
            return;
        }

        $db = $this->getDb();

        try {
            Database::beginTransaction();

            $sql = "UPDATE assignments SET deleted_at = NOW() WHERE id = :assignment_id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['assignment_id' => $assignmentId]);

            Database::commit();

            $this->success([],'Assignment deleted successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Assignment deletion failed: ' . $e->getMessage());
            $this->serverError('Failed to delete assignment');
        }
    }

    /**
     * Sanitize a raw `ids` array from the request body into a deduped list of positive ints.
     */
    private function sanitizeIds($rawIds): array
    {
        if (!is_array($rawIds)) {
            return [];
        }
        $ids = array_map('intval', $rawIds);
        $ids = array_filter($ids, fn($v) => $v > 0);
        return array_values(array_unique($ids));
    }

    /**
     * Re-verify ownership of every requested id (never trust the client's list wholesale) and
     * return only the ids that actually belong to this teacher and aren't already deleted.
     */
    private function filterOwnedAssignmentIds(array $ids, int $teacherId): array
    {
        if (empty($ids)) {
            return [];
        }
        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT id FROM assignments WHERE id IN ($placeholders) AND teacher_id = ? AND deleted_at IS NULL");
        $stmt->execute([...$ids, $teacherId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'id'));
    }

    /**
     * Bulk soft delete across selected assignments. Unlike publish(), delete has no curriculum-
     * completeness or transactional side effects to replicate per-row here, so this just extends
     * the same ownership-checked soft delete the single-item delete() does across many ids.
     * POST /teacher/assignments/bulk-delete
     */
    public function bulkDelete(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $data = $this->input();
        $ids = $this->filterOwnedAssignmentIds($this->sanitizeIds($data['ids'] ?? []), $teacherId);
        if (empty($ids)) {
            $this->validationError(['ids' => 'No valid assignments selected']);
            return;
        }

        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        try {
            $stmt = $db->prepare("UPDATE assignments SET deleted_at = NOW() WHERE id IN ($placeholders)");
            $stmt->execute($ids);

            $this->success(['deleted' => count($ids)], count($ids) . ' assignment(s) deleted');
        } catch (\PDOException $e) {
            error_log('Failed to bulk delete assignments: ' . $e->getMessage());
            $this->error('Failed to delete assignments', 500);
        }
    }

    /**
     * CSV export of selected assignments (or, with no ids, every assignment owned by this teacher).
     * POST /teacher/assignments/bulk-export
     */
    public function bulkExport(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $data = $this->input();
        $ids = $this->sanitizeIds($data['ids'] ?? []);

        $db = $this->getDb();
        $where = ['a.teacher_id = ?', 'a.deleted_at IS NULL'];
        $params = [$teacherId];

        if (!empty($ids)) {
            $where[] = 'a.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        $sql = "SELECT a.title, a.status, a.category, a.due_date, a.total_marks,
                       s.name as subject_name, c.name as class_name, c.stream_name,
                       COUNT(DISTINCT CASE WHEN sub.status IN ('submitted','marking','graded','returned') THEN sub.id END) as submission_count
                FROM assignments a
                LEFT JOIN subjects s ON a.subject_id = s.id
                LEFT JOIN classes c ON a.class_id = c.id
                LEFT JOIN assignment_submissions sub ON a.id = sub.assignment_id AND sub.deleted_at IS NULL
                WHERE " . implode(' AND ', $where) . "
                GROUP BY a.id
                ORDER BY a.created_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['class'] = trim(($row['class_name'] ?? '') . ($row['stream_name'] ? ' - ' . $row['stream_name'] : ''));
        }

        $this->downloadCsv('assignments.csv', [
            'Title' => 'title',
            'Type' => 'category',
            'Status' => 'status',
            'Subject' => 'subject_name',
            'Class' => 'class',
            'Due Date' => 'due_date',
            'Total Marks' => 'total_marks',
            'Submissions' => 'submission_count',
        ], $rows);
    }

    /**
     * Publish an assignment
     * POST /teacher/assignments/{id}/publish
     */
    public function publish(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to publish this assignment');
            return;
        }

        $result = $this->publishById($assignmentId);
        if (!empty($result['errors'])) {
            $this->validationError($result['errors'], 'This assessment cannot be published yet');
            return;
        }
        if (!empty($result['failed'])) {
            $this->serverError('Failed to publish assignment');
            return;
        }
        $this->success([], 'Assignment published successfully');
    }

    /**
     * Publish an assessment, whoever asks (its teacher, or an admin publishing a draft the teacher
     * left): the LOA/AOI/EOC curriculum must be complete, then it is published and every learner
     * it is for is told once. Sends no response itself. Returns ['errors' => [...]] when it can't
     * be published yet, ['failed' => true] on a database error, otherwise ['ok' => true].
     */
    public function publishById(int $assignmentId): array
    {
        $db = $this->getDb();

        $categoryStmt = $db->prepare('SELECT assessment_category FROM assignments WHERE id = :id');
        $categoryStmt->execute(['id' => $assignmentId]);
        $assessmentCategory = $categoryStmt->fetch()['assessment_category'] ?? null;

        if ($assessmentCategory !== null) {
            $curriculumErrors = $this->validateCurriculumCompleteness($assignmentId, $assessmentCategory);
            if (!empty($curriculumErrors)) {
                return ['errors' => $curriculumErrors];
            }
        }

        // every question (every part of one in parts) must carry its marks
        $markless = $db->prepare(
            "SELECT q.display_order, q.id,
                    (SELECT COUNT(*) FROM assignment_questions p WHERE p.parent_question_id = q.id AND p.deleted_at IS NULL) AS parts,
                    (SELECT COUNT(*) FROM assignment_questions p WHERE p.parent_question_id = q.id AND p.deleted_at IS NULL AND (p.marks IS NULL OR p.marks <= 0)) AS bad_parts,
                    q.marks
               FROM assignment_questions q
              WHERE q.assignment_id = :id AND q.parent_question_id IS NULL AND q.deleted_at IS NULL
              ORDER BY q.display_order, q.id"
        );
        $markless->execute(['id' => $assignmentId]);
        $noMarks = [];
        foreach ($markless->fetchAll(\PDO::FETCH_ASSOC) as $i => $row) {
            if ((int) $row['parts'] > 0 ? (int) $row['bad_parts'] > 0 : !((float) $row['marks'] > 0)) {
                $noMarks[] = 'Question ' . ($i + 1);
            }
        }
        if ($noMarks) {
            return ['errors' => ['marks' => 'Give the marks for every question and sub-question first. Missing: ' . implode(', ', $noMarks)]];
        }

        try {
            Database::beginTransaction();

            $sql = "UPDATE assignments SET status = 'published', is_published = 1, published_at = NOW(), updated_at = NOW() WHERE id = :assignment_id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['assignment_id' => $assignmentId]);

            Database::commit();

            $stmt = $db->prepare(
                'SELECT a.title, a.due_date, s.name AS subject_name
                 FROM assignments a LEFT JOIN subjects s ON a.subject_id = s.id
                 WHERE a.id = :id'
            );
            $stmt->execute(['id' => $assignmentId]);
            $assignment = $stmt->fetch();
            if ($assignment) {
                // Every learner it is for - its class, its stream group and its extra classes,
                // the same rule as their Assessments page (AssignmentAccess) - each told once, so
                // publishing again after a change does not tell them twice
                $told = $db->prepare(
                    "SELECT DISTINCT user_id FROM notifications
                     WHERE user_role = 'student' AND type = 'new_assessment'
                       AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.assignment_id')) = :id"
                );
                $told->execute(['id' => (string) $assignmentId]);
                $alreadyTold = array_flip(array_map('intval', array_column($told->fetchAll(), 'user_id')));

                $due = !empty($assignment['due_date']) ? ' Hand it in by ' . date('j M, g:i a', strtotime((string) $assignment['due_date'])) . '.' : '';
                $subject = $assignment['subject_name'] ? " in {$assignment['subject_name']}" : '';
                $notifications = new NotificationService();
                foreach (AssignmentAccess::studentIds($db, $assignmentId) as $studentId) {
                    if (isset($alreadyTold[$studentId])) {
                        continue;
                    }
                    $notifications->notify(
                        $studentId,
                        'student',
                        'new_assessment',
                        'New assessment',
                        "\"{$assignment['title']}\"{$subject} is waiting for you.{$due}",
                        ['assignment_id' => $assignmentId]
                    );
                }
            }

            return ['ok' => true];
        } catch (Exception $e) {
            Database::rollback();
            error_log('Assignment publish failed: ' . $e->getMessage());
            return ['failed' => true];
        }
    }

    /**
     * Duplicate an assignment
     * POST /teacher/assignments/{id}/duplicate
     */
    public function duplicate(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to duplicate this assignment');
            return;
        }

        $db = $this->getDb();

        try {
            Database::beginTransaction();

            // Get the original assignment
            $stmt = $db->prepare("SELECT * FROM assignments WHERE id = :assignment_id AND deleted_at IS NULL");
            $stmt->execute(['assignment_id' => $assignmentId]);
            $original = $stmt->fetch();

            if (!$original) {
                Database::rollback();
                $this->error('Assignment not found', 404);
                return;
            }

            // Where the copy goes: the class-streams the teacher picked (a whole class arrives as
            // every one of its streams). A stream that already has this assessment can't get it
            // again. Without a pick (older callers) the copy keeps the original's streams.
            $data = $this->input();
            $targetIds = is_array($data['class_ids'] ?? null)
                ? array_values(array_unique(array_filter(array_map('intval', $data['class_ids']))))
                : [];
            if ($targetIds) {
                $departmentId = $this->departmentForSubject($original['subject_id'] !== null ? (int) $original['subject_id'] : null);
                foreach ($targetIds as $classId) {
                    if (!$departmentId || !$this->classBelongsToDepartment($classId, $departmentId)) {
                        Database::rollback();
                        $this->validationError(['class_ids' => 'One or more selected classes are not in your department']);
                        return;
                    }
                }
                $covered = $this->streamsWithAssessment($db, $original, $teacherId);
                $clash = array_values(array_intersect_key($covered, array_flip($targetIds)));
                if ($clash) {
                    Database::rollback();
                    $this->error('This assessment already exists in ' . implode(', ', $clash), 409);
                    return;
                }
            }

            // Every column comes across - the category (LOA/AOI/EOC), its construct, eNote link,
            // marks and settings - so the copy is ready to publish once it has a class and dates.
            // A copy is a new run of the work: a draft, counting in the current term, with no
            // dates yet (the teacher sets them, or leaves the deadline empty). It keeps the
            // original's title (not "... (Copy)"), so learners see the same assessment.
            $term = $db->query('SELECT id, academic_year_id FROM terms WHERE is_current = 1 AND deleted_at IS NULL ORDER BY id DESC LIMIT 1')->fetch();
            $copy = array_merge($original, $targetIds ? ['class_id' => $targetIds[0], 'class_group_name' => null] : [], [
                'teacher_id' => $teacherId,
                'title' => self::baseTitle($original['title']),
                'status' => 'draft',
                'is_published' => 0,
                'published_at' => null,
                'removed_at' => null,
                'due_date' => null,
                'deadline_at' => null,
                'open_at' => null,
                'academic_year_id' => $term ? $term['academic_year_id'] : $original['academic_year_id'],
                'term_id' => $term ? $term['id'] : $original['term_id'],
                // the marking guides come across; allowing the AI to mark is decided for each run
            ], array_key_exists('ai_marking', $original) ? ['ai_marking' => 0] : []);
            $newAssignmentId = (int) $this->copyRow($db, 'assignments', $copy, ['id', 'created_at', 'updated_at', 'deleted_at']);

            // Which streams see it, the topics / learning outcomes it assesses, and its support files
            // (the copy points at the same stored files)
            // (support files are copied after the questions: a file can belong to one question)
            $tables = ['assignment_classes', 'assignment_curriculum_topics', 'assignment_learning_outcomes'];
            if ($targetIds) {
                $tables = array_slice($tables, 1);
                $insert = $db->prepare('INSERT INTO assignment_classes (assignment_id, class_id, created_at) VALUES (?, ?, NOW())');
                foreach ($targetIds as $classId) {
                    $insert->execute([$newAssignmentId, $classId]);
                }
            }
            foreach ($tables as $table) {
                $stmt = $db->prepare("SELECT * FROM {$table} WHERE assignment_id = ?");
                $stmt->execute([$assignmentId]);
                foreach ($stmt->fetchAll() as $row) {
                    $this->copyRow($db, $table, ['assignment_id' => $newAssignmentId] + $row, ['id', 'created_at']);
                }
            }

            // Questions - every column, so each stays in its topic / learning-outcome group;
            // parents first, so a scenario's sub-questions point at its copy
            $stmt = $db->prepare('SELECT * FROM assignment_questions WHERE assignment_id = ? AND deleted_at IS NULL ORDER BY parent_question_id IS NOT NULL, display_order');
            $stmt->execute([$assignmentId]);
            $newIdFor = [];
            $options = $db->prepare('SELECT * FROM assignment_question_options WHERE question_id = ? ORDER BY display_order');
            $marks = $db->prepare('SELECT * FROM question_annotations WHERE question_id = ? ORDER BY page_number');
            foreach ($stmt->fetchAll() as $question) {
                if ($question['parent_question_id'] !== null && !isset($newIdFor[(int) $question['parent_question_id']])) {
                    continue; // its scenario was deleted
                }
                $newQuestionId = (int) $this->copyRow($db, 'assignment_questions', array_merge($question, [
                    'assignment_id' => $newAssignmentId,
                    'parent_question_id' => $question['parent_question_id'] !== null ? $newIdFor[(int) $question['parent_question_id']] : null,
                ]), ['id', 'created_at', 'updated_at', 'deleted_at']);
                $newIdFor[(int) $question['id']] = $newQuestionId;

                $options->execute([$question['id']]);
                foreach ($options->fetchAll() as $option) {
                    $this->copyRow($db, 'assignment_question_options', ['question_id' => $newQuestionId] + $option, ['id', 'created_at', 'updated_at']);
                }
                // what the teacher drew on the question's page
                $marks->execute([$question['id']]);
                foreach ($marks->fetchAll() as $mark) {
                    $this->copyRow($db, 'question_annotations', ['question_id' => $newQuestionId, 'teacher_id' => $teacherId] + $mark, ['id', 'created_at', 'updated_at']);
                }
            }

            // Support files (the copy points at the same stored files); a question's own files go
            // with that question's copy, and are left out if the question wasn't copied
            if (\eSpace\App\Support\Schema::hasTable($db, 'assignment_resources')) {
                $stmt = $db->prepare('SELECT * FROM assignment_resources WHERE assignment_id = ?');
                $stmt->execute([$assignmentId]);
                foreach ($stmt->fetchAll() as $row) {
                    if (!empty($row['question_id'])) {
                        if (!isset($newIdFor[(int) $row['question_id']])) {
                            continue;
                        }
                        $row['question_id'] = $newIdFor[(int) $row['question_id']];
                    }
                    $this->copyRow($db, 'assignment_resources', ['assignment_id' => $newAssignmentId] + $row, ['id', 'created_at']);
                }
            }

            Database::commit();

            $this->success(['id' => $newAssignmentId], 'Assignment duplicated successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Assignment duplication failed: ' . $e->getMessage());
            $this->serverError('Failed to duplicate assignment: ' . $e->getMessage());
        }
    }

    /**
     * Where an assessment can be duplicated to: the class level it is for, and the streams that
     * already have it (this one, or another of the teacher's with the same title and subject).
     * GET /teacher/assignments/{id}/duplicate-targets
     */
    public function duplicateTargets(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $teacherId = $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        if (!$teacherId || !$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to duplicate this assignment');
            return;
        }
        $db = $this->getDb();
        $stmt = $db->prepare('SELECT * FROM assignments WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$assignmentId]);
        $original = $stmt->fetch();
        if (!$original) {
            $this->error('Assignment not found', 404);
            return;
        }
        $level = null;
        if (!empty($original['class_id'])) {
            $stmt = $db->prepare('SELECT level FROM classes WHERE id = ?');
            $stmt->execute([$original['class_id']]);
            $level = $stmt->fetchColumn() ?: null;
        } elseif (!empty($original['class_group_name'])) {
            $stmt = $db->prepare('SELECT level FROM classes WHERE name = ? AND deleted_at IS NULL LIMIT 1');
            $stmt->execute([$original['class_group_name']]);
            $level = $stmt->fetchColumn() ?: null;
        }
        $covered = $this->streamsWithAssessment($db, $original, $teacherId);
        $this->success([
            'title' => self::baseTitle($original['title']),
            'level' => $level,
            'covered_class_ids' => array_keys($covered),
        ]);
    }

    /** A title without the " (Copy)" earlier duplicates were given */
    private static function baseTitle(string $title): string
    {
        return trim(preg_replace('/(\s*\(Copy\))+\s*$/i', '', $title));
    }

    /**
     * The class-streams that already have this assessment: every stream of each of the
     * teacher's assessments with the same title (ignoring "(Copy)" and case) and subject -
     * through its own class, "all streams" of a class, or its extra streams. class_id => "S.1-A".
     */
    private function streamsWithAssessment(\PDO $db, array $original, int $teacherId): array
    {
        $stmt = $db->prepare('SELECT id, title, class_id, class_group_name FROM assignments
                              WHERE teacher_id = ? AND deleted_at IS NULL AND subject_id <=> ?');
        $stmt->execute([$teacherId, $original['subject_id']]);
        $want = mb_strtolower(self::baseTitle($original['title']));
        $ids = [];
        $groups = [];
        foreach ($stmt->fetchAll() as $a) {
            if (mb_strtolower(self::baseTitle((string) $a['title'])) !== $want) {
                continue;
            }
            $ids[] = (int) $a['id'];
            if (!empty($a['class_group_name'])) {
                $groups[] = $a['class_group_name'];
            }
        }
        if (!$ids) {
            return [];
        }
        $in = implode(',', $ids);
        $sql = "SELECT c.id, CONCAT(c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT('-', c.stream_name))) AS label
                FROM classes c
                WHERE c.deleted_at IS NULL AND (
                    c.id IN (SELECT class_id FROM assignments WHERE id IN ($in) AND class_id IS NOT NULL)
                    OR c.id IN (SELECT class_id FROM assignment_classes WHERE assignment_id IN ($in))"
             . ($groups ? ' OR c.name IN (' . implode(',', array_fill(0, count($groups), '?')) . ')' : '')
             . ') ORDER BY c.name, c.stream_name';
        $stmt = $db->prepare($sql);
        $stmt->execute(array_values(array_unique($groups)));
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['id']] = $r['label'];
        }
        return $out;
    }

    /**
     * Insert a copy of a row: every column it has, except those listed (ids and timestamps),
     * with created_at / updated_at set to now where the table has them. Returns the new id.
     */
    private function copyRow(\PDO $db, string $table, array $row, array $skip): string
    {
        foreach ($skip as $col) {
            unset($row[$col]);
        }
        $cols = array_keys($row);
        $sets = array_map(fn($c) => "`{$c}`", $cols);
        $vals = array_fill(0, count($cols), '?');
        static $stamps = [];
        $stamps[$table] ??= array_column($db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(), 'Field');
        foreach (['created_at', 'updated_at'] as $stamp) {
            if (in_array($stamp, $stamps[$table], true) && !in_array($stamp, $cols, true)) {
                $sets[] = "`{$stamp}`";
                $vals[] = 'NOW()';
            }
        }
        $db->prepare("INSERT INTO `{$table}` (" . implode(', ', $sets) . ') VALUES (' . implode(', ', $vals) . ')')
            ->execute(array_values($row));
        return (string) $db->lastInsertId();
    }

    /**
     * Keeps the marking guide sent for a question or one of its parts; an empty one removes it, and
     * a request that doesn't mention it leaves it as it was.
     */
    private function saveMarkingGuide(\PDO $db, int $questionId, array $data, ?int $assignmentId = null): void
    {
        if (!array_key_exists('marking_guide', $data)) {
            return;
        }
        $db->prepare('UPDATE assignment_questions SET marking_guide = ? WHERE id = ?' . ($assignmentId !== null ? ' AND assignment_id = ?' : ''))
            ->execute(array_merge([\eSpace\App\Services\AiMarking::guideText($data['marking_guide']), $questionId], $assignmentId !== null ? [$assignmentId] : []));
    }

    /**
     * Add a question to an assignment
     * POST /teacher/assignments/{id}/questions
     */
    /**
     * Every question carries its marks: a question in parts (a scenario with sub_questions) needs
     * them on each part, any other question on itself. Returns the problem, or null.
     * $partial (an edit): only what the request sends is checked.
     */
    private function questionMarksProblem(array $data, bool $partial = false): ?string
    {
        $parts = !empty($data['sub_questions']) && is_array($data['sub_questions']) ? $data['sub_questions'] : [];
        if ($parts) {
            foreach (array_values($parts) as $i => $part) {
                if (!is_array($part) || !is_numeric($part['marks'] ?? null) || (float) $part['marks'] <= 0) {
                    return 'Give the marks for every sub-question (part ' . chr(97 + $i) . ' has none).';
                }
            }
            return null;
        }
        if ($partial && !array_key_exists('marks', $data)) {
            return null;
        }
        if (!is_numeric($data['marks'] ?? null) || (float) $data['marks'] <= 0) {
            return 'Give the marks for this question.';
        }
        return null;
    }

    public function addQuestion(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');

        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to add questions to this assignment');
            return;
        }

        $data = $this->input();

        // For scenario questions, scenario_text is required instead of question_text
        if ($data['question_type'] === 'scenario') {
            $required = ['question_type', 'marks'];
            // an uploaded PDF can carry the scenario instead of typing it (as for other questions)
            $pdfPending = ($data['attachment_type'] ?? 'none') === 'pdf';
            if (empty($data['scenario_text']) && empty($data['attachment_path']) && !$pdfPending) {
                $this->validationError(['scenario_text' => 'Scenario text or an attached PDF is required']);
                return;
            }
        } else {
            $required = ['question_type', 'marks'];
            // A teacher-uploaded PDF stands in for typing the question out - only require one or
            // the other, not both. The PDF itself is uploaded via a separate call right after this
            // question is created (it needs a real question id first), so at this point all the
            // frontend can send is attachment_type: 'pdf' as a promise that the upload is coming.
            $pdfPending = ($data['attachment_type'] ?? 'none') === 'pdf';
            if (empty($data['question_text']) && empty($data['attachment_path']) && !$pdfPending) {
                $this->validationError(['question_text' => 'Question text or an attached PDF is required']);
                return;
            }
        }

        $errors = $this->validateRequired($required, $data);
        if (empty($errors) && ($marksProblem = $this->questionMarksProblem($data)) !== null) {
            $errors = ['marks' => $marksProblem];
        }

        if (!empty($errors)) {
            error_log('addQuestion validation errors: ' . json_encode($errors));
            $this->validationError($errors);
            return;
        }

        $db = $this->getDb();

        try {
            Database::beginTransaction();

            // Get next display order
            $stmt = $db->prepare("SELECT COALESCE(MAX(display_order), 0) + 1 as next_order FROM assignment_questions WHERE assignment_id = :assignment_id AND deleted_at IS NULL");
            $stmt->execute(['assignment_id' => $assignmentId]);
            $nextOrder = $stmt->fetch()['next_order'];

            // Every free-response question starts with the default answer document pre-loaded,
            // unless the teacher explicitly set their own attachment for this question.
            $isObjective = in_array($data['question_type'], self::OBJECTIVE_TYPES, true);
            $attachmentPath = $data['attachment_path'] ?? (!$isObjective ? self::DEFAULT_ANSWER_DOCUMENT_PATH : null);
            $attachmentType = $data['attachment_type'] ?? (!$isObjective && $attachmentPath ? self::DEFAULT_ANSWER_DOCUMENT_TYPE : 'none');

            // An ICT practical (Utils/Practical): worked in Tusome's Word, Excel, PowerPoint or
            // Access, so it is an essay-type question with no answer document
            \eSpace\App\Utils\Practical::ensureSchema($db);
            $practicalApp = \eSpace\App\Utils\Practical::app($data['practical_app'] ?? null);
            if ($practicalApp) {
                $data['question_type'] = 'essay';
                $attachmentPath = null;
                $attachmentType = 'none';
            }

            // the marking guide (optional, for teachers only)
            $hasGuide = \eSpace\App\Support\Schema::hasColumn($db, 'assignment_questions', 'marking_guide');

            $sql = "INSERT INTO assignment_questions (
                assignment_id, parent_question_id, curriculum_topic_id, learning_outcome_id,
                question_type, question_text, scenario_text,
                marks, display_order, allow_drawing, response_type, practical_app, attachment_path, attachment_type, created_at, updated_at
            ) VALUES (
                :assignment_id, :parent_question_id, :curriculum_topic_id, :learning_outcome_id,
                :question_type, :question_text, :scenario_text,
                :marks, :display_order, :allow_drawing, :response_type, :practical_app, :attachment_path, :attachment_type, NOW(), NOW()
            )";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                'assignment_id' => $assignmentId,
                'parent_question_id' => $data['parent_question_id'] ?? null,
                'curriculum_topic_id' => !empty($data['curriculum_topic_id']) ? (int) $data['curriculum_topic_id'] : null,
                'learning_outcome_id' => !empty($data['learning_outcome_id']) ? (int) $data['learning_outcome_id'] : null,
                'question_type' => $data['question_type'],
                'question_text' => $data['question_text'] ?? null,
                'scenario_text' => $data['scenario_text'] ?? null,
                'response_type' => $data['response_type'] ?? 'text',
                'marks' => $data['marks'],
                'display_order' => $data['display_order'] ?? $nextOrder,
                'allow_drawing' => $data['allow_drawing'] ?? 0,
                'practical_app' => $practicalApp,
                'attachment_path' => $attachmentPath,
                'attachment_type' => $attachmentType
            ]);

            $questionId = Database::lastInsertId();
            if ($hasGuide) {
                $this->saveMarkingGuide($db, (int) $questionId, $data);
            }

            // Add options if provided (for objective questions)
            if (isset($data['options']) && is_array($data['options']) && in_array($data['question_type'], ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'])) {
                foreach ($data['options'] as $index => $option) {
                    $sql = "INSERT INTO assignment_question_options (question_id, option_text, is_correct, display_order, created_at, updated_at)
                            VALUES (:question_id, :option_text, :is_correct, :display_order, NOW(), NOW())";
                    $stmt = $db->prepare($sql);
                    $stmt->execute([
                        'question_id' => $questionId,
                        'option_text' => $option['option_text'],
                        'is_correct' => $option['is_correct'] ?? 0,
                        'display_order' => $index
                    ]);
                }
            }

            // Add sub-questions if provided (for scenario questions) - always free-response, so
            // they get the same default answer document as any other free-response question.
            $subIds = [];
            if (isset($data['sub_questions']) && is_array($data['sub_questions']) && $data['question_type'] === 'scenario') {
                foreach ($data['sub_questions'] as $index => $subQuestion) {
                    $sql = "INSERT INTO assignment_questions (
                        assignment_id, parent_question_id, question_type, question_text,
                        marks, display_order, attachment_path, attachment_type, created_at, updated_at
                    ) VALUES (
                        :assignment_id, :parent_question_id, 'short_answer', :question_text,
                        :marks, :display_order, :attachment_path, :attachment_type, NOW(), NOW()
                    )";
                    $stmt = $db->prepare($sql);
                    $stmt->execute([
                        'assignment_id' => $assignmentId,
                        'parent_question_id' => $questionId,
                        'attachment_path' => self::DEFAULT_ANSWER_DOCUMENT_PATH,
                        'attachment_type' => self::DEFAULT_ANSWER_DOCUMENT_TYPE,
                        'question_text' => $subQuestion['question_text'],
                        'marks' => $subQuestion['marks'],
                        'display_order' => $subQuestion['display_order'] ?? $index
                    ]);
                    $subIds[] = (int) Database::lastInsertId();
                    if ($hasGuide) {
                        $this->saveMarkingGuide($db, end($subIds), $subQuestion);
                    }
                }
            }

            Database::commit();

            // the parts' ids, in order: the builder keeps them, so a later save updates these parts
            $this->success(['id' => $questionId, 'sub_question_ids' => $subIds], 'Question added successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Question addition failed: ' . $e->getMessage());
            $this->serverError('Failed to add question');
        }
    }

    /**
     * Update a question
     * PUT /teacher/assignments/{id}/questions/{questionId}
     */
    public function updateQuestion(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        $questionId = (int) $this->routeParam('questionId');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to edit this question');
            return;
        }

        $data = $this->input();
        if (($marksProblem = $this->questionMarksProblem($data, true)) !== null) {
            $this->validationError(['marks' => $marksProblem]);
            return;
        }

        $db = $this->getDb();

        try {
            Database::beginTransaction();

            $updateFields = [];
            $params = ['question_id' => $questionId];

            if (array_key_exists('practical_app', $data)) {
                \eSpace\App\Utils\Practical::ensureSchema($db);
                $updateFields[] = 'practical_app = :practical_app';
                $params['practical_app'] = \eSpace\App\Utils\Practical::app($data['practical_app']);
                unset($data['practical_app']);
            }

            // Multiple choice: the teacher picks one or several correct answers while marking the
            // answers, so the question can move between the two kinds - but only until a learner
            // has answered it (one choice and a list of choices are stored differently)
            $mcq = ['multiple_choice_single', 'multiple_choice_multiple'];
            $typeChanged = false;
            if (in_array($data['question_type'] ?? null, $mcq, true)) {
                $cur = $db->prepare("SELECT question_type FROM assignment_questions WHERE id = :id AND assignment_id = :assignment_id AND deleted_at IS NULL");
                $cur->execute(['id' => $questionId, 'assignment_id' => $assignmentId]);
                $currentType = $cur->fetchColumn();
                if (in_array($currentType, $mcq, true) && $currentType !== $data['question_type']) {
                    // Learners who already answered keep their answer in the new form - one choice is
                    // the choice's id, several is a list of ids - so the teacher can still correct a
                    // question set up the wrong way; the scripts are marked again below
                    $rows = $db->prepare("SELECT id, answer_text FROM assignment_answers WHERE question_id = :id AND answer_text IS NOT NULL AND answer_text <> ''");
                    $rows->execute(['id' => $questionId]);
                    $setAnswer = $db->prepare('UPDATE assignment_answers SET answer_text = ? WHERE id = ?');
                    foreach ($rows->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                        $text = (string) $row['answer_text'];
                        if ($data['question_type'] === 'multiple_choice_multiple') {
                            $new = ctype_digit($text) ? json_encode([(int) $text]) : $text;
                        } else {
                            $list = json_decode($text, true);
                            // several picked: the first stands (it is marked right only if it alone is the answer)
                            $new = is_array($list) ? (string) ((int) ($list[0] ?? 0) ?: '') : $text;
                        }
                        if ($new !== $text) {
                            $setAnswer->execute([$new, $row['id']]);
                        }
                    }
                    $updateFields[] = 'question_type = :question_type';
                    $params['question_type'] = $data['question_type'];
                    $typeChanged = true;
                }
            }

            $allowedFields = ['question_text', 'scenario_text', 'marks', 'display_order', 'allow_drawing', 'response_type', 'attachment_path', 'attachment_type', 'curriculum_topic_id', 'learning_outcome_id'];
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    // An empty string clears a previously-set attachment (e.g. the teacher removed
                    // an uploaded question PDF before saving) - store it as NULL/none rather than ''.
                    if ($field === 'attachment_path' && $data[$field] === '') {
                        $updateFields[] = "attachment_path = NULL";
                        continue;
                    }
                    if (in_array($field, ['curriculum_topic_id', 'learning_outcome_id'], true) && $data[$field] === '') {
                        $data[$field] = null;
                    }
                    $updateFields[] = "$field = :$field";
                    $params[$field] = $data[$field];
                }
            }

            if (!empty($updateFields)) {
                $updateFields[] = "updated_at = NOW()";
                $sql = "UPDATE assignment_questions SET " . implode(', ', $updateFields) . " WHERE id = :question_id AND assignment_id = :assignment_id AND deleted_at IS NULL";
                $params['assignment_id'] = $assignmentId;
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
            }

            $hasGuide = \eSpace\App\Support\Schema::hasColumn($db, 'assignment_questions', 'marking_guide');
            if ($hasGuide) {
                $this->saveMarkingGuide($db, $questionId, $data, $assignmentId);
            }

            // Update options if provided. The existing choices keep their ids (a learner's handed-in
            // answer is the id of the choice they picked): each incoming choice takes the id of an
            // existing one with the same words, else the one in the same place; only choices no longer
            // there are deleted. Replacing them all would leave every handed-in answer pointing at
            // nothing.
            $keyChanged = false;
            if (isset($data['options']) && is_array($data['options'])) {
                $stmt = $db->prepare('SELECT id, option_text, is_correct, display_order FROM assignment_question_options WHERE question_id = ? ORDER BY display_order ASC, id ASC');
                $stmt->execute([$questionId]);
                $existing = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                $correctBefore = array_map(fn ($o) => trim((string) $o['option_text']), array_filter($existing, fn ($o) => (int) $o['is_correct'] === 1));

                $incoming = array_values($data['options']);
                $used = [];
                $byText = [];
                foreach ($existing as $o) {
                    $byText[trim((string) $o['option_text'])][] = (int) $o['id'];
                }
                $plan = [];
                // same words first
                foreach ($incoming as $i => $option) {
                    $text = trim((string) ($option['option_text'] ?? ''));
                    foreach ($byText[$text] ?? [] as $id) {
                        if (!isset($used[$id])) {
                            $plan[$i] = $id;
                            $used[$id] = true;
                            break;
                        }
                    }
                }
                // then the same place
                foreach ($incoming as $i => $option) {
                    if (isset($plan[$i])) {
                        continue;
                    }
                    $same = $existing[$i]['id'] ?? null;
                    if ($same !== null && !isset($used[(int) $same])) {
                        $plan[$i] = (int) $same;
                        $used[(int) $same] = true;
                    }
                }

                $update = $db->prepare('UPDATE assignment_question_options SET option_text = ?, is_correct = ?, display_order = ?, updated_at = NOW() WHERE id = ? AND question_id = ?');
                $insert = $db->prepare('INSERT INTO assignment_question_options (question_id, option_text, is_correct, display_order, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())');
                $correctAfter = [];
                foreach ($incoming as $index => $option) {
                    $text = (string) ($option['option_text'] ?? '');
                    $correct = !empty($option['is_correct']) ? 1 : 0;
                    if ($correct) {
                        $correctAfter[] = trim($text);
                    }
                    if (isset($plan[$index])) {
                        $update->execute([$text, $correct, $index, $plan[$index], $questionId]);
                    } else {
                        $insert->execute([$questionId, $text, $correct, $index]);
                    }
                }
                $gone = array_diff(array_map(fn ($o) => (int) $o['id'], $existing), array_keys($used));
                if ($gone) {
                    $in = implode(',', array_map('intval', $gone));
                    $db->exec("DELETE FROM assignment_question_options WHERE question_id = " . (int) $questionId . " AND id IN ($in)");
                }
                sort($correctBefore);
                sort($correctAfter);
                $keyChanged = $correctBefore !== $correctAfter;
            }

            // Update sub-questions if provided (for scenario questions)
            if (isset($data['sub_questions']) && is_array($data['sub_questions'])) {
                // Each part sent with its id is updated in place (so learners' answers to it stay
                // linked), a part without one is added, and only parts no longer in the list are
                // removed. Replacing them all gave every part a new id on each save.
                $stmt = $db->prepare("SELECT id FROM assignment_questions WHERE parent_question_id = :question_id AND deleted_at IS NULL");
                $stmt->execute(['question_id' => $questionId]);
                $existingIds = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));

                $kept = [];
                $newParts = [];
                foreach (array_values($data['sub_questions']) as $index => $subQuestion) {
                    $sid = (int) ($subQuestion['id'] ?? 0);
                    if ($sid && in_array($sid, $existingIds, true) && !in_array($sid, $kept, true)) {
                        $db->prepare("UPDATE assignment_questions SET question_text = :question_text, marks = :marks, display_order = :display_order, updated_at = NOW() WHERE id = :id")
                            ->execute([
                                'question_text' => $subQuestion['question_text'],
                                'marks' => $subQuestion['marks'],
                                'display_order' => $subQuestion['display_order'] ?? $index,
                                'id' => $sid,
                            ]);
                        $kept[] = $sid;
                        if ($hasGuide) {
                            $this->saveMarkingGuide($db, $sid, $subQuestion);
                        }
                    } else {
                        $newParts[$index] = $subQuestion;
                    }
                }
                $gone = array_diff($existingIds, $kept);
                if ($gone) {
                    $db->exec("UPDATE assignment_questions SET deleted_at = NOW() WHERE id IN (" . implode(',', array_map('intval', $gone)) . ")");
                }

                foreach ($newParts as $index => $subQuestion) {
                    $sql = "INSERT INTO assignment_questions (
                        assignment_id, parent_question_id, question_type, question_text,
                        marks, display_order, attachment_path, attachment_type, created_at, updated_at
                    ) VALUES (
                        :assignment_id, :parent_question_id, 'short_answer', :question_text,
                        :marks, :display_order, :attachment_path, :attachment_type, NOW(), NOW()
                    )";
                    $stmt = $db->prepare($sql);
                    $stmt->execute([
                        'assignment_id' => $assignmentId,
                        'attachment_path' => self::DEFAULT_ANSWER_DOCUMENT_PATH,
                        'attachment_type' => self::DEFAULT_ANSWER_DOCUMENT_TYPE,
                        'parent_question_id' => $questionId,
                        'question_text' => $subQuestion['question_text'],
                        'marks' => $subQuestion['marks'],
                        'display_order' => $subQuestion['display_order'] ?? $index
                    ]);
                    if ($hasGuide) {
                        $this->saveMarkingGuide($db, (int) Database::lastInsertId(), $subQuestion);
                    }
                }
            }

            Database::commit();

            // The right answer changed on an all multiple-choice assessment: the scripts already
            // handed in are marked again against it, so no learner keeps a mark from a wrong key.
            if (($keyChanged || $typeChanged) && \eSpace\App\Services\ObjectiveAutoMark::isObjectiveOnly($db, $assignmentId)) {
                try {
                    $subs = $db->prepare("SELECT id FROM assignment_submissions WHERE assignment_id = ? AND deleted_at IS NULL AND submitted_at IS NOT NULL AND status NOT IN ('new', 'in_progress')");
                    $subs->execute([$assignmentId]);
                    foreach ($subs->fetchAll(\PDO::FETCH_COLUMN) as $submissionId) {
                        \eSpace\App\Services\ObjectiveAutoMark::markAndRelease($db, (int) $submissionId, $assignmentId);
                    }
                } catch (\Throwable $e) {
                    error_log('Re-marking after an answer-key change failed: ' . $e->getMessage());
                }
            }

            $this->success([],'Question updated successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Question update failed: ' . $e->getMessage());
            $this->serverError('Failed to update question');
        }
    }

    /**
     * Delete a question (soft delete)
     * DELETE /teacher/assignments/{id}/questions/{questionId}
     */
    public function deleteQuestion(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        $questionId = (int) $this->routeParam('questionId');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to delete this question');
            return;
        }

        $db = $this->getDb();

        try {
            Database::beginTransaction();

            $sql = "UPDATE assignment_questions SET deleted_at = NOW() WHERE id = :question_id AND assignment_id = :assignment_id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['question_id' => $questionId, 'assignment_id' => $assignmentId]);

            Database::commit();

            $this->success([],'Question deleted successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Question deletion failed: ' . $e->getMessage());
            $this->serverError('Failed to delete question');
        }
    }

    /**
     * Get submissions for an assignment
     * GET /teacher/assignments/{id}/submissions
     */
    public function submissions(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to view submissions for this assignment');
            return;
        }

        $db = $this->getDb();
        // learners whose time ran out with the page closed: handed in (and objectives marked) first
        \eSpace\App\Utils\TimedAttempt::closeExpired($db, null, $assignmentId);

        // has_work: something was saved, so a script not handed in can still be collected and marked.
        // can_still_work: the learner's time and deadline allow them to carry on.
        $sql = "SELECT sub.*,
                CONCAT(s.first_name, ' ', s.last_name) as student_name,
                s.email as student_email, s.admission_number," . \eSpace\App\Utils\LearnerClass::columns() . ",
                (EXISTS (SELECT 1 FROM assignment_answers x WHERE x.submission_id = sub.id
                         AND (COALESCE(x.answer_text, '') <> '' OR x.student_attachment_path IS NOT NULL OR x.drawing_path IS NOT NULL OR x.answer_mode = 'practical'))
                 OR EXISTS (SELECT 1 FROM assignment_answer_attachments y WHERE y.submission_id = sub.id)
                 OR EXISTS (SELECT 1 FROM student_answer_annotations z WHERE z.submission_id = sub.id)) as has_work,
                NOT ((a.duration_minutes > 0 AND sub.started_at IS NOT NULL AND TIMESTAMPDIFF(SECOND, sub.started_at, NOW()) > a.duration_minutes * 60 + 90)
                     OR (a.due_date IS NOT NULL AND a.due_date < NOW() AND NOT a.allow_late_submission)) as can_still_work
                FROM assignment_submissions sub
                JOIN students s ON sub.student_id = s.id
                JOIN assignments a ON a.id = sub.assignment_id" . \eSpace\App\Utils\LearnerClass::joinSql() . "
                WHERE sub.assignment_id = :assignment_id AND sub.deleted_at IS NULL
                ORDER BY sub.submitted_at DESC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['assignment_id' => $assignmentId]);
        $submissions = $stmt->fetchAll();

        // Redos (Teacher\MarkingController::redoForLearners): the marks of earlier attempts beside
        // each learner, the redo deadline, and the learners given a redo who haven't started it
        // yet (their script was cleared, so they have none) - listed so they don't drop out of sight
        \eSpace\App\Utils\AssignmentRedo::ensureSchema($db);
        $grants = [];
        try {
            $g = $db->prepare(
                "SELECT rg.student_id, rg.previous_scores, rg.redo_until, rg.created_at AS redo_given_at,
                        CONCAT(s.first_name, ' ', s.last_name) AS student_name, s.email AS student_email, s.admission_number,"
                . \eSpace\App\Utils\LearnerClass::columns() . "
                   FROM assignment_redo_grants rg
                   JOIN students s ON s.id = rg.student_id
                   JOIN assignments a ON a.id = rg.assignment_id" . \eSpace\App\Utils\LearnerClass::joinSql() . "
                  WHERE rg.assignment_id = ?"
            );
            $g->execute([$assignmentId]);
            foreach ($g->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $grants[(int) $row['student_id']] = $row;
            }
        } catch (\PDOException $e) {
            error_log('submissions: redo grants unavailable: ' . $e->getMessage());
        }
        $withScript = [];
        foreach ($submissions as &$sub) {
            $grant = $grants[(int) $sub['student_id']] ?? null;
            $sub['previous_scores'] = $grant && $grant['previous_scores'] ? (json_decode($grant['previous_scores'], true) ?: []) : [];
            $sub['redo_until'] = $grant['redo_until'] ?? null;
            $sub['is_redo'] = $grant !== null && $grant['redo_given_at'] !== null && strtotime((string) $sub['created_at']) >= strtotime((string) $grant['redo_given_at']) - 5;
            $withScript[(int) $sub['student_id']] = true;
        }
        unset($sub);
        foreach ($grants as $studentId => $grant) {
            if (isset($withScript[$studentId])) {
                continue;
            }
            $submissions[] = [
                // no script yet: a stand-in row (negative id, never a real submission)
                'id' => -$studentId,
                'assignment_id' => $assignmentId,
                'student_id' => $studentId,
                'status' => 'redo_pending',
                'submitted_at' => null,
                'total_score' => null,
                'student_name' => $grant['student_name'],
                'student_email' => $grant['student_email'],
                'admission_number' => $grant['admission_number'],
                'class_name' => $grant['class_name'],
                'stream_name' => $grant['stream_name'],
                'has_work' => 0,
                'can_still_work' => 1,
                'previous_scores' => $grant['previous_scores'] ? (json_decode($grant['previous_scores'], true) ?: []) : [],
                'redo_until' => $grant['redo_until'],
                'is_redo' => true,
                'redo_pending' => true,
            ];
        }

        // How far each learner got: the questions with something in them - typed, drawn or uploaded -
        // so work never handed in still shows where the learner stopped
        $total = $db->prepare('SELECT COUNT(*) FROM assignment_questions WHERE assignment_id = ? AND parent_question_id IS NULL AND deleted_at IS NULL');
        $total->execute([$assignmentId]);
        $questions = (int) $total->fetchColumn();
        $answered = [];
        $stmt = $db->prepare(
            "SELECT x.submission_id, COUNT(DISTINCT x.question_id) AS n FROM (
                SELECT a.submission_id, a.question_id FROM assignment_answers a
                 WHERE (TRIM(COALESCE(a.answer_text, '')) <> '' OR a.student_attachment_path IS NOT NULL)
                UNION SELECT n.submission_id, n.question_id FROM student_answer_annotations n
                UNION SELECT f.submission_id, f.question_id FROM assignment_answer_attachments f
             ) x
             INNER JOIN assignment_submissions sb ON sb.id = x.submission_id AND sb.assignment_id = ?
             INNER JOIN assignment_questions q ON q.id = x.question_id AND q.parent_question_id IS NULL
             GROUP BY x.submission_id"
        );
        $stmt->execute([$assignmentId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $answered[(int) $r['submission_id']] = (int) $r['n'];
        }
        $passed = $db->prepare('SELECT COALESCE(deadline_at, due_date) < NOW() FROM assignments WHERE id = ?');
        $passed->execute([$assignmentId]);
        $deadlinePassed = (bool) $passed->fetchColumn();
        $dbNow = (string) $db->query('SELECT NOW()')->fetchColumn(); // deadlines are in the database's time
        foreach ($submissions as &$sub) {
            $sub['questions_total'] = $questions;
            $sub['questions_answered'] = min($questions, $answered[(int) $sub['id']] ?? 0);
            // a learner given a redo has until their redo date
            $sub['deadline_passed'] = !empty($sub['redo_until']) ? (string) $sub['redo_until'] < $dbNow : $deadlinePassed;
        }
        unset($sub);

        $this->success($submissions);
    }

    /**
     * Hand in, on the learner's behalf, a script they saved work on but never submitted, so it can
     * be marked. Dated when they last worked on it, not when the teacher collected it.
     * POST /teacher/assignments/{id}/submissions/{submissionId}/collect
     */
    public function collectSubmission(): void
    {
        $teacherId = $this->getTeacherId();
        $assignmentId = (int) $this->routeParam('id');
        $submissionId = (int) $this->routeParam('submissionId');
        if (!$teacherId || !$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to collect this script');
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare(
            "UPDATE assignment_submissions SET status = 'submitted', submitted_at = updated_at, updated_at = NOW()
             WHERE id = :id AND assignment_id = :assignment_id AND status IN ('in_progress', '') AND deleted_at IS NULL"
        );
        $stmt->execute(['id' => $submissionId, 'assignment_id' => $assignmentId]);
        if (!$stmt->rowCount()) {
            $this->error('This script has already been handed in', 409);
            return;
        }

        // Only objective questions: marked now, as when a learner hands in
        $autoMarked = null;
        try {
            $autoMarked = \eSpace\App\Services\ObjectiveAutoMark::markAndRelease($db, $submissionId, $assignmentId);
        } catch (\Throwable $e) {
            error_log('Objective auto-marking failed: ' . $e->getMessage());
        }
        $at = $db->prepare('SELECT submitted_at FROM assignment_submissions WHERE id = ?');
        $at->execute([$submissionId]);
        $this->success(['status' => $autoMarked ? 'returned' : 'submitted', 'submitted_at' => $at->fetchColumn()], 'Script collected');
    }

    /**
     * Get a single submission with answers
     * GET /teacher/assignments/{id}/submissions/{submissionId}
     */
    public function submission(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        $submissionId = (int) $this->routeParam('submissionId');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to view this submission');
            return;
        }

        $db = $this->getDb();
        
        // Get submission details
        $sql = "SELECT sub.*,
                CONCAT(s.first_name, ' ', s.last_name) as student_name,
                s.email as student_email,
                a.title as assignment_title
                FROM assignment_submissions sub
                JOIN students s ON sub.student_id = s.id
                JOIN assignments a ON sub.assignment_id = a.id
                WHERE sub.id = :submission_id AND sub.assignment_id = :assignment_id AND sub.deleted_at IS NULL";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['submission_id' => $submissionId, 'assignment_id' => $assignmentId]);
        $submission = $stmt->fetch();

        if (!$submission) {
            $this->notFound('Submission not found');
            return;
        }

        // Get answers
        $sql = "SELECT ans.*, 
                q.question_text, q.question_type, q.marks as question_marks, q.scenario_text
                FROM assignment_answers ans
                JOIN assignment_questions q ON ans.question_id = q.id
                WHERE ans.submission_id = :submission_id
                ORDER BY q.display_order ASC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['submission_id' => $submissionId]);
        $answers = $stmt->fetchAll();

        $submission['answers'] = $answers;

        $this->success($submission);
    }

    /**
     * Grade a submission
     * POST /teacher/assignments/{id}/submissions/{submissionId}/grade
     */
    public function grade(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        $submissionId = (int) $this->routeParam('submissionId');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to grade this submission');
            return;
        }

        $data = $this->input();

        $db = $this->getDb();

        try {
            Database::beginTransaction();

            $markBefore = \eSpace\App\Support\MarkChangeLog::before($db, (int) $submissionId);
            // Update submission
            $sql = "UPDATE assignment_submissions 
                    SET manual_score = :manual_score, 
                        total_score = :total_score,
                        percentage = :percentage,
                        marked_by = :marked_by,
                        marked_at = NOW(),
                        status = 'graded',
                        updated_at = NOW()
                    WHERE id = :submission_id";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'manual_score' => $data['manual_score'] ?? null,
                'total_score' => $data['total_score'],
                'percentage' => $data['percentage'],
                'marked_by' => $teacherId,
                'submission_id' => $submissionId
            ]);
            \eSpace\App\Support\MarkChangeLog::after($db, (int) $submissionId, $markBefore, 'marking');

            // Update individual answer marks if provided
            if (isset($data['answers']) && is_array($data['answers'])) {
                foreach ($data['answers'] as $answerData) {
                    $sql = "UPDATE assignment_answers 
                            SET manual_mark = :manual_mark,
                                teacher_feedback = :teacher_feedback,
                                marked_at = NOW(),
                                updated_at = NOW()
                            WHERE id = :answer_id AND submission_id = :submission_id";
                    
                    $stmt = $db->prepare($sql);
                    $stmt->execute([
                        'manual_mark' => $answerData['manual_mark'] ?? null,
                        'teacher_feedback' => $answerData['teacher_feedback'] ?? null,
                        'answer_id' => $answerData['id'],
                        'submission_id' => $submissionId
                    ]);
                }
            }

            Database::commit();

            $this->success([],'Submission graded successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Submission grading failed: ' . $e->getMessage());
            $this->serverError('Failed to grade submission');
        }
    }

    /**
     * Add feedback to a submission
     * POST /teacher/assignments/{id}/submissions/{submissionId}/feedback
     */
    public function feedback(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $assignmentId = (int) $this->routeParam('id');
        $submissionId = (int) $this->routeParam('submissionId');
        
        if (!$this->verifyAssignmentOwnership($assignmentId, $teacherId)) {
            $this->forbidden('You do not have permission to add feedback to this submission');
            return;
        }

        $data = $this->input();

        $db = $this->getDb();

        try {
            Database::beginTransaction();

            $sql = "UPDATE assignment_submissions 
                    SET feedback = :feedback, updated_at = NOW()
                    WHERE id = :submission_id";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'feedback' => $data['feedback'],
                'submission_id' => $submissionId
            ]);

            Database::commit();

            $this->success([],'Feedback added successfully');

        } catch (Exception $e) {
            Database::rollback();
            error_log('Feedback addition failed: ' . $e->getMessage());
            $this->serverError('Failed to add feedback');
        }
    }

    /**
     * Get subjects (departments) for dropdown
     * GET /teacher/subjects
     */
    public function subjects(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();

        try {
            $db = $this->getDb();
            
            // Get departments (subjects) - subjects are stored in departments table
            $sql = "SELECT id, name, code 
                    FROM departments 
                    WHERE deleted_at IS NULL
                    ORDER BY name ASC";
            
            $stmt = $db->prepare($sql);
            $stmt->execute();
            $subjects = $stmt->fetchAll();

            $this->success($subjects);

        } catch (Exception $e) {
            error_log('Subjects loading failed: ' . $e->getMessage());
            $this->serverError('Failed to load subjects');
        }
    }

    /**
     * Get classes for dropdown
     * GET /teacher/classes
     */
    public function classes(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        try {
            $db = $this->getDb();
            
            // Get all classes from classes table
            $sql = "SELECT id, name, grade_level 
                    FROM classes 
                    WHERE deleted_at IS NULL
                    ORDER BY grade_level ASC, name ASC";
            
            $stmt = $db->prepare($sql);
            $stmt->execute();
            $classes = $stmt->fetchAll();

            $this->success($classes);

        } catch (Exception $e) {
            error_log('Classes loading failed: ' . $e->getMessage());
            $this->serverError('Failed to load classes');
        }
    }

    /**
     * Get streams for a class
     * GET /teacher/streams/{classId}
     */
    public function streams(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $classId = $this->routeParam('classId');

        try {
            $db = $this->getDb();
            
            // Get streams from classes table (streams are stored as a column or related table)
            // Assuming streams are stored in a separate streams table linked to classes
            $sql = "SELECT id, name 
                    FROM streams 
                    WHERE class_id = :class_id
                    AND deleted_at IS NULL
                    ORDER BY name ASC";
            
            $stmt = $db->prepare($sql);
            $stmt->execute(['class_id' => $classId]);
            $streams = $stmt->fetchAll();

            $this->success($streams);

        } catch (Exception $e) {
            error_log('Streams loading failed: ' . $e->getMessage());
            $this->serverError('Failed to load streams');
        }
    }

    /**
     * Upload a source image/PDF attachment for a canvas/pdf_annotation question
     * POST /teacher/assignments/questions/{questionId}/attachment
     */
    public function uploadQuestionAttachment(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $questionId = (int) $this->routeParam('questionId');

        if (!$this->verifyQuestionOwnership($questionId, $teacherId)) {
            $this->forbidden('You do not have permission to modify this question');
            return;
        }

        if (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
            $this->error('No file uploaded or upload error occurred', 400);
            return;
        }

        $file = $_FILES['attachment'];
        $maxSize = 20 * 1024 * 1024; // 20MB

        if ($file['size'] > $maxSize) {
            $this->error('File exceeds maximum size of 20MB', 400);
            return;
        }

        $allowedMime = [
            'image/jpeg' => ['type' => 'image', 'ext' => 'jpg'],
            'image/png' => ['type' => 'image', 'ext' => 'png'],
            'image/gif' => ['type' => 'image', 'ext' => 'gif'],
            'image/webp' => ['type' => 'image', 'ext' => 'webp'],
            'application/pdf' => ['type' => 'pdf', 'ext' => 'pdf'],
        ];

        $mimeType = MimeType::detect($file['tmp_name'], $file['name'] ?? null);

        if (!isset($allowedMime[$mimeType])) {
            $this->error('Invalid file type. Only JPEG, PNG, GIF, WebP images or PDF documents are allowed', 400);
            return;
        }

        $attachmentType = $allowedMime[$mimeType]['type'];
        $extension = $allowedMime[$mimeType]['ext'];

        $uploadDir = __DIR__ . '/../../../public/uploads/assignments/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Never trust the original filename; generate a unique one from random bytes.
        $filename = 'question_' . $questionId . '_' . bin2hex(random_bytes(8)) . '_' . time() . '.' . $extension;
        $filepath = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            $this->serverError('Failed to save uploaded file');
            return;
        }

        // Re-validate actual file content after the move (MIME sniffing can be spoofed pre-upload).
        if ($attachmentType === 'image' && @getimagesize($filepath) === false) {
            unlink($filepath);
            $this->error('Uploaded file is not a valid image', 400);
            return;
        }

        if ($attachmentType === 'pdf' && substr((string) file_get_contents($filepath, false, null, 0, 5), 0, 5) !== '%PDF-') {
            unlink($filepath);
            $this->error('Uploaded file is not a valid PDF', 400);
            return;
        }

        $url = '/uploads/assignments/' . $filename;

        try {
            $db = $this->getDb();
            $stmt = $db->prepare(
                "UPDATE assignment_questions SET attachment_path = :path, attachment_type = :type, updated_at = NOW() WHERE id = :id"
            );
            $stmt->execute(['path' => $url, 'type' => $attachmentType, 'id' => $questionId]);

            $this->success(['attachment_path' => $url, 'attachment_type' => $attachmentType], 'Attachment uploaded successfully');
        } catch (Exception $e) {
            unlink($filepath);
            error_log('Attachment save failed: ' . $e->getMessage());
            $this->serverError('Failed to save attachment reference');
        }
    }

    /**
     * Get the teacher's authoring annotations for a question, grouped by page
     * GET /teacher/assignments/questions/{questionId}/annotations
     */
    public function getQuestionAnnotations(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $questionId = (int) $this->routeParam('questionId');

        if (!$this->verifyQuestionOwnership($questionId, $teacherId)) {
            $this->forbidden('You do not have permission to view this question');
            return;
        }

        try {
            $db = $this->getDb();
            $stmt = $db->prepare("SELECT page_number, annotation_data FROM question_annotations WHERE question_id = :question_id ORDER BY page_number ASC");
            $stmt->execute(['question_id' => $questionId]);
            $rows = $stmt->fetchAll();

            $pages = [];
            foreach ($rows as $row) {
                $pages[(int) $row['page_number']] = json_decode($row['annotation_data'] ?? '[]', true) ?: [];
            }

            $this->success(['pages' => $pages]);
        } catch (Exception $e) {
            error_log('Question annotations load failed: ' . $e->getMessage());
            $this->serverError('Failed to load question annotations');
        }
    }

    /**
     * Save (upsert) the teacher's authoring annotations for one page of a question
     * PUT /teacher/assignments/questions/{questionId}/annotations
     */
    public function saveQuestionAnnotations(): void
    {
        $this->requireAuth();
        $this->requireRole('teacher');

        $teacherId = $this->getTeacherId();
        $questionId = (int) $this->routeParam('questionId');

        if (!$this->verifyQuestionOwnership($questionId, $teacherId)) {
            $this->forbidden('You do not have permission to modify this question');
            return;
        }

        $data = $this->input();
        $pageNumber = (int) ($data['page_number'] ?? 1);
        $annotationData = is_array($data['annotation_data'] ?? null) ? $data['annotation_data'] : [];

        try {
            $db = $this->getDb();
            $stmt = $db->prepare("SELECT id FROM question_annotations WHERE question_id = :question_id AND page_number = :page_number");
            $stmt->execute(['question_id' => $questionId, 'page_number' => $pageNumber]);
            $existing = $stmt->fetch();

            if ($existing) {
                $stmt = $db->prepare("UPDATE question_annotations SET annotation_data = :data, updated_at = NOW() WHERE id = :id");
                $stmt->execute(['data' => json_encode($annotationData), 'id' => $existing['id']]);
            } else {
                $stmt = $db->prepare(
                    "INSERT INTO question_annotations (question_id, teacher_id, page_number, annotation_data, created_at, updated_at)
                     VALUES (:question_id, :teacher_id, :page_number, :data, NOW(), NOW())"
                );
                $stmt->execute([
                    'question_id' => $questionId,
                    'teacher_id' => $teacherId,
                    'page_number' => $pageNumber,
                    'data' => json_encode($annotationData),
                ]);
            }

            $this->success([],'Annotations saved successfully');
        } catch (Exception $e) {
            error_log('Question annotations save failed: ' . $e->getMessage());
            $this->serverError('Failed to save question annotations');
        }
    }
}
