<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Support\AssignmentRemoval;
use eSpace\App\Services\ENoteDuplicateGuard;
use eSpace\App\Services\ENoteAssessmentReach;
use eSpace\App\Support\IndependentStudentAccess;

/**
 * Student eNotes Controller
 *
 * Read-only access to the topics/pages eNotes module for students - a topic is visible
 * once published if the student is enrolled in its department, and (when the topic
 * targets a specific class) the student's class in that department matches.
 */
class ENoteController extends Controller
{
    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    protected function getCurrentUserId(): ?int
    {
        return $_SESSION['user_id'] ?? null;
    }

    private function getStudentId(): ?int
    {
        $userId = $this->getCurrentUserId();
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
     * Marks a topic as read for engagement analytics (Teacher/HOD/Admin engagement dashboards) -
     * simple "opened at least once" tracking, not a real reading-position tracker, per the scope
     * decision in the engagement-analytics plan. percentage_completed is set to 100 on first open
     * and never revisited; a second open just refreshes last_read_at.
     */
    private function recordRead($db, int $topicId, int $studentId): void
    {
        $stmt = $db->prepare(
            "INSERT INTO enote_progress (topic_id, student_id, percentage_completed, last_read_at, completed_at)
             VALUES (:topic_id, :student_id, 100, NOW(), NOW())
             ON DUPLICATE KEY UPDATE last_read_at = NOW()"
        );
        $stmt->execute(['topic_id' => $topicId, 'student_id' => $studentId]);
    }

    /**
     * TEMPORARY diagnostic logging for verifying AI Tutor's shared cache actually skips
     * Gemini/ElevenLabs on a cache hit - remove once confirmed in production.
     */
    private function logTutorCacheEvent(string $line): void
    {
        $dir = __DIR__ . '/../../../storage/logs/';
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }
        error_log('[' . date('Y-m-d H:i:s') . '] ' . $line . PHP_EOL, 3, $dir . 'ai_tutor.log');
    }

    /**
     * Decode the stored learning_outcomes JSON column back into a plain array for the API
     * response.
     */
    private function decodeLearningOutcomes(array $topic): array
    {
        $topic['learning_outcomes'] = !empty($topic['learning_outcomes'])
            ? (json_decode($topic['learning_outcomes'], true) ?: [])
            : [];
        return $topic;
    }

    /**
     * Visibility rule shared by index() and show(): the topic must be published, and the
     * student must have a department enrollment matching the topic's department where,
     * if the topic targets a specific class, that enrollment's class also matches.
     */
    public static function visibilityClause(): string
    {
        $classAccessOverride = IndependentStudentAccess::classAccessOverrideSql(\eSpace\Config\Database::getInstance());
        return "et.status = 'published' AND et.deleted_at IS NULL AND EXISTS (
            SELECT 1 FROM student_department_enrollments sde
            LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
            WHERE sde.student_id = :student_id
              AND sde.department_id = et.department_id
              AND sde.deleted_at IS NULL
              AND sde.status = 'active'
              AND (
                (et.class_id IS NULL AND et.class_group_name IS NULL)
                OR sde.class_id = et.class_id
                OR (et.class_group_name IS NOT NULL AND sde_c.name = et.class_group_name)
                {$classAccessOverride}
              )
              AND et.published_at <= COALESCE(sde.end_date, NOW())
        ) AND NOT EXISTS (
            SELECT 1 FROM student_teacher_enrollments ste
            WHERE ste.student_id = :student_id_te
              AND ste.teacher_id = et.teacher_id
              AND ste.department_id = et.department_id
              AND ste.status = 'withdrawn'
        )";
    }

    /**
     * The same lesson reaching a student twice (same department, subject and title - e.g. two
     * teachers each publishing it, or one topic for the stream and another for "All Streams")
     * is shown once: the copy the student has been reading, otherwise the one published first.
     * Keeps the list's order.
     */
    private function withoutRepeats(array $topics): array
    {
        $keep = [];
        foreach ($topics as $i => $t) {
            $key = $t['department_id'] . '|' . $t['subject_id'] . '|' . ENoteDuplicateGuard::normalize((string) $t['title']);
            if (!isset($keep[$key])) {
                $keep[$key] = $i;
                continue;
            }
            $cur = $topics[$keep[$key]];
            $better = ($t['progress_last_read_at'] ?? null) !== null && (($cur['progress_last_read_at'] ?? null) === null || $t['progress_last_read_at'] > $cur['progress_last_read_at'])
                || (($t['progress_last_read_at'] ?? null) === null && ($cur['progress_last_read_at'] ?? null) === null && (string) $t['published_at'] < (string) $cur['published_at']);
            if ($better) {
                $keep[$key] = $i;
            }
        }
        $kept = array_flip($keep);
        return array_values(array_filter($topics, fn ($i) => isset($kept[$i]), ARRAY_FILTER_USE_KEY));
    }

    /**
     * Get all eNote topics visible to the student
     * GET /student/enotes/topics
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
        ENoteAssessmentReach::backfillOnce($db);

        $where = [$this->visibilityClause()];
        $params = ['student_id' => $studentId, 'student_id_te' => $studentId, 'student_id_prog' => $studentId, 'student_id_pv1' => $studentId, 'student_id_pv2' => $studentId];

        if (!empty($search)) {
            // Non-emulated PDO prepares (this app's ATTR_EMULATE_PREPARES => false) can't reuse
            // one named placeholder twice in the same query - two separate ones bound to the
            // same value instead.
            $where[] = '(et.title LIKE :search1 OR et.description LIKE :search2)';
            $params['search1'] = "%{$search}%";
            $params['search2'] = "%{$search}%";
        }

        if (!empty($subjectId)) {
            $where[] = 'et.subject_id = :subject_id';
            $params['subject_id'] = $subjectId;
        }

        $whereClause = implode(' AND ', $where);

        // shelf order: the teacher's own, else the syllabus (frontend utils/shelfOrder.ts)
        \eSpace\App\Utils\ENoteShelf::ensureSchema($db);
        $shelfColumns = \eSpace\App\Utils\ENoteShelf::columns('et');

        $sql = "SELECT et.id, et.title, et.description, et.learning_outcomes, et.subject_id, et.class_id, et.department_id, et.total_pages,
                       et.estimated_reading_time, et.published_at, et.created_at, et.cover_design, {$shelfColumns},
                       GREATEST(et.updated_at, COALESCE((SELECT MAX(vp.updated_at) FROM enote_pages vp WHERE vp.topic_id = et.id), et.updated_at)) AS content_version,
                       s.name as subject_name, s.code as subject_code,
                       t.first_name as teacher_first_name, t.last_name as teacher_last_name,
                       prog.current_page_id AS resume_page_id, prog.pages_completed AS pages_reached,
                       prog.percentage_completed AS progress_percent, prog.completed_at AS progress_completed_at,
                       prog.last_read_at AS progress_last_read_at,
                       (SELECT COALESCE(SUM(pv.seconds), 0) FROM enote_page_views pv WHERE pv.topic_id = et.id AND pv.student_id = :student_id_pv1) AS reading_seconds,
                       (SELECT MIN(pv.first_viewed_at) FROM enote_page_views pv WHERE pv.topic_id = et.id AND pv.student_id = :student_id_pv2) AS first_read_at,
                       (SELECT COUNT(*) FROM enote_pages rp
                         INNER JOIN enote_pages cp ON cp.id = prog.current_page_id
                         WHERE rp.topic_id = et.id AND rp.is_active = 1 AND rp.deleted_at IS NULL
                           AND rp.order_number <= cp.order_number) AS resume_page_number,
                       (SELECT COUNT(*) FROM enote_pages ap
                         WHERE ap.topic_id = et.id AND ap.is_active = 1 AND ap.deleted_at IS NULL) AS active_pages
                FROM enote_topics et
                LEFT JOIN subjects s ON et.subject_id = s.id
                LEFT JOIN teachers t ON et.teacher_id = t.id
                LEFT JOIN enote_progress prog ON prog.topic_id = et.id AND prog.student_id = :student_id_prog
                WHERE {$whereClause}
                ORDER BY et.published_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $topics = $this->withoutRepeats(array_map([$this, 'decodeLearningOutcomes'], $stmt->fetchAll()));

        $this->success(['topics' => $topics, 'subjects' => $this->enrolledSubjects($db, $studentId)]);
    }

    /**
     * Where the student is in a topic - the page they're on, saved as they turn pages, so the
     * shelf can offer "Continue reading" next time instead of starting over.
     * POST /student/enotes/topics/{id}/progress   { page_id }
     */
    public function saveProgress($id): void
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
        $pageId = (int) ($this->input('page_id') ?? 0);
        $db = $this->getDb();

        $whereClause = $this->visibilityClause();
        $stmt = $db->prepare("SELECT et.id FROM enote_topics et WHERE et.id = :id AND {$whereClause}");
        $stmt->execute(['id' => $id, 'student_id' => $studentId, 'student_id_te' => $studentId]);
        if (!$stmt->fetch()) {
            $this->notFound('Topic not found or not accessible');
            return;
        }

        $stmt = $db->prepare(
            "SELECT p.id,
                    (SELECT COUNT(*) FROM enote_pages rp
                      WHERE rp.topic_id = p.topic_id AND rp.is_active = 1 AND rp.deleted_at IS NULL
                        AND rp.order_number <= p.order_number) AS page_number
             FROM enote_pages p
             WHERE p.id = :page_id AND p.topic_id = :topic_id AND p.is_active = 1 AND p.deleted_at IS NULL"
        );
        $stmt->execute(['page_id' => $pageId, 'topic_id' => $id]);
        $page = $stmt->fetch();
        if (!$page) {
            $this->validationError(['page_id' => 'Not a page of this topic']);
            return;
        }

        $number = (int) $page['page_number'];
        // A two-page spread shows the next page too: reaching it counts as reaching the page after
        $reached = $number;
        $seenPageId = (int) ($this->input('seen_page_id') ?? 0);
        if ($seenPageId && $seenPageId !== $pageId) {
            $stmt->execute(['page_id' => $seenPageId, 'topic_id' => $id]);
            $seen = $stmt->fetch();
            if ($seen) {
                $reached = max($reached, (int) $seen['page_number']);
            }
        }
        $db->prepare(
            "INSERT INTO enote_progress (topic_id, student_id, current_page_id, pages_completed, last_read_at)
             VALUES (:topic_id, :student_id, :page_id, :pages, NOW())
             ON DUPLICATE KEY UPDATE current_page_id = :page_id_update,
                                     pages_completed = GREATEST(pages_completed, :pages_update),
                                     last_read_at = NOW()"
        )->execute([
            'topic_id' => $id,
            'student_id' => $studentId,
            'page_id' => $pageId,
            'pages' => $reached,
            'page_id_update' => $pageId,
            'pages_update' => $reached,
        ]);

        // Reading analytics: one more view of this page, and the time spent on the page before it
        // (capped - a page left open isn't reading)
        try {
            $db->prepare(
                "INSERT INTO enote_page_views (page_id, student_id, topic_id) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE views = views + 1, last_viewed_at = NOW()"
            )->execute([$pageId, $studentId, $id]);
            $prevPageId = (int) ($this->input('prev_page_id') ?? 0);
            $prevSeconds = max(0, min(600, (int) ($this->input('prev_seconds') ?? 0)));
            if ($prevPageId && $prevPageId !== $pageId && $prevSeconds > 0) {
                $db->prepare(
                    "UPDATE enote_page_views SET seconds = seconds + ? WHERE page_id = ? AND student_id = ? AND topic_id = ?"
                )->execute([$prevSeconds, $prevPageId, $studentId, $id]);
            }
        } catch (\PDOException $e) {
            // migration 103 not run yet
        }

        // Reading counts towards the student's learning streak
        \eSpace\App\Services\RewardService::recordLearningDay($studentId);
        $this->success(['page_id' => $pageId, 'page_number' => $number], 'Progress saved');
    }

    /**
     * Get a single topic with its pages
     * GET /student/enotes/topics/{id}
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
        ENoteAssessmentReach::backfillOnce($db);

        $whereClause = $this->visibilityClause();

        $sql = "SELECT et.id, et.title, et.description, et.learning_outcomes, et.subject_id, et.class_id, et.total_pages,
                       et.estimated_reading_time, et.published_at, et.created_at, et.narration_voice, et.cover_design, et.page_style,
                       GREATEST(et.updated_at, COALESCE((SELECT MAX(vp.updated_at) FROM enote_pages vp WHERE vp.topic_id = et.id), et.updated_at)) AS content_version,
                       s.name as subject_name, s.code as subject_code,
                       t.first_name as teacher_first_name, t.last_name as teacher_last_name
                FROM enote_topics et
                LEFT JOIN subjects s ON et.subject_id = s.id
                LEFT JOIN teachers t ON et.teacher_id = t.id
                WHERE et.id = :id AND {$whereClause}";

        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $id, 'student_id' => $studentId, 'student_id_te' => $studentId]);
        $topic = $stmt->fetch();

        if (!$topic) {
            $this->notFound('Topic not found or not accessible');
            return;
        }

        $topic = $this->decodeLearningOutcomes($topic);
        $this->recordRead($db, $id, $studentId);

        // How far they have really read (recordRead's percentage only says "opened")
        $stmt = $db->prepare("SELECT pages_completed FROM enote_progress WHERE topic_id = ? AND student_id = ?");
        $stmt->execute([$id, $studentId]);
        $topic['pages_reached'] = (int) $stmt->fetchColumn();

        $stmt = $db->prepare(
            "SELECT id, title, content, order_number FROM enote_pages
             WHERE topic_id = :topic_id AND is_active = 1 AND deleted_at IS NULL
             ORDER BY order_number ASC"
        );
        $stmt->execute(['topic_id' => $id]);
        $pages = $stmt->fetchAll();

        $previewService = new \eSpace\App\Services\StudentModulePreviewService();
        $topic['pages'] = $previewService->attachNarrationAudio($pages, $topic['narration_voice']);
        // A duplicated topic's copies share its LOA/AOI (see ENoteAssessmentReach)
        $groupIds = ENoteAssessmentReach::groupTopicIds($db, $id);
        $topic['pages'] = $this->attachPageLinkedAssignments($db, $topic['pages'], $studentId, $groupIds);
        $topic['pages'] = \eSpace\App\Services\ENotePageLabs::attach($db, $topic['pages']);

        $topic['linked_assignment'] = $this->getLinkedAssignment($db, $groupIds, $studentId);

        $this->success($topic);
    }

    /**
     * A published assignment linked to this topic (Teacher\AssignmentController's
     * enote_topic_id) that's currently visible to this student - same eligibility rule
     * Student\AssignmentController::index() uses (enrolled in the assignment's department/class,
     * within the enrollment's date window, not withdrawn from that teacher), scoped down to just
     * this one topic instead of the student's whole list. Powers the "Attempt Assessment"
     * quick-link the reader offers once a student finishes reading the topic. Null if there's no
     * linked assignment, or one exists but isn't (yet, or any longer) visible to this student.
     * One set on another copy of the topic ($groupTopicIds, this topic first) counts too.
     * @param int[] $groupTopicIds
     */
    private function getLinkedAssignment($db, array $groupTopicIds, int $studentId): ?array
    {
        $topicIn = implode(',', array_map('intval', $groupTopicIds));
        $sql = "SELECT a.id, a.title, a.due_date, a.assessment_category,
                       COALESCE(NULLIF(sub.status, ''), 'new') as submission_status, sub.id AS submission_id
                FROM assignments a
                INNER JOIN subjects s ON a.subject_id = s.id
                LEFT JOIN assignment_submissions sub ON sub.id = (
                    SELECT s2.id FROM assignment_submissions s2
                    WHERE s2.assignment_id = a.id AND s2.student_id = :student_id_sub
                    ORDER BY s2.attempt_number DESC, s2.id DESC
                    LIMIT 1
                )
                WHERE a.enote_topic_id IN ({$topicIn})
                AND a.enote_page_id IS NULL
                AND a.status = 'published'
                AND a.deleted_at IS NULL" . AssignmentRemoval::open() . "
                AND (a.open_at IS NULL OR a.open_at <= NOW())
                AND EXISTS (
                    SELECT 1 FROM student_department_enrollments sde
                    LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                    WHERE sde.student_id = :student_id_enroll
                      AND (
                        sde.class_id = a.class_id
                        OR (a.class_group_name IS NOT NULL AND sde_c.name = a.class_group_name)
                        OR EXISTS (SELECT 1 FROM assignment_classes ac WHERE ac.assignment_id = a.id AND ac.class_id = sde.class_id)
                      )
                      AND sde.department_id = s.department_id
                      AND sde.deleted_at IS NULL
                      AND sde.status = 'active'
                      AND COALESCE(a.published_at, a.created_at) BETWEEN LEAST(sde.start_date, COALESCE((SELECT ay_w.start_date FROM academic_years ay_w WHERE ay_w.name = sde.academic_year AND ay_w.deleted_at IS NULL LIMIT 1), sde.start_date)) AND COALESCE(sde.end_date, NOW())
                )
                AND NOT EXISTS (
                    SELECT 1 FROM student_teacher_enrollments ste
                    WHERE ste.student_id = :student_id_te
                      AND ste.teacher_id = a.teacher_id
                      AND ste.department_id = s.department_id
                      AND ste.status = 'withdrawn'
                )
                ORDER BY a.enote_topic_id = :topic_id DESC, a.created_at DESC
                LIMIT 1";

        $stmt = $db->prepare($sql);
        $stmt->execute(['topic_id' => (int) $groupTopicIds[0], 'student_id_sub' => $studentId, 'student_id_enroll' => $studentId, 'student_id_te' => $studentId]);
        $assignment = $stmt->fetch();
        return $assignment ?: null;
    }

    /**
     * The per-page counterpart of getLinkedAssignment() - a published, currently-visible Learning
     * Outcome Assessment (Teacher\AssignmentController's enote_page_id) for each page in one
     * batch, using the same eligibility rule (enrolled, within the enrollment window, not
     * withdrawn from that teacher). Powers ENotePreview.vue's per-page "Ignore/Attempt" prompt
     * when a student finishes reading a page that has one attached. An LOA set on the same page
     * (by order_number) of another copy of the topic ($groupTopicIds, this topic first) counts too.
     * @param int[] $groupTopicIds
     */
    private function attachPageLinkedAssignments($db, array $pages, int $studentId, array $groupTopicIds): array
    {
        if (empty($pages)) {
            return $pages;
        }

        $placeholders = implode(',', array_fill(0, count($groupTopicIds), '?'));

        $sql = "SELECT a.id, a.title, a.due_date, lp.order_number,
                       elo.learning_outcome_id, elo2.learning_outcome AS learning_outcome_label,
                       COALESCE(NULLIF(sub.status, ''), 'new') as submission_status, sub.id AS submission_id
                FROM assignments a
                INNER JOIN subjects s ON a.subject_id = s.id
                INNER JOIN enote_pages lp ON lp.id = a.enote_page_id AND lp.deleted_at IS NULL
                LEFT JOIN assignment_learning_outcomes elo ON elo.assignment_id = a.id
                LEFT JOIN enote_learning_outcomes elo2 ON elo2.id = elo.learning_outcome_id
                LEFT JOIN assignment_submissions sub ON sub.id = (
                    SELECT s2.id FROM assignment_submissions s2
                    WHERE s2.assignment_id = a.id AND s2.student_id = ?
                    ORDER BY s2.attempt_number DESC, s2.id DESC
                    LIMIT 1
                )
                WHERE lp.topic_id IN ({$placeholders})
                AND a.status = 'published'
                AND a.deleted_at IS NULL" . AssignmentRemoval::open() . "
                AND (a.open_at IS NULL OR a.open_at <= NOW())
                AND EXISTS (
                    SELECT 1 FROM student_department_enrollments sde
                    LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                    WHERE sde.student_id = ?
                      AND (
                        sde.class_id = a.class_id
                        OR (a.class_group_name IS NOT NULL AND sde_c.name = a.class_group_name)
                        OR EXISTS (SELECT 1 FROM assignment_classes ac WHERE ac.assignment_id = a.id AND ac.class_id = sde.class_id)
                      )
                      AND sde.department_id = s.department_id
                      AND sde.deleted_at IS NULL
                      AND sde.status = 'active'
                      AND COALESCE(a.published_at, a.created_at) BETWEEN LEAST(sde.start_date, COALESCE((SELECT ay_w.start_date FROM academic_years ay_w WHERE ay_w.name = sde.academic_year AND ay_w.deleted_at IS NULL LIMIT 1), sde.start_date)) AND COALESCE(sde.end_date, NOW())
                )
                AND NOT EXISTS (
                    SELECT 1 FROM student_teacher_enrollments ste
                    WHERE ste.student_id = ?
                      AND ste.teacher_id = a.teacher_id
                      AND ste.department_id = s.department_id
                      AND ste.status = 'withdrawn'
                )
                ORDER BY lp.topic_id = ? ASC, a.id ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute([$studentId, ...$groupTopicIds, $studentId, $studentId, (int) $groupTopicIds[0]]);

        // keyed by page position - this topic's own LOA (ordered last) wins over a copy's
        $byPage = [];
        foreach ($stmt->fetchAll() as $row) {
            $byPage[(int) $row['order_number']] = [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'due_date' => $row['due_date'],
                'learning_outcome_label' => $row['learning_outcome_label'],
                'submission_status' => $row['submission_status'],
                'submission_id' => $row['submission_id'] !== null ? (int) $row['submission_id'] : null,
            ];
        }

        foreach ($pages as &$page) {
            $page['linked_assignment'] = $byPage[(int) $page['order_number']] ?? null;
        }
        unset($page);

        return $pages;
    }

    /**
     * AI Tutor: generate (or reuse cached) a paragraph-by-paragraph walkthrough of a page - one
     * short spoken explanation per paragraph, in order, so the frontend can play/highlight each
     * paragraph in turn. Distinct from the word-for-word Read Aloud narration (see
     * Teacher\ENoteController::generatePageNarration). Cached per (page, paragraph, voice) with a
     * per-paragraph content-hash staleness check, so editing one paragraph only invalidates that
     * paragraph; pass force=true (the "Explain Again" control) to bypass the cache entirely.
     * POST /student/enotes/pages/{pageId}/tutor-explain
     */
    public function tutorExplain($pageId): void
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

        $pageId = (int) $pageId;
        $force = (bool) ($this->input('force') ?? false);

        $db = $this->getDb();
        $whereClause = $this->visibilityClause();

        $stmt = $db->prepare(
            "SELECT ep.id, ep.content, et.title AS topic_title, et.narration_voice, et.department_id,
                    s.name AS subject_name
             FROM enote_pages ep
             INNER JOIN enote_topics et ON ep.topic_id = et.id
             LEFT JOIN subjects s ON et.subject_id = s.id
             WHERE ep.id = :page_id AND ep.is_active = 1 AND ep.deleted_at IS NULL AND {$whereClause}"
        );
        $stmt->execute(['page_id' => $pageId, 'student_id' => $studentId, 'student_id_te' => $studentId]);
        $page = $stmt->fetch();

        if (!$page) {
            $this->notFound('Page not found or not accessible');
            return;
        }

        $blocks = \eSpace\App\Utils\HtmlBlockSplitter::split($page['content']);
        if (empty($blocks)) {
            $this->error('This page has no paragraphs for the AI Tutor to walk through.', 422);
            return;
        }

        $stmt = $db->prepare(
            "SELECT c.level FROM student_department_enrollments sde
             LEFT JOIN classes c ON sde.class_id = c.id
             WHERE sde.student_id = :student_id AND sde.department_id = :department_id AND sde.deleted_at IS NULL AND sde.status = 'active'
             LIMIT 1"
        );
        $stmt->execute(['student_id' => $studentId, 'department_id' => $page['department_id']]);
        $enrollment = $stmt->fetch();
        $classLevel = $enrollment['level'] ?? null;

        $voice = $page['narration_voice'] ?: \eSpace\App\Services\ElevenLabsTTSService::VOICES[0];
        $hashes = array_map(fn($b) => hash('sha256', $b['text']), $blocks);

        // Every paragraph must have a fresh cached row for this to count as "fully cached" -
        // otherwise even a single edited/new paragraph would silently serve stale/missing audio.
        $cacheLookup = function () use ($db, $pageId, $voice) {
            $stmt = $db->prepare(
                "SELECT paragraph_index, explanation_text, audio_path, content_hash, updated_at
                 FROM enote_page_tutor_explanations WHERE page_id = :page_id AND voice = :voice"
            );
            $stmt->execute(['page_id' => $pageId, 'voice' => $voice]);
            $byIndex = [];
            foreach ($stmt->fetchAll() as $row) {
                $byIndex[(int) $row['paragraph_index']] = $row;
            }
            return $byIndex;
        };

        $buildResponseFromCache = function (array $byIndex) use ($blocks, $hashes) {
            $result = [];
            foreach ($blocks as $i => $block) {
                $row = $byIndex[$i] ?? null;
                if (!$row || $row['content_hash'] !== $hashes[$i]) {
                    return null;
                }
                $result[] = [
                    'paragraph_index' => $i,
                    'explanation_text' => $row['explanation_text'],
                    'audio_path' => $row['audio_path'],
                    'generated_at' => $row['updated_at'],
                ];
            }
            return $result;
        };

        if (!$force) {
            $ready = $buildResponseFromCache($cacheLookup());
            if ($ready !== null) {
                $this->logTutorCacheEvent("AI TUTOR: CACHE HIT - note_id {$pageId}");
                $this->success(['voice' => $voice, 'cached' => true, 'blocks' => $ready]);
                return;
            }
        }

        // Shared cache means many students can hit an uncached (or just-edited) page at once.
        // Without a lock, all of them would call Gemini + ElevenLabs in parallel - wasteful and
        // expensive at 3,000+ students. GET_LOCK is a MySQL session-scoped advisory lock: the
        // first request to arrive generates the whole paragraph batch while everyone else blocks
        // here (up to $lockTimeout seconds) and, once released, re-checks the cache the first
        // generator just filled instead of generating themselves. MySQL auto-releases the lock if
        // this connection ever dies mid-request, so a crash here can't wedge the lock open.
        $lockName = "ai_tutor_page_{$pageId}_{$voice}";
        $lockTimeout = 45;

        $stmt = $db->prepare('SELECT GET_LOCK(:name, :timeout) AS acquired');
        $stmt->execute(['name' => $lockName, 'timeout' => $lockTimeout]);
        $lockRow = $stmt->fetch();
        $lockAcquired = $lockRow && (int) $lockRow['acquired'] === 1;

        if (!$lockAcquired) {
            $this->error('AI Tutor is preparing this walkthrough for another student right now. Please try again in a few seconds.', 503);
            return;
        }

        // Controller::success()/error() call exit() directly, so a try/finally here would never
        // run - the lock must be released explicitly before every response below, not deferred.
        $releaseLock = function () use ($db, $lockName) {
            $stmt = $db->prepare('SELECT RELEASE_LOCK(:name)');
            $stmt->execute(['name' => $lockName]);
        };

        if (!$force) {
            // Double-checked: whoever held the lock before us may have just finished generating.
            $ready = $buildResponseFromCache($cacheLookup());
            if ($ready !== null) {
                $releaseLock();
                $this->logTutorCacheEvent("AI TUTOR: CACHE HIT - note_id {$pageId} (post-lock, another request just generated it)");
                $this->success(['voice' => $voice, 'cached' => true, 'blocks' => $ready]);
                return;
            }
        }

        $this->logTutorCacheEvent("AI TUTOR: CACHE MISS - generating note_id {$pageId}");

        $gemini = new \eSpace\App\Services\GeminiExplanationService();
        $tts = new \eSpace\App\Services\ElevenLabsTTSService();

        try {
            $texts = array_column($blocks, 'text');
            $explanations = $gemini->explainParagraphs($texts, $page['topic_title'], $page['subject_name'] ?? '', $classLevel);

            $audioByIndex = [];
            foreach ($explanations as $i => $explanation) {
                // $explanation keeps its **key point** marker (the frontend highlights it in red);
                // strip it before speech so the audio never reads out literal asterisks.
                $spokenText = preg_replace('/\*\*(.+?)\*\*/s', '$1', $explanation) ?? $explanation;
                $speechText = $tts->htmlToSpeechText($spokenText);
                $audioByIndex[$i] = $tts->synthesize($speechText, $voice);
            }
        } catch (\RuntimeException $e) {
            $releaseLock();
            $this->error($e->getMessage(), 502);
            return;
        }

        $uploadDir = __DIR__ . '/../../../public/uploads/enote-tutor/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $existingByIndex = $cacheLookup();
        $result = [];

        foreach ($explanations as $i => $explanation) {
            $filename = "tutor_{$pageId}_{$i}_{$voice}_" . bin2hex(random_bytes(6)) . '.mp3';
            $filepath = $uploadDir . $filename;

            if (file_put_contents($filepath, $audioByIndex[$i]) === false) {
                $releaseLock();
                $this->serverError('Failed to save explanation audio');
                return;
            }

            $audioUrl = '/uploads/enote-tutor/' . $filename;

            // Delete the old audio file for this (page, paragraph, voice) before overwriting the
            // row, so regenerating doesn't leak orphaned mp3s on disk.
            $existing = $existingByIndex[$i] ?? null;
            if ($existing) {
                $oldPath = __DIR__ . '/../../../public' . $existing['audio_path'];
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            $stmt = $db->prepare(
                "INSERT INTO enote_page_tutor_explanations
                    (page_id, paragraph_index, voice, explanation_text, audio_path, content_hash, created_at, updated_at)
                 VALUES (:page_id, :paragraph_index, :voice, :explanation_text, :audio_path, :content_hash, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE explanation_text = :explanation_text2, audio_path = :audio_path2, content_hash = :content_hash2, updated_at = NOW()"
            );
            $stmt->execute([
                'page_id' => $pageId,
                'paragraph_index' => $i,
                'voice' => $voice,
                'explanation_text' => $explanation,
                'audio_path' => $audioUrl,
                'content_hash' => $hashes[$i],
                'explanation_text2' => $explanation,
                'audio_path2' => $audioUrl,
                'content_hash2' => $hashes[$i],
            ]);

            $result[] = [
                'paragraph_index' => $i,
                'explanation_text' => $explanation,
                'audio_path' => $audioUrl,
                'generated_at' => date('Y-m-d H:i:s'),
            ];
        }

        $releaseLock();

        $this->success(['voice' => $voice, 'cached' => false, 'blocks' => $result]);
    }

    /**
     * Every subject the student is enrolled in (the subjects of their departments), so the shelf
     * page can show an empty docket for a subject that has no books/topics yet.
     */
    private function enrolledSubjects($db, int $studentId): array
    {
        $stmt = $db->prepare(
            "SELECT DISTINCT s.id, s.name, s.code
             FROM subjects s
             INNER JOIN student_department_enrollments sde ON sde.department_id = s.department_id
             WHERE sde.student_id = :student_id AND sde.deleted_at IS NULL AND sde.status = 'active' AND s.deleted_at IS NULL
             ORDER BY s.name"
        );
        $stmt->execute(['student_id' => $studentId]);
        return $stmt->fetchAll();
    }
}
