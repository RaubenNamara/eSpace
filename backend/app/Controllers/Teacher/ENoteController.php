<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Services\ENotePageHistory;
use eSpace\App\Controllers\Controller;
use eSpace\App\Services\NotificationService;
use eSpace\App\Services\ENoteDuplicateGuard;
use eSpace\App\Services\ENoteAssessmentReach;
use eSpace\App\Utils\HtmlSanitizer;

/**
 * Teacher eNotes Controller
 * 
 * Handles eNotes topic and page management for teachers.
 * Topics are automatically assigned to the teacher's department.
 */
class ENoteController extends Controller
{
    /**
     * Get database instance
     */
    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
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
     * The topics this teacher may change: their own - and, when their HOD allows it, every topic in
     * that department. Bound to :teacher_id (or the given placeholder). See Services/DepartmentContent.
     */
    private function editableSql(string $alias = '', string $placeholder = ':teacher_id'): string
    {
        return \eSpace\App\Services\DepartmentContent::editable($alias, 'teacher_id', $placeholder, (int) $this->getTeacherId());
    }

    /** The topics this teacher may open: the editable ones, plus every topic in their department (read only) */
    private function viewableSql(string $alias = '', string $placeholder = ':teacher_id'): string
    {
        return \eSpace\App\Services\DepartmentContent::viewable($alias, 'teacher_id', $placeholder, (int) $this->getTeacherId(), $this->getTeacherDepartmentId());
    }

    /**
     * A class belongs to the teacher's department either because a student is actively enrolled
     * there, OR because admin has authored curriculum for some subject in this department
     * targeting that class - curriculum and enrollment are entered independently and can
     * legitimately be out of sync (see Teacher\ENoteCurriculumController's class docblock), so a
     * teacher must be able to create an eNote topic for a class the moment its curriculum exists,
     * not only once enrollment has caught up. Broader than (a superset of)
     * Controller::classBelongsToDepartment() - never narrower - so nothing that worked before
     * stops working.
     */
    private function classBelongsToDepartmentOrCurriculum(int $classId, int $departmentId): bool
    {
        $stmt = $this->getDb()->prepare(
            "SELECT 1 FROM classes c
             WHERE c.id = :class_id AND c.deleted_at IS NULL
               AND (
                 EXISTS (SELECT 1 FROM student_department_enrollments se WHERE se.class_id = c.id AND se.department_id = :dept1 AND se.deleted_at IS NULL)
                 OR EXISTS (SELECT 1 FROM enote_curriculum_topics ct INNER JOIN subjects s ON s.id = ct.subject_id WHERE ct.class_id = c.id AND s.department_id = :dept2 AND ct.deleted_at IS NULL)
               )
             LIMIT 1"
        );
        $stmt->execute(['class_id' => $classId, 'dept1' => $departmentId, 'dept2' => $departmentId]);
        return (bool) $stmt->fetchColumn();
    }

    /** The "All Streams" (class_group_name) equivalent of classBelongsToDepartmentOrCurriculum(). */
    private function classGroupBelongsToDepartmentOrCurriculum(string $classGroupName, int $departmentId): bool
    {
        $stmt = $this->getDb()->prepare(
            "SELECT 1 FROM classes c
             WHERE c.name = :class_group_name AND c.deleted_at IS NULL
               AND (
                 EXISTS (SELECT 1 FROM student_department_enrollments se WHERE se.class_id = c.id AND se.department_id = :dept1 AND se.deleted_at IS NULL)
                 OR EXISTS (SELECT 1 FROM enote_curriculum_topics ct INNER JOIN subjects s ON s.id = ct.subject_id WHERE ct.class_id = c.id AND s.department_id = :dept2 AND ct.deleted_at IS NULL)
               )
             LIMIT 1"
        );
        $stmt->execute(['class_group_name' => $classGroupName, 'dept1' => $departmentId, 'dept2' => $departmentId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Mirrors Controller::resolveClassTarget() exactly, but checks department-ownership of the
     * class via classBelongsToDepartmentOrCurriculum()/classGroupBelongsToDepartmentOrCurriculum()
     * instead of requiring live student enrollment - see those methods' docblocks for why.
     * @return array{ok: bool, class_id: ?int, class_group_name: ?string, message: ?string}
     */
    private function resolveClassTargetForNotes(array $data, int $departmentId, bool $required = true): array
    {
        $scope = $data['scope'] ?? (($data['class_group_name'] ?? '') !== '' ? 'all_streams' : 'stream');
        $classGroupName = trim((string) ($data['class_group_name'] ?? ''));
        $classId = $data['class_id'] ?? null;
        $classId = ($classId === '' || $classId === null) ? null : (int) $classId;

        if ($scope === 'all_streams' || ($classGroupName !== '' && $classId === null)) {
            if ($classGroupName === '') {
                return ['ok' => false, 'class_id' => null, 'class_group_name' => null, 'message' => 'class_group_name is required for scope=all_streams'];
            }
            if (!$this->classGroupBelongsToDepartmentOrCurriculum($classGroupName, $departmentId)) {
                return ['ok' => false, 'class_id' => null, 'class_group_name' => null, 'message' => 'That class level has no presence in your department'];
            }
            return ['ok' => true, 'class_id' => null, 'class_group_name' => $classGroupName, 'message' => null];
        }

        if ($classId === null) {
            if ($required) {
                return ['ok' => false, 'class_id' => null, 'class_group_name' => null, 'message' => 'A class or "All Streams" selection is required'];
            }
            return ['ok' => true, 'class_id' => null, 'class_group_name' => null, 'message' => null];
        }

        if (!$this->classBelongsToDepartmentOrCurriculum($classId, $departmentId)) {
            return ['ok' => false, 'class_id' => null, 'class_group_name' => null, 'message' => 'Class not found in your department'];
        }

        return ['ok' => true, 'class_id' => $classId, 'class_group_name' => null, 'message' => null];
    }

    /**
     * Decode the stored learning_outcomes JSON column back into a plain array for the API
     * response (single topic row, e.g. from show()/create()).
     */
    private function decodeLearningOutcomes(array $topic): array
    {
        $topic['learning_outcomes'] = !empty($topic['learning_outcomes'])
            ? (json_decode($topic['learning_outcomes'], true) ?: [])
            : [];
        return $topic;
    }

    /**
     * Normalize a learning-outcomes payload (expected as an array of strings, one per
     * ordered list item) into the JSON string stored in enote_topics.learning_outcomes.
     * Blank entries are dropped so removing text from an item removes it from the list.
     */
    private function sanitizeLearningOutcomes($outcomes): ?string
    {
        if (!is_array($outcomes)) {
            return null;
        }

        $cleaned = [];
        foreach ($outcomes as $outcome) {
            // without a stray full stop, dash or bullet in front (". use a word processor")
            $text = trim(preg_replace('/^[\s.,;:\-\x{2013}\x{2014}\x{2022}\x{00B7}*]+/u', '', (string) $outcome) ?? '');
            if ($text !== '') {
                $cleaned[] = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
            }
        }

        return empty($cleaned) ? null : json_encode(array_values($cleaned));
    }

    /**
     * Session-scoped active department (see Controller::getActiveDepartmentId()) - a teacher in
     * more than one department can switch this via PUT /teacher/departments/active without
     * changing their admin-set primary.
     */
    private function getTeacherDepartmentId(): ?int
    {
        return $this->getActiveDepartmentId();
    }

    /**
     * All other topic ids sharing this topic's content_group_id - the linked copies created by
     * duplicateTopic() (across other class streams) that must mirror any edit made to this
     * topic's title/competency/learning outcomes or its pages. Empty when the topic was never
     * duplicated (content_group_id is NULL) or has no siblings left.
     */
    private function getLinkedTopicIds(int $topicId, ?int $contentGroupId, int $teacherId): array
    {
        if (!$contentGroupId) {
            return [];
        }

        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT id FROM enote_topics
             WHERE content_group_id = :gid AND id != :id AND deleted_at IS NULL
               AND teacher_id = (SELECT o.teacher_id FROM enote_topics o WHERE o.id = :id2)"
        );
        $stmt->execute(['gid' => $contentGroupId, 'id' => $topicId, 'id2' => $topicId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'id'));
    }

    /**
     * Whether enote_pages has the flows_on column yet (migration 175). Until it runs, pages are
     * still made and moved as before, just never marked as flowing on from the page before.
     */
    private function hasFlowsOn(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                $has = \eSpace\App\Support\Schema::hasColumn($this->getDb(), 'enote_pages', 'flows_on');
            } catch (\PDOException $e) {
                $has = false;
            }
        }
        return $has;
    }

    /**
     * Makes room for a page at $order in a topic: every page from $order on moves down one place.
     * The highest first, so no two pages are ever at the same place on the way.
     */
    private function shiftPagesFrom(\PDO $db, int $topicId, int $order): void
    {
        $db->prepare(
            "UPDATE enote_pages SET order_number = order_number + 1
             WHERE topic_id = :topic_id AND order_number >= :from_order AND deleted_at IS NULL
             ORDER BY order_number DESC"
        )->execute(['topic_id' => $topicId, 'from_order' => $order]);
    }

    /**
     * Get dashboard statistics
     * GET /teacher/enotes/dashboard
     */
    public function dashboard(): void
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

        // Get statistics
        $stats = [
            'total' => 0,
            'draft' => 0,
            'published' => 0,
            'archived' => 0,
            'recently_updated' => []
        ];

        // Count by status
        $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft,
                    SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published,
                    SUM(CASE WHEN status = 'archived' THEN 1 ELSE 0 END) as archived
                FROM enote_topics 
                WHERE teacher_id = :teacher_id AND deleted_at IS NULL";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['teacher_id' => $teacherId]);
        $result = $stmt->fetch();

        if ($result) {
            $stats['total'] = (int) $result['total'];
            $stats['draft'] = (int) $result['draft'];
            $stats['published'] = (int) $result['published'];
            $stats['archived'] = (int) $result['archived'];
        }

        // Get recently updated topics
        $sql = "SELECT et.id, et.title, et.status, et.updated_at, s.name as subject_name, c.name as class_name
                FROM enote_topics et
                LEFT JOIN subjects s ON et.subject_id = s.id
                LEFT JOIN classes c ON et.class_id = c.id
                WHERE et.teacher_id = :teacher_id AND et.deleted_at IS NULL
                ORDER BY et.updated_at DESC
                LIMIT 5";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['teacher_id' => $teacherId]);
        $stats['recently_updated'] = $stmt->fetchAll();

        $this->success($stats);
    }

    /**
     * Get all topics for the teacher
     * GET /teacher/enotes/topics
     */
    /** The students a topic is aimed at (sde = their enrollment, sde_c = its class) */
    private const AUDIENCE_MATCH = "sde.department_id = et.department_id AND sde.deleted_at IS NULL AND sde.status = 'active'
        AND ((et.class_id IS NULL AND et.class_group_name IS NULL)
             OR sde.class_id = et.class_id
             OR (et.class_group_name IS NOT NULL AND sde_c.name = et.class_group_name))";

    /**
     * Who is reading a topic: every student it's aimed at, with how far they got. With
     * with_copies=1, the topic's linked copies in other classes/streams are included too.
     * GET /teacher/enotes/topics/{id}/readers
     */
    public function readers($id): void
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
        $stmt = $db->prepare("SELECT id, content_group_id, teacher_id FROM enote_topics WHERE id = :id AND " . $this->viewableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['id' => (int) $id, 'teacher_id' => $teacherId]);
        $topic = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$topic) {
            $this->notFound('Topic not found');
            return;
        }

        $topicIds = [(int) $topic['id']];
        if ($this->query('with_copies') && $topic['content_group_id']) {
            $stmt = $db->prepare("SELECT id FROM enote_topics WHERE content_group_id = :gid AND teacher_id = :teacher_id AND deleted_at IS NULL");
            $stmt->execute(['gid' => $topic['content_group_id'], 'teacher_id' => (int) $topic['teacher_id']]);
            $topicIds = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        }
        $in = implode(',', $topicIds);

        $stmt = $db->query(
            "SELECT st.id, st.first_name, st.last_name, st.gender,
                    CONCAT(sde_c.name, IF(sde_c.stream_name IS NULL OR sde_c.stream_name = '', '', CONCAT('-', sde_c.stream_name))) AS class_label,
                    MAX(ep.percentage_completed) AS percent, MAX(ep.last_read_at) AS last_at, MAX(ep.completed_at) AS completed_at,
                    MAX(pg.order_number) AS current_page
             FROM enote_topics et
             INNER JOIN student_department_enrollments sde ON 1 = 1
             LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
             INNER JOIN students st ON st.id = sde.student_id AND st.deleted_at IS NULL
             LEFT JOIN enote_progress ep ON ep.topic_id = et.id AND ep.student_id = st.id
             LEFT JOIN enote_pages pg ON pg.id = ep.current_page_id
             WHERE et.id IN ({$in}) AND " . self::AUDIENCE_MATCH . "
             GROUP BY st.id
             ORDER BY st.first_name, st.last_name"
        );
        $students = array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'name' => trim($row['first_name'] . ' ' . $row['last_name']),
                'gender' => $row['gender'],
                'class_label' => $row['class_label'],
                'percent' => $row['percent'] !== null ? (int) round((float) $row['percent']) : null,
                'current_page' => $row['current_page'] !== null ? (int) $row['current_page'] : null,
                'last_at' => $row['last_at'],
                'completed' => $row['completed_at'] !== null,
            ];
        }, $stmt->fetchAll(\PDO::FETCH_ASSOC));

        $this->success(['students' => $students]);
    }

    /**
     * GET /teacher/enotes/word-import
     * Whether this school lets teachers start an eNote from a Word document (Admin > Settings,
     * switched by the super admin; off by default). The document is read in the browser.
     */
    public function wordImport(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $allowed = false;
        try {
            $allowed = (bool) $this->getDb()->query('SELECT enote_word_import FROM school_settings WHERE id = 1')->fetchColumn();
        } catch (\PDOException $e) {
            // the school's database has not had migration 191 yet: off
        }
        $this->success(['allowed' => $allowed]);
    }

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

        $status = $this->query('status', '');
        $subjectId = $this->query('subject_id', '');
        $classId = $this->query('class_id', '');
        $search = $this->query('search', '');
        $page = (int) $this->query('page', 1);
        $limit = (int) $this->query('limit', 20);

        $db = $this->getDb();
        ENoteAssessmentReach::backfillOnce($db);

        // ?scope=department: the colleagues' topics in this department (read only unless this
        // teacher is a department editor - see can_edit)
        if ($this->query('scope', '') === 'department') {
            $where = ['et.department_id = ' . (int) $this->getTeacherDepartmentId(), 'et.teacher_id <> :teacher_id', 'et.deleted_at IS NULL'];
        } else {
            $where = ['et.teacher_id = :teacher_id', 'et.deleted_at IS NULL'];
        }
        $params = ['teacher_id' => $teacherId];

        if (!empty($status)) {
            $where[] = 'et.status = :status';
            $params['status'] = $status;
        }

        if (!empty($subjectId)) {
            $where[] = 'et.subject_id = :subject_id';
            $params['subject_id'] = $subjectId;
        }

        // Used by AssignmentBuilder's "link to a topic" picker to narrow to the assignment's own
        // class - a topic with no class set (class_id NULL, i.e. shared across every class taking
        // the subject) still matches any class filter, the same way it already appears to every
        // class's students in the reader.
        if (!empty($classId)) {
            $where[] = '(et.class_id = :class_id OR et.class_id IS NULL)';
            $params['class_id'] = $classId;
        }

        if (!empty($search)) {
            // Non-emulated PDO prepares (this app's ATTR_EMULATE_PREPARES => false) can't reuse
            // one named placeholder twice in the same query - two separate ones bound to the
            // same value instead.
            $where[] = '(et.title LIKE :search1 OR et.description LIKE :search2)';
            $params['search1'] = "%{$search}%";
            $params['search2'] = "%{$search}%";
        }

        $whereClause = implode(' AND ', $where);

        // Get total count
        $countSql = "SELECT COUNT(*) as total FROM enote_topics et WHERE {$whereClause}";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetch()['total'];

        // Get paginated results
        $offset = ($page - 1) * $limit;
        // with_reach=1 (the eNotes page): each topic also carries how far its audience has got -
        // the students it's aimed at, how many opened it, finished it, and the average read
        $reach = $this->query('with_reach') ? ",
                       (SELECT COUNT(DISTINCT sde.student_id) FROM student_department_enrollments sde
                        LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                        WHERE " . self::AUDIENCE_MATCH . ") AS audience,
                       (SELECT COUNT(*) FROM enote_progress ep WHERE ep.topic_id = et.id) AS readers,
                       (SELECT COUNT(*) FROM enote_progress ep WHERE ep.topic_id = et.id AND ep.completed_at IS NOT NULL) AS finished,
                       (SELECT ROUND(AVG(ep.percentage_completed)) FROM enote_progress ep WHERE ep.topic_id = et.id) AS avg_read" : '';
        // shelf order: the teacher's own (Arrange), else the syllabus
        \eSpace\App\Utils\ENoteShelf::ensureSchema($db);
        $shelfColumns = \eSpace\App\Utils\ENoteShelf::columns('et');
        $sql = "SELECT et.*, {$shelfColumns},
                       CASE WHEN " . $this->editableSql('et.', ':teacher_edit') . " THEN 1 ELSE 0 END AS can_edit,
                       TRIM(CONCAT(COALESCE(ot.first_name, ''), ' ', COALESCE(ot.last_name, ''))) AS owner_name,
                       s.name as subject_name,
                       s.code as subject_code,
                       c.name as class_name,
                       c.level as class_level,
                       c.stream_name as class_stream_name{$reach}
                FROM enote_topics et
                LEFT JOIN teachers ot ON ot.id = et.teacher_id
                LEFT JOIN subjects s ON et.subject_id = s.id
                LEFT JOIN classes c ON et.class_id = c.id
                WHERE {$whereClause}
                ORDER BY et.updated_at DESC
                LIMIT {$limit} OFFSET {$offset}";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params + ['teacher_edit' => $teacherId]);
        $topics = array_map([$this, 'decodeLearningOutcomes'], $stmt->fetchAll());

        $this->success([
            'topics' => $topics,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => ceil($total / $limit)
            ]
        ]);
    }

    /**
     * "Preview as Student" - eNotes topics exactly as a student enrolled in the given class
     * would see them (published topics scoped to this teacher's department + that class, from
     * any teacher in the department, not just this one).
     * GET /teacher/enotes/preview?class_id=
     */
    public function previewIndex(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $departmentId = $this->getTeacherDepartmentId();
        if (!$departmentId) {
            $this->error('Teacher not assigned to a department', 403);
            return;
        }

        $classId = (int) $this->query('class_id', 0);
        if (!$classId) {
            $this->validationError(['class_id' => 'class_id is required']);
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT DISTINCT c.id FROM classes c
             INNER JOIN student_department_enrollments se ON c.id = se.class_id
             WHERE c.id = :class_id AND se.department_id = :department_id
               AND se.deleted_at IS NULL AND c.deleted_at IS NULL"
        );
        $stmt->execute(['class_id' => $classId, 'department_id' => $departmentId]);
        if (!$stmt->fetch()) {
            $this->error('Class not found in your department', 403);
            return;
        }

        $service = new \eSpace\App\Services\StudentModulePreviewService();
        $this->success(['topics' => $service->getENoteTopics($departmentId, $classId)]);
    }

    /**
     * A single eNote topic (with pages) for "Preview as Student" - published-only, scoped to
     * department/class rather than teacher ownership, so any teacher's published topic in the
     * department can be previewed.
     * GET /teacher/enotes/preview/topics/{id}?class_id=
     */
    public function previewShow($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $departmentId = $this->getTeacherDepartmentId();
        if (!$departmentId) {
            $this->error('Teacher not assigned to a department', 403);
            return;
        }

        $classId = (int) $this->query('class_id', 0);
        if (!$classId) {
            $this->validationError(['class_id' => 'class_id is required']);
            return;
        }

        $service = new \eSpace\App\Services\StudentModulePreviewService();
        $topic = $service->getENoteTopicForPreview((int) $id, $departmentId, $classId);

        if (!$topic) {
            $this->notFound('Topic not found');
            return;
        }
        $topic['pages'] = \eSpace\App\Services\ENotePageLabs::attach($this->getDb(), $topic['pages'] ?? []);

        $this->success($topic);
    }

    /**
     * Get a single topic with its pages
     * GET /teacher/enotes/topics/{id}
     */
    public function show($id): void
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

        $id = (int) $id;
        $db = $this->getDb();

        // Get topic
        $sql = "SELECT et.*,
                       s.name as subject_name,
                       s.code as subject_code,
                       c.name as class_name,
                       c.level as class_level,
                       c.stream_name as class_stream_name
                FROM enote_topics et
                LEFT JOIN subjects s ON et.subject_id = s.id
                LEFT JOIN classes c ON et.class_id = c.id
                WHERE et.id = :id AND " . $this->viewableSql('et.') . " AND et.deleted_at IS NULL";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $topic = $stmt->fetch();

        if (!$topic) {
            $this->notFound('Topic not found');
            return;
        }

        $topic = $this->decodeLearningOutcomes($topic);

        // Get pages ordered by order_number
        $sql = "SELECT * FROM enote_pages
                WHERE topic_id = :topic_id AND deleted_at IS NULL
                ORDER BY order_number ASC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['topic_id' => $id]);
        $pages = $stmt->fetchAll();

        // A duplicated topic shares its LOA/AOI with every copy (see ENoteAssessmentReach), so a
        // copy shows - and edits - the same ones rather than offering to create its own
        $groupIds = ENoteAssessmentReach::groupTopicIds($db, $id);

        $topic['pages'] = $this->attachNarrations($pages);
        $topic['pages'] = $this->attachPageLinkedAssignments($topic['pages'], $teacherId, $groupIds);
        $topic['pages'] = \eSpace\App\Services\ENotePageLabs::attach($db, $topic['pages']);

        // Most recent topic-scoped assignment this teacher has linked to this topic or a copy of it
        // (AOI, or the older generic "Create Assessment" quick-link), this topic's own first, any
        // status (draft or published) - this is the teacher's own authoring view, not the gated
        // student-visible lookup Student\ENoteController::show() does. Powers the "Create/Edit
        // Assessment"/"AOI Assessment" button on the topic preview screen. enote_page_id IS NULL
        // excludes page-scoped Learning Outcome Assessments, which are surfaced per-page instead.
        $in = implode(',', array_fill(0, count($groupIds), '?'));
        $stmt = $db->prepare(
            "SELECT id, title, status FROM assignments
             WHERE enote_topic_id IN ($in) AND enote_page_id IS NULL AND teacher_id = ? AND deleted_at IS NULL
             ORDER BY enote_topic_id = ? DESC, created_at DESC LIMIT 1"
        );
        $stmt->execute([...$groupIds, $teacherId, $id]);
        $linkedAssignment = $stmt->fetch();
        $topic['linked_assignment'] = $linkedAssignment ?: null;

        $stmt = $db->prepare("SELECT 1 FROM enote_topics WHERE id = :id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $topic['can_edit'] = (bool) $stmt->fetch();

        $this->success($topic);
    }

    /**
     * Attach cached narrations (one entry per voice that's been generated) to each page, with an
     * is_stale flag when the page's content has changed since that voice's narration was made.
     */
    private function attachNarrations(array $pages): array
    {
        if (empty($pages)) {
            return $pages;
        }

        $db = $this->getDb();
        $pageIds = array_column($pages, 'id');
        $placeholders = implode(',', array_fill(0, count($pageIds), '?'));

        $stmt = $db->prepare(
            "SELECT page_id, voice, audio_path, content_hash, updated_at FROM enote_page_narrations WHERE page_id IN ({$placeholders})"
        );
        $stmt->execute($pageIds);

        $byPage = [];
        foreach ($stmt->fetchAll() as $row) {
            $byPage[(int) $row['page_id']][] = $row;
        }

        foreach ($pages as &$page) {
            $currentHash = hash('sha256', $page['content']);
            $narrations = [];
            foreach ($byPage[(int) $page['id']] ?? [] as $row) {
                $narrations[] = [
                    'voice' => $row['voice'],
                    'audio_path' => $row['audio_path'],
                    'is_stale' => $row['content_hash'] !== $currentHash,
                    'generated_at' => $row['updated_at'],
                ];
            }
            $page['narrations'] = $narrations;
        }
        unset($page);

        return $pages;
    }

    /**
     * Attach this teacher's own Learning Outcome Assessment (any status) to each page that has
     * one, batched over all pages at once. Mirrors attachNarrations()'s batching shape. Powers the
     * per-page "Learning Outcome Assessment: Create/Edit" button in ENoteBuilder.vue. An LOA set on
     * the same page (by order_number) of a copy in $groupTopicIds counts too, this topic's own
     * winning.
     * @param int[] $groupTopicIds this topic first, then its copies
     */
    private function attachPageLinkedAssignments(array $pages, int $teacherId, array $groupTopicIds): array
    {
        if (empty($pages)) {
            return $pages;
        }

        $db = $this->getDb();
        $ownTopicId = $groupTopicIds[0];
        $placeholders = implode(',', array_fill(0, count($groupTopicIds), '?'));

        $stmt = $db->prepare(
            "SELECT a.id, a.title, a.status, lp.order_number,
                    elo.learning_outcome_id, elo2.learning_outcome AS learning_outcome_label
             FROM assignments a
             INNER JOIN enote_pages lp ON lp.id = a.enote_page_id AND lp.deleted_at IS NULL
             LEFT JOIN assignment_learning_outcomes elo ON elo.assignment_id = a.id
             LEFT JOIN enote_learning_outcomes elo2 ON elo2.id = elo.learning_outcome_id
             WHERE lp.topic_id IN ({$placeholders}) AND a.teacher_id = ? AND a.deleted_at IS NULL
             ORDER BY lp.topic_id = ? ASC, a.id ASC"
        );
        $stmt->execute([...$groupTopicIds, $teacherId, $ownTopicId]);

        $byPage = [];
        foreach ($stmt->fetchAll() as $row) {
            $byPage[(int) $row['order_number']] = [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'status' => $row['status'],
                'learning_outcome_label' => $row['learning_outcome_label'],
            ];
        }

        foreach ($pages as &$page) {
            $page['linked_assignment'] = $byPage[(int) $page['order_number']] ?? null;
        }
        unset($page);

        return $pages;
    }

    /**
     * Set the AI voice used for this topic's narration (applies to every page in it)
     * PUT /teacher/enotes/topics/{id}/narration-voice
     */
    public function updateNarrationVoice($id): void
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

        $id = (int) $id;
        $data = $this->input();
        $voice = $data['voice'] ?? '';

        if (!in_array($voice, \eSpace\App\Services\ElevenLabsTTSService::VOICES, true)) {
            $this->validationError(['voice' => 'Invalid voice']);
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare("SELECT id FROM enote_topics WHERE id = :id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        if (!$stmt->fetch()) {
            $this->notFound('Topic not found');
            return;
        }

        $stmt = $db->prepare("UPDATE enote_topics SET narration_voice = :voice, updated_at = NOW() WHERE id = :id");
        $stmt->execute(['voice' => $voice, 'id' => $id]);

        $this->success(['narration_voice' => $voice], 'Narration voice updated');
    }

    /**
     * Generate (or regenerate) AI narration for a page in the given voice. Cached per
     * (page, voice) - regenerating just refreshes the cached audio and content hash for that
     * voice, it doesn't discard narrations already generated for other voices.
     * POST /teacher/enotes/pages/{pageId}/narration
     */
    public function generatePageNarration($pageId): void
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

        $pageId = (int) $pageId;
        $data = $this->input();
        $voice = $data['voice'] ?? '';

        if (!in_array($voice, \eSpace\App\Services\ElevenLabsTTSService::VOICES, true)) {
            $this->validationError(['voice' => 'Invalid voice']);
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT p.id, p.content FROM enote_pages p
             INNER JOIN enote_topics et ON p.topic_id = et.id
             WHERE p.id = :page_id AND " . $this->editableSql('et.') . " AND p.deleted_at IS NULL AND et.deleted_at IS NULL"
        );
        $stmt->execute(['page_id' => $pageId, 'teacher_id' => $teacherId]);
        $page = $stmt->fetch();

        if (!$page) {
            $this->notFound('Page not found');
            return;
        }

        $tts = new \eSpace\App\Services\ElevenLabsTTSService();

        try {
            $text = $tts->htmlToSpeechText($page['content']);
            $audio = $tts->synthesize($text, $voice);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 502);
            return;
        }

        $uploadDir = __DIR__ . '/../../../public/uploads/enote-narration/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filename = "narration_{$pageId}_{$voice}_" . bin2hex(random_bytes(6)) . '.mp3';
        $filepath = $uploadDir . $filename;

        if (file_put_contents($filepath, $audio) === false) {
            $this->serverError('Failed to save narration audio');
            return;
        }

        $contentHash = hash('sha256', $page['content']);
        $audioUrl = '/uploads/enote-narration/' . $filename;

        try {
            // Delete the old audio file for this (page, voice) before overwriting the row, so
            // regenerating doesn't leak orphaned mp3s on disk.
            $stmt = $db->prepare("SELECT audio_path FROM enote_page_narrations WHERE page_id = :page_id AND voice = :voice");
            $stmt->execute(['page_id' => $pageId, 'voice' => $voice]);
            $existing = $stmt->fetch();
            if ($existing) {
                $oldPath = __DIR__ . '/../../../public' . $existing['audio_path'];
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }

            $stmt = $db->prepare(
                "INSERT INTO enote_page_narrations (page_id, voice, audio_path, content_hash, created_at, updated_at)
                 VALUES (:page_id, :voice, :audio_path, :content_hash, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE audio_path = :audio_path2, content_hash = :content_hash2, updated_at = NOW()"
            );
            $stmt->execute([
                'page_id' => $pageId,
                'voice' => $voice,
                'audio_path' => $audioUrl,
                'content_hash' => $contentHash,
                'audio_path2' => $audioUrl,
                'content_hash2' => $contentHash,
            ]);
        } catch (\PDOException $e) {
            @unlink($filepath);
            error_log('Failed to save narration record: ' . $e->getMessage());
            $this->error('Failed to save narration', 500);
            return;
        }

        $this->success([
            'voice' => $voice,
            'audio_path' => $audioUrl,
            'is_stale' => false,
            'generated_at' => date('Y-m-d H:i:s'),
        ], 'Narration generated');
    }

    /**
     * Create a new topic
     * POST /teacher/enotes/topics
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

        // Validate required fields
        $errors = $this->validateRequired(['title', 'subject_id']);
        if (!empty($errors)) {
            $this->validationError($errors);
            return;
        }

        $db = $this->getDb();

        // Get teacher's department
        $departmentId = $this->getTeacherDepartmentId();
        if (!$departmentId) {
            $this->error('Teacher must be assigned to a department to create eNotes', 403);
            return;
        }

        // Verify subject belongs to teacher's department
        $stmt = $db->prepare("SELECT id FROM subjects WHERE id = :subject_id AND department_id = :department_id");
        $stmt->execute(['subject_id' => $data['subject_id'], 'department_id' => $departmentId]);
        if (!$stmt->fetch()) {
            $this->validationError(['subject_id' => 'Subject not found in your department']);
            return;
        }

        // Verify class/class-level is real and present in the department (individual stream or
        // "All Streams" for a class level) - see resolveClassTargetForNotes()'s docblock for why
        // this doesn't require live student enrollment the way Controller::resolveClassTarget() does.
        $classTarget = $this->resolveClassTargetForNotes($data, $departmentId);
        if (!$classTarget['ok']) {
            $this->validationError(['class_id' => $classTarget['message']]);
            return;
        }

        // Sanitize input
        $sanitizedData = [
            'title' => htmlspecialchars(trim($data['title']), ENT_QUOTES, 'UTF-8'),
            'subject_id' => (int) $data['subject_id'],
            'department_id' => $departmentId,
            'class_id' => $classTarget['class_id'],
            'class_group_name' => $classTarget['class_group_name'],
            'description' => !empty($data['description']) ? htmlspecialchars(trim($data['description']), ENT_QUOTES, 'UTF-8') : null,
            'learning_outcomes' => $this->sanitizeLearningOutcomes($data['learning_outcomes'] ?? null),
            'status' => $data['status'] ?? 'draft'
        ];

        if ($sanitizedData['status'] === 'published') {
            $clash = ENoteDuplicateGuard::conflicts($db, $departmentId, $sanitizedData['subject_id'], $sanitizedData['title'], $sanitizedData['class_id'], $sanitizedData['class_group_name']);
            if ($clash) {
                $this->error(ENoteDuplicateGuard::message($clash, $sanitizedData['title']) . ' Save it as a draft, or pick another class.', 422);
                return;
            }
        }

        // Insert topic
        $sql = "INSERT INTO enote_topics (teacher_id, class_id, class_group_name, subject_id, department_id, title, description, learning_outcomes, status, created_at, updated_at)
                VALUES (:teacher_id, :class_id, :class_group_name, :subject_id, :department_id, :title, :description, :learning_outcomes, :status, NOW(), NOW())";

        $stmt = $db->prepare($sql);
        $params = array_merge($sanitizedData, ['teacher_id' => $teacherId]);

        try {
            $stmt->execute($params);
            $topicId = (int) $db->lastInsertId();

            // If publishing, set published_at
            if ($sanitizedData['status'] === 'published') {
                $updateSql = "UPDATE enote_topics SET published_at = NOW() WHERE id = :id";
                $updateStmt = $db->prepare($updateSql);
                $updateStmt->execute(['id' => $topicId]);

                (new NotificationService())->notifyDepartmentClass(
                    $sanitizedData['department_id'],
                    $sanitizedData['class_id'],
                    'new_enote',
                    'New eNote',
                    "A new eNote topic \"{$sanitizedData['title']}\" is now available.",
                    ['topic_id' => $topicId],
                    $sanitizedData['class_group_name']
                );
            }

            $this->success([
                'id' => $topicId,
                'title' => $sanitizedData['title'],
                'status' => $sanitizedData['status']
            ], 'Topic created successfully');
        } catch (\PDOException $e) {
            error_log("Failed to create topic: " . $e->getMessage());
            $this->error('Failed to create topic', 500);
        }
    }

    /**
     * Validates a client-supplied cover design and returns it as the JSON string to store, or
     * null if anything is off. Every field is whitelisted/length-capped, and the image may only
     * point at a file this app itself uploaded into uploads/enotes/ (never an arbitrary URL).
     */
    private function normalizeCoverDesign($cover): ?string
    {
        if (!is_array($cover)) {
            return null;
        }

        $template = $cover['template'] ?? 'exercise';
        if (!in_array($template, ['portrait', 'classic', 'split', 'exercise'], true)) {
            return null;
        }

        $color = $cover['color'] ?? '';
        if (!is_string($color) || !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            return null;
        }

        $image = $cover['image'] ?? null;
        if ($image !== null && $image !== '') {
            if (!is_string($image) || !preg_match('#^/uploads/enotes/[A-Za-z0-9._-]+$#', $image)) {
                return null;
            }
        } else {
            $image = null;
        }

        $text = function ($value, int $max): string {
            $value = is_string($value) ? trim(strip_tags($value)) : '';
            return mb_substr($value, 0, $max);
        };

        return json_encode([
            'template' => $template,
            'color' => strtolower($color),
            'image' => $image,
            'title' => $text($cover['title'] ?? '', 120),
            'author' => $text($cover['author'] ?? '', 80),
            'year' => $text($cover['year'] ?? '', 10),
            // The page footer is on unless switched off (page_footer kept for older readers)
            'page_footer' => empty($cover['page_footer_off']),
            'page_footer_off' => !empty($cover['page_footer_off']),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Update a topic
     * PUT /teacher/enotes/topics/{id}
     */
    public function update($id): void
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

        $id = (int) $id;
        $data = $this->input();

        $db = $this->getDb();

        // Verify topic belongs to teacher
        $stmt = $db->prepare("SELECT id, status, content_group_id, subject_id, department_id, title, class_id, class_group_name FROM enote_topics WHERE id = :id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $topic = $stmt->fetch();

        if (!$topic) {
            $this->notFound('Topic not found');
            return;
        }

        $oldStatus = $topic['status'];
        $newStatus = $data['status'] ?? $oldStatus;

        // Sanitize input
        $updates = [];
        $params = ['id' => $id];

        if (!empty($data['title'])) {
            $updates[] = 'title = :title';
            $params['title'] = htmlspecialchars(trim($data['title']), ENT_QUOTES, 'UTF-8');
        }

        if (!empty($data['description'])) {
            $updates[] = 'description = :description';
            $params['description'] = htmlspecialchars(trim($data['description']), ENT_QUOTES, 'UTF-8');
        }

        if (array_key_exists('learning_outcomes', $data)) {
            $updates[] = 'learning_outcomes = :learning_outcomes';
            $params['learning_outcomes'] = $this->sanitizeLearningOutcomes($data['learning_outcomes']);
        }

        // A class/class-level change is only ever validated against the teacher's OWN
        // department - a raw, unverified class_id from the client must never reach this UPDATE.
        if (array_key_exists('class_id', $data) || array_key_exists('class_group_name', $data) || array_key_exists('scope', $data)) {
            $departmentId = $this->getTeacherDepartmentId();
            if (!$departmentId) {
                $this->error('Teacher must be assigned to a department', 403);
                return;
            }
            $classTarget = $this->resolveClassTargetForNotes($data, $departmentId);
            if (!$classTarget['ok']) {
                $this->validationError(['class_id' => $classTarget['message']]);
                return;
            }
            $updates[] = 'class_id = :class_id';
            $params['class_id'] = $classTarget['class_id'];
            $updates[] = 'class_group_name = :class_group_name';
            $params['class_group_name'] = $classTarget['class_group_name'];
        }

        if (!empty($data['status'])) {
            $updates[] = 'status = :status';
            $params['status'] = $data['status'];
        }

        // One-time link from this eNote topic to an admin-authored curriculum-bank topic, so a
        // future per-page Learning Outcome Assessment quick-create knows this topic's outcomes
        // without re-picking Theme/Branch/Topic. Re-validated against this topic's own subject on
        // every write (never trust a raw curriculum_topic_id from the client) - null clears the link.
        if (array_key_exists('curriculum_topic_id', $data)) {
            $curriculumTopicId = $data['curriculum_topic_id'];
            if ($curriculumTopicId === null || $curriculumTopicId === '') {
                $updates[] = 'curriculum_topic_id = NULL';
            } else {
                $curriculumTopicId = (int) $curriculumTopicId;
                $stmt = $db->prepare(
                    "SELECT id FROM enote_curriculum_topics WHERE id = :curriculum_topic_id AND subject_id = :subject_id AND deleted_at IS NULL"
                );
                $stmt->execute(['curriculum_topic_id' => $curriculumTopicId, 'subject_id' => $topic['subject_id']]);
                if (!$stmt->fetch()) {
                    $this->validationError(['curriculum_topic_id' => 'Curriculum topic not found for this subject']);
                    return;
                }
                $updates[] = 'curriculum_topic_id = :curriculum_topic_id';
                $params['curriculum_topic_id'] = $curriculumTopicId;
            }
        }

        // Book cover shown on the eNotes shelves - null resets to the default look
        if (array_key_exists('cover_design', $data)) {
            if ($data['cover_design'] === null) {
                $updates[] = 'cover_design = NULL';
            } else {
                $cover = $this->normalizeCoverDesign($data['cover_design']);
                if ($cover === null) {
                    $this->validationError(['cover_design' => 'Invalid cover design']);
                    return;
                }
                $updates[] = 'cover_design = :cover_design';
                $params['cover_design'] = $cover;
            }
        }

        // How the pages look to students: the printed book, pure white, or a ruled notebook
        if (array_key_exists('page_style', $data)) {
            if (!in_array($data['page_style'], ['book', 'white', 'notebook'], true)) {
                $this->validationError(['page_style' => 'Choose book, white or notebook']);
                return;
            }
            $updates[] = 'page_style = :page_style';
            $params['page_style'] = $data['page_style'];
        }

        if (empty($updates)) {
            $this->error('No fields to update', 400);
            return;
        }

        if ($newStatus === 'published') {
            $finalTitle = $params['title'] ?? $topic['title'];
            $finalClassId = array_key_exists('class_id', $params) ? $params['class_id'] : ($topic['class_id'] !== null ? (int) $topic['class_id'] : null);
            $finalGroup = array_key_exists('class_group_name', $params) ? $params['class_group_name'] : $topic['class_group_name'];
            $clash = ENoteDuplicateGuard::conflicts($db, (int) $topic['department_id'], (int) $topic['subject_id'], $finalTitle, $finalClassId, $finalGroup, [$id]);
            if ($clash) {
                $this->error(ENoteDuplicateGuard::message($clash, $finalTitle), 422);
                return;
            }
        }

        $updates[] = 'updated_at = NOW()';
        $sql = "UPDATE enote_topics SET " . implode(', ', $updates) . " WHERE id = :id";

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            // Handle status changes
            if ($oldStatus !== 'published' && $newStatus === 'published') {
                $updateSql = "UPDATE enote_topics SET published_at = NOW() WHERE id = :id";
                $updateStmt = $db->prepare($updateSql);
                $updateStmt->execute(['id' => $id]);
            } elseif ($oldStatus === 'published' && $newStatus === 'archived') {
                $updateSql = "UPDATE enote_topics SET archived_at = NOW() WHERE id = :id";
                $updateStmt = $db->prepare($updateSql);
                $updateStmt->execute(['id' => $id]);
            }

            // only a published copy gives its stream(s) the group's LOA/AOI
            if ($oldStatus !== $newStatus || array_key_exists('class_id', $params) || array_key_exists('class_group_name', $params)) {
                ENoteAssessmentReach::trySync($db, $id);
            }

            // Mirror a title/competency/learning-outcomes edit onto every topic linked to this one
            // (see duplicateTopic()) - class assignment and publish status stay independent per
            // stream, but the content itself is meant to be the same lesson everywhere.
            $syncFields = array_intersect_key($params, array_flip(['title', 'description', 'learning_outcomes', 'cover_design', 'page_style']));
            if (!empty($syncFields)) {
                $linkedIds = $this->getLinkedTopicIds($id, $topic['content_group_id'] !== null ? (int) $topic['content_group_id'] : null, $teacherId);
                if (!empty($linkedIds)) {
                    $setClauses = array_map(fn($field) => "$field = :$field", array_keys($syncFields));
                    $inParams = [];
                    $inPlaceholders = [];
                    foreach ($linkedIds as $i => $linkedId) {
                        $key = "lid$i";
                        $inPlaceholders[] = ":$key";
                        $inParams[$key] = $linkedId;
                    }
                    $syncSql = "UPDATE enote_topics SET " . implode(', ', $setClauses) . ", updated_at = NOW() WHERE id IN (" . implode(',', $inPlaceholders) . ")";
                    $db->prepare($syncSql)->execute(array_merge($syncFields, $inParams));
                }
            }

            $this->success([], 'Topic updated successfully');
        } catch (\PDOException $e) {
            error_log("Failed to update topic: " . $e->getMessage());
            $this->error('Failed to update topic', 500);
        }
    }

    /**
     * Delete a topic (soft delete)
     * DELETE /teacher/enotes/topics/{id}
     */
    public function delete($id): void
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

        $id = (int) $id;
        $db = $this->getDb();

        // Verify topic belongs to teacher
        $stmt = $db->prepare("SELECT id FROM enote_topics WHERE id = :id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        if (!$stmt->fetch()) {
            $this->notFound('Topic not found');
            return;
        }

        try {
            $sql = "UPDATE enote_topics SET deleted_at = NOW() WHERE id = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['id' => $id]);

            // Also soft delete pages
            $sql = "UPDATE enote_pages SET deleted_at = NOW() WHERE topic_id = :topic_id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['topic_id' => $id]);

            // a deleted copy's stream(s) lose the group's LOA/AOI
            ENoteAssessmentReach::trySync($db, $id);

            $this->success([], 'Topic deleted successfully');
        } catch (\PDOException $e) {
            error_log("Failed to delete topic: " . $e->getMessage());
            $this->error('Failed to delete topic', 500);
        }
    }

    /**
     * Publish a topic
     * POST /teacher/enotes/topics/{id}/publish
     */
    public function publish($id): void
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

        $id = (int) $id;
        $db = $this->getDb();

        // Verify topic belongs to teacher
        $stmt = $db->prepare("SELECT id, title, subject_id, department_id, class_id, class_group_name FROM enote_topics WHERE id = :id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $topic = $stmt->fetch();
        if (!$topic) {
            $this->notFound('Topic not found');
            return;
        }

        $clash = ENoteDuplicateGuard::conflicts($db, (int) $topic['department_id'], (int) $topic['subject_id'], $topic['title'],
            $topic['class_id'] !== null ? (int) $topic['class_id'] : null, $topic['class_group_name'], [$id]);
        if ($clash) {
            $this->error(ENoteDuplicateGuard::message($clash, $topic['title']), 422);
            return;
        }

        try {
            $sql = "UPDATE enote_topics SET status = 'published', published_at = NOW(), updated_at = NOW() WHERE id = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['id' => $id]);

            (new NotificationService())->notifyDepartmentClass(
                (int) $topic['department_id'],
                $topic['class_id'] !== null ? (int) $topic['class_id'] : null,
                'new_enote',
                'New eNote',
                "A new eNote topic \"{$topic['title']}\" is now available.",
                ['topic_id' => $id],
                $topic['class_group_name']
            );

            // a copy going live brings its group's LOA/AOI to its students
            ENoteAssessmentReach::trySync($db, $id);

            $this->success([], 'Topic published successfully');
        } catch (\PDOException $e) {
            error_log("Failed to publish topic: " . $e->getMessage());
            $this->error('Failed to publish topic', 500);
        }
    }

    /**
     * Unpublish a topic
     * POST /teacher/enotes/topics/{id}/unpublish
     */
    public function unpublish($id): void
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

        $id = (int) $id;
        $db = $this->getDb();

        // Verify topic belongs to teacher
        $stmt = $db->prepare("SELECT id FROM enote_topics WHERE id = :id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        if (!$stmt->fetch()) {
            $this->notFound('Topic not found');
            return;
        }

        try {
            $sql = "UPDATE enote_topics SET status = 'draft', published_at = NULL, updated_at = NOW() WHERE id = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['id' => $id]);

            // back to draft: its stream(s) lose the group's LOA/AOI
            ENoteAssessmentReach::trySync($db, $id);

            $this->success([], 'Topic unpublished successfully');
        } catch (\PDOException $e) {
            error_log("Failed to unpublish topic: " . $e->getMessage());
            $this->error('Failed to unpublish topic', 500);
        }
    }

    /**
     * Archive a topic
     * POST /teacher/enotes/topics/{id}/archive
     */
    public function archive($id): void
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

        $id = (int) $id;
        $db = $this->getDb();

        // Verify topic belongs to teacher
        $stmt = $db->prepare("SELECT id FROM enote_topics WHERE id = :id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        if (!$stmt->fetch()) {
            $this->notFound('Topic not found');
            return;
        }

        try {
            $sql = "UPDATE enote_topics SET status = 'archived', archived_at = NOW(), updated_at = NOW() WHERE id = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['id' => $id]);

            ENoteAssessmentReach::trySync($db, $id);

            $this->success([], 'Topic archived successfully');
        } catch (\PDOException $e) {
            error_log("Failed to archive topic: " . $e->getMessage());
            $this->error('Failed to archive topic', 500);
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
    private function filterOwnedIds(array $ids, int $teacherId): array
    {
        if (empty($ids)) {
            return [];
        }
        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("SELECT id FROM enote_topics WHERE id IN ($placeholders) AND " . $this->editableSql('', '?') . " AND deleted_at IS NULL");
        $stmt->execute([...$ids, $teacherId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'id'));
    }

    /**
     * The teacher's own order for a shelf (Arrange on the eNotes page).
     * POST /teacher/enotes/topics/shelf-order   { books: [[id, id...], ...], reset?: bool }
     * Each entry of `books` is one book in shelf order - the ids of its copies in every stream.
     * reset puts them back on the default (syllabus) order. Only the teacher's own topics change.
     */
    public function shelfOrder(): void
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
        $books = $this->input('books', []);
        if (!is_array($books) || !$books || count($books) > 500) {
            $this->validationError(['books' => 'Send the books in their new order']);
            return;
        }
        $books = array_map(fn($ids) => array_slice(array_map('intval', (array) $ids), 0, 100), $books);
        $changed = \eSpace\App\Utils\ENoteShelf::save($this->getDb(), (int) $teacherId, $books, (bool) $this->input('reset', false));
        $this->success(['changed' => $changed], $this->input('reset', false) ? 'Back to the topic order' : 'Shelf order saved');
    }

    /**
     * Bulk status change (draft/published/archived) across selected topics. Unlike the single-item
     * publish() action, this doesn't fire a per-topic notification - a bulk operation across many
     * topics at once would otherwise flood the class with individual "new eNote" alerts.
     * POST /teacher/enotes/topics/bulk-status
     */
    public function bulkStatus(): void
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
        $status = $data['status'] ?? '';
        if (!in_array($status, ['draft', 'published', 'archived'], true)) {
            $this->validationError(['status' => 'status must be draft, published or archived']);
            return;
        }

        $ids = $this->filterOwnedIds($this->sanitizeIds($data['ids'] ?? []), $teacherId);
        if (empty($ids)) {
            $this->validationError(['ids' => 'No valid topics selected']);
            return;
        }

        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $extraClause = '';
        if ($status === 'published') {
            $extraClause = ', published_at = NOW()';
        } elseif ($status === 'archived') {
            $extraClause = ', archived_at = NOW()';
        }

        try {
            // the topics that are newly going live, so their students hear about them (as with a single publish)
            $newlyLive = [];
            $blocked = [];
            if ($status === 'published') {
                $stmt = $db->prepare("SELECT id, title, subject_id, department_id, class_id, class_group_name FROM enote_topics WHERE id IN ($placeholders) AND status <> 'published'");
                $stmt->execute($ids);
                $goLive = $db->prepare("UPDATE enote_topics SET status = 'published', published_at = NOW(), updated_at = NOW() WHERE id = ?");
                $cands = $stmt->fetchAll();
                foreach ($cands as $t) {
                    $clash = ENoteDuplicateGuard::conflicts($db, (int) $t['department_id'], (int) $t['subject_id'], $t['title'],
                        $t['class_id'] !== null ? (int) $t['class_id'] : null, $t['class_group_name'], [(int) $t['id']]);
                    if ($clash) {
                        $blocked[] = ENoteDuplicateGuard::message($clash, $t['title']);
                        continue;
                    }
                    $goLive->execute([(int) $t['id']]);
                    $newlyLive[] = $t;
                }
            }

            if ($status !== 'published') {
                $sql = "UPDATE enote_topics SET status = ?{$extraClause}, updated_at = NOW() WHERE id IN ($placeholders)";
                $stmt = $db->prepare($sql);
                $stmt->execute([$status, ...$ids]);
                foreach ($ids as $topicId) {
                    ENoteAssessmentReach::trySync($db, (int) $topicId);
                }
            }

            foreach ($newlyLive as $t) {
                try {
                    (new NotificationService())->notifyDepartmentClass(
                        (int) $t['department_id'],
                        $t['class_id'] !== null ? (int) $t['class_id'] : null,
                        'new_enote',
                        'New eNote',
                        "A new eNote topic \"{$t['title']}\" is now available.",
                        ['topic_id' => (int) $t['id']],
                        $t['class_group_name']
                    );
                } catch (\Throwable $e) {
                    error_log('Bulk publish: notification failed: ' . $e->getMessage());
                }
                ENoteAssessmentReach::trySync($db, (int) $t['id']);
            }

            if ($status === 'published') {
                $n = count($newlyLive);
                $msg = $n . ' topic(s) published' . ($blocked ? ' - ' . count($blocked) . ' not published: ' . implode(' ', array_unique($blocked)) : '');
                if ($n === 0 && $blocked) {
                    $this->error($msg, 422, ['blocked' => array_values(array_unique($blocked))]);
                    return;
                }
                $this->success(['updated' => $n, 'blocked' => array_values(array_unique($blocked))], $msg);
                return;
            }
            $this->success(['updated' => count($ids)], count($ids) . ' topic(s) updated');
        } catch (\PDOException $e) {
            error_log('Failed to bulk update topics: ' . $e->getMessage());
            $this->error('Failed to update topics', 500);
        }
    }

    /**
     * Bulk soft delete across selected topics (and their pages).
     * POST /teacher/enotes/topics/bulk-delete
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
        $ids = $this->filterOwnedIds($this->sanitizeIds($data['ids'] ?? []), $teacherId);
        if (empty($ids)) {
            $this->validationError(['ids' => 'No valid topics selected']);
            return;
        }

        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        try {
            $stmt = $db->prepare("UPDATE enote_topics SET deleted_at = NOW() WHERE id IN ($placeholders)");
            $stmt->execute($ids);

            $stmt = $db->prepare("UPDATE enote_pages SET deleted_at = NOW() WHERE topic_id IN ($placeholders)");
            $stmt->execute($ids);

            foreach ($ids as $topicId) {
                ENoteAssessmentReach::trySync($db, (int) $topicId);
            }

            $this->success(['deleted' => count($ids)], count($ids) . ' topic(s) deleted');
        } catch (\PDOException $e) {
            error_log('Failed to bulk delete topics: ' . $e->getMessage());
            $this->error('Failed to delete topics', 500);
        }
    }

    /**
     * CSV export of selected topics (or, with no ids, every topic matching the current filters).
     * POST /teacher/enotes/topics/bulk-export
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
        $where = ['et.teacher_id = ?', 'et.deleted_at IS NULL'];
        $params = [$teacherId];

        if (!empty($ids)) {
            $where[] = 'et.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        $sql = "SELECT et.title, et.status, s.name as subject_name, c.name as class_name, et.class_group_name,
                       et.total_pages, et.created_at, et.updated_at
                FROM enote_topics et
                LEFT JOIN subjects s ON et.subject_id = s.id
                LEFT JOIN classes c ON et.class_id = c.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY et.updated_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['class'] = $row['class_name'] ?? $row['class_group_name'] ?? '';
        }

        $this->downloadCsv('enotes.csv', [
            'Title' => 'title',
            'Status' => 'status',
            'Subject' => 'subject_name',
            'Class' => 'class',
            'Pages' => 'total_pages',
            'Created At' => 'created_at',
            'Updated At' => 'updated_at',
        ], $rows);
    }

    /**
     * Create a new page
     * POST /teacher/enotes/topics/{topic_id}/pages
     */
    public function createPage($topicId): void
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

        $topicId = (int) $topicId;
        $data = $this->input();

        // Validate required fields (content is optional for new pages)
        $errors = $this->validateRequired(['title']);
        if (!empty($errors)) {
            $this->validationError($errors);
            return;
        }

        $db = $this->getDb();

        // Verify topic belongs to teacher
        $stmt = $db->prepare("SELECT id, content_group_id FROM enote_topics WHERE id = :topic_id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['topic_id' => $topicId, 'teacher_id' => $teacherId]);
        $topicRow = $stmt->fetch();
        if (!$topicRow) {
            $this->notFound('Topic not found');
            return;
        }

        // Where the page goes: after the end (the default), or - like inserting a page in Word -
        // straight after a given page (insert_after = that page's id; 0 = before the first page)
        $stmt = $db->prepare("SELECT MAX(order_number) as max_order FROM enote_pages WHERE topic_id = :topic_id AND deleted_at IS NULL");
        $stmt->execute(['topic_id' => $topicId]);
        $result = $stmt->fetch();
        $nextOrder = ($result && $result['max_order']) ? (int) $result['max_order'] + 1 : 1;
        $insertInside = false;
        if (array_key_exists('insert_after', $data) && $data['insert_after'] !== null && $data['insert_after'] !== '') {
            $afterId = (int) $data['insert_after'];
            $afterOrder = 0;
            if ($afterId > 0) {
                $stmt = $db->prepare("SELECT order_number FROM enote_pages WHERE id = :id AND topic_id = :topic_id AND deleted_at IS NULL");
                $stmt->execute(['id' => $afterId, 'topic_id' => $topicId]);
                $afterOrder = $stmt->fetchColumn();
                if ($afterOrder === false) {
                    $this->notFound('The page to insert after is no longer in this topic');
                    return;
                }
                $afterOrder = (int) $afterOrder;
            }
            if ($afterOrder + 1 < $nextOrder) {
                $nextOrder = $afterOrder + 1;
                $insertInside = true;
            }
        }
        $flowsOn = !empty($data['flows_on']) && $this->hasFlowsOn() ? 1 : 0;

        // Sanitize input
        $sanitizedData = [
            'title' => htmlspecialchars(trim($data['title']), ENT_QUOTES, 'UTF-8'),
            'content' => isset($data['content']) ? \eSpace\App\Services\SimulationPlacements::normalize(HtmlSanitizer::sanitize($data['content'])) : '', // Sanitize HTML content
            'order_number' => $nextOrder
        ];

        // Insert page
        if ($this->hasFlowsOn()) {
            $sql = "INSERT INTO enote_pages (topic_id, order_number, title, content, flows_on, created_at, updated_at)
                    VALUES (:topic_id, :order_number, :title, :content, :flows_on, NOW(), NOW())";
            $sanitizedData['flows_on'] = $flowsOn;
        } else {
            $sql = "INSERT INTO enote_pages (topic_id, order_number, title, content, created_at, updated_at)
                    VALUES (:topic_id, :order_number, :title, :content, NOW(), NOW())";
        }

        $stmt = $db->prepare($sql);
        $params = array_merge($sanitizedData, ['topic_id' => $topicId]);
        $linkedIds = $this->getLinkedTopicIds($topicId, $topicRow['content_group_id'] !== null ? (int) $topicRow['content_group_id'] : null, $teacherId);

        try {
            $db->beginTransaction();
            if ($insertInside) {
                $this->shiftPagesFrom($db, $topicId, $nextOrder);
                foreach ($linkedIds as $linkedId) {
                    $this->shiftPagesFrom($db, $linkedId, $nextOrder);
                }
                // A continuation of the page before now follows the inserted page instead, so it
                // stands as a page of its own (it must not pull writing from a page it never continued)
                if ($this->hasFlowsOn() && !$flowsOn) {
                    $db->prepare("UPDATE enote_pages SET flows_on = 0 WHERE topic_id = :topic_id AND order_number = :o AND deleted_at IS NULL")
                        ->execute(['topic_id' => $topicId, 'o' => $nextOrder + 1]);
                }
            }
            $stmt->execute($params);
            $pageId = (int) $db->lastInsertId();

            // Update topic total pages
            $updateSql = "UPDATE enote_topics SET total_pages = total_pages + 1, updated_at = NOW() WHERE id = :topic_id";
            $updateStmt = $db->prepare($updateSql);
            $updateStmt->execute(['topic_id' => $topicId]);

            // Mirror the new page onto every linked topic (see duplicateTopic()) at the same
            // order_number, so the page sets stay structurally identical across the group.
            foreach ($linkedIds as $linkedId) {
                $db->prepare($sql)->execute(array_merge($sanitizedData, ['topic_id' => $linkedId]));
                $db->prepare("UPDATE enote_topics SET total_pages = total_pages + 1, updated_at = NOW() WHERE id = :topic_id")
                    ->execute(['topic_id' => $linkedId]);
                if ($insertInside && $this->hasFlowsOn() && !$flowsOn) {
                    $db->prepare("UPDATE enote_pages SET flows_on = 0 WHERE topic_id = :topic_id AND order_number = :o AND deleted_at IS NULL")
                        ->execute(['topic_id' => $linkedId, 'o' => $nextOrder + 1]);
                }
            }
            $db->commit();

            $restoredFrom = isset($data['restored_from']) ? (int) $data['restored_from'] : null;
            ENotePageHistory::recordEvent(
                $db, $topicId, $pageId, $teacherId, $restoredFrom ? 'restore' : 'create',
                $sanitizedData['title'], $sanitizedData['content'], $nextOrder,
                $restoredFrom ? 'Brought back a deleted page #' . $restoredFrom : null
            );

            $this->success([
                'id' => $pageId,
                'title' => $sanitizedData['title'],
                'order_number' => $sanitizedData['order_number'],
                'flows_on' => $flowsOn,
                'revision' => 0
            ], 'Page created successfully');
        } catch (\PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Failed to create page: " . $e->getMessage());
            $this->error('Failed to create page', 500);
        }
    }

    /**
     * Update a page
     * PUT /teacher/enotes/pages/{id}
     */
    public function updatePage($id): void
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

        $id = (int) $id;
        $data = $this->input();

        $db = $this->getDb();

        // Verify page belongs to teacher's topic
        $sql = "SELECT ep.id, ep.topic_id, ep.order_number, ep.title, ep.content, ep.revision, ep.updated_at, et.content_group_id
                FROM enote_pages ep
                INNER JOIN enote_topics et ON ep.topic_id = et.id
                WHERE ep.id = :id AND " . $this->editableSql('et.') . " AND ep.deleted_at IS NULL AND et.deleted_at IS NULL";

        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $page = $stmt->fetch();

        if (!$page) {
            $this->notFound('Page not found');
            return;
        }

        $topicId = (int) $page['topic_id'];

        // A save from a copy of the page that is older than what's stored (the same page open in
        // another tab or on another device) would silently wipe the newer work - refuse it and
        // hand back what's stored, so the builder can let the teacher choose.
        if (isset($data['base_revision']) && (int) $data['base_revision'] !== (int) $page['revision']
            && (array_key_exists('content', $data) || !empty($data['title']))) {
            $this->json([
                'success' => false,
                'code' => 'stale_page',
                'message' => 'This page was changed somewhere else (another tab or device) since you opened it.',
                'data' => [
                    'page' => [
                        'id' => (int) $page['id'],
                        'title' => html_entity_decode((string) $page['title'], ENT_QUOTES, 'UTF-8'),
                        'content' => (string) $page['content'],
                        'revision' => (int) $page['revision'],
                        'updated_at' => $page['updated_at'],
                    ],
                ],
            ], 409);
            return;
        }

        // Sanitize input
        $updates = [];
        $params = ['id' => $id];

        if (!empty($data['title'])) {
            $updates[] = 'title = :title';
            $params['title'] = htmlspecialchars(trim($data['title']), ENT_QUOTES, 'UTF-8');
        }

        // array_key_exists, not !empty(): a teacher who clears a page's text must be able to save that
        if (array_key_exists('content', $data)) {
            $updates[] = 'content = :content';
            // Sanitize HTML content to prevent XSS
            // a simulation's address as CKEditor writes it (https:///tusome-sim/..) back to /tusome-sim/..
            $params['content'] = \eSpace\App\Services\SimulationPlacements::normalize(HtmlSanitizer::sanitize((string) ($data['content'] ?? '')));
        }

        if (isset($data['is_active'])) {
            $updates[] = 'is_active = :is_active';
            $params['is_active'] = $data['is_active'] ? 1 : 0;
        }

        // A page the teacher turned into a page of its own (it no longer flows on from the one before)
        if (array_key_exists('flows_on', $data) && $this->hasFlowsOn()) {
            $updates[] = 'flows_on = :flows_on';
            $params['flows_on'] = !empty($data['flows_on']) ? 1 : 0;
        }

        if (empty($updates)) {
            $this->error('No fields to update', 400);
            return;
        }

        $contentChanged = isset($params['content']) || isset($params['title']);
        if ($contentChanged) {
            $updates[] = 'revision = revision + 1';
        }
        $updates[] = 'updated_at = NOW()';
        $sql = "UPDATE enote_pages SET " . implode(', ', $updates) . " WHERE id = :id";

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            // Update topic updated_at
            $updateSql = "UPDATE enote_topics SET updated_at = NOW() WHERE id = :topic_id";
            $updateStmt = $db->prepare($updateSql);
            $updateStmt->execute(['topic_id' => $topicId]);

            // Mirror this edit onto the corresponding page (same order_number) in every topic
            // linked to this one (see duplicateTopic()).
            $linkedIds = $this->getLinkedTopicIds($topicId, $page['content_group_id'] !== null ? (int) $page['content_group_id'] : null, $teacherId);
            if (!empty($linkedIds)) {
                $syncFields = array_intersect_key($params, array_flip(['title', 'content', 'is_active', 'flows_on']));
                $syncSql = "UPDATE enote_pages SET " . implode(', ', $updates) . " WHERE topic_id = :topic_id AND order_number = :order_number AND deleted_at IS NULL";
                // (`revision = revision + 1` is in $updates, so linked copies open elsewhere are protected too)
                foreach ($linkedIds as $linkedId) {
                    $db->prepare($syncSql)->execute(array_merge($syncFields, [
                        'topic_id' => $linkedId,
                        'order_number' => $page['order_number']
                    ]));
                    $db->prepare("UPDATE enote_topics SET updated_at = NOW() WHERE id = :topic_id")->execute(['topic_id' => $linkedId]);
                }
            }

            if ($contentChanged) {
                ENotePageHistory::recordEdit(
                    $db,
                    $page,
                    html_entity_decode((string) ($params['title'] ?? $page['title']), ENT_QUOTES, 'UTF-8'),
                    (string) ($params['content'] ?? $page['content']),
                    $teacherId,
                    !empty($data['new_version'])
                );
            }

            // Simulations placed on the page follow its writing (a cut-and-pasted one moves here,
            // one deleted from the writing is marked taken off; the simulation itself is kept)
            if (isset($params['content'])) {
                \eSpace\App\Services\SimulationPlacements::syncPage($db, $id, $topicId, (string) $params['content']);
            }

            $this->success([
                'revision' => (int) $page['revision'] + ($contentChanged ? 1 : 0),
            ], 'Page updated successfully');
        } catch (\PDOException $e) {
            error_log("Failed to update page: " . $e->getMessage());
            $this->error('Failed to update page', 500);
        }
    }

    /**
     * Link a page to one of the teacher's Virtual Lab experiments, or unlink it (experiment_id null)
     * PUT /teacher/enotes/pages/{id}/lab
     */
    public function setPageLab($id): void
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
        if (!\eSpace\App\Services\ENotePageLabs::ready($db)) {
            $this->error('Linking pages to the Virtual Lab is not set up yet (database update 176).', 503);
            return;
        }

        $stmt = $db->prepare(
            "SELECT ep.id, ep.topic_id, ep.order_number, et.content_group_id
             FROM enote_pages ep
             INNER JOIN enote_topics et ON ep.topic_id = et.id
             WHERE ep.id = :id AND " . $this->editableSql('et.') . " AND ep.deleted_at IS NULL AND et.deleted_at IS NULL"
        );
        $stmt->execute(['id' => (int) $id, 'teacher_id' => $teacherId]);
        $page = $stmt->fetch();
        if (!$page) {
            $this->notFound('Page not found');
            return;
        }

        $experimentId = (int) ($this->input()['experiment_id'] ?? 0);
        $experiment = null;
        if ($experimentId > 0) {
            // one of the teacher's own experiments, or a library experiment shared with one of their
            // departments. Not tied to a term: students open it from the page in any term (as their
            // class's work when it was set for them, otherwise in practice)
            $stmt = $db->prepare(
                "SELECT e.id, e.title, e.category FROM virtual_lab_experiments e
                 WHERE e.id = ? AND e.deleted_at IS NULL AND e.status <> 'disabled'
                   AND ((e.is_template = 0 AND e.created_by = ?)
                        OR (e.is_template = 1 AND EXISTS (
                              SELECT 1 FROM virtual_lab_experiment_departments ved
                              INNER JOIN teachers t ON t.id = ?
                              WHERE ved.experiment_id = e.id
                                AND (ved.department_id = t.department_id
                                     OR EXISTS (SELECT 1 FROM teacher_department_assignments tda
                                                WHERE tda.teacher_id = t.id AND tda.department_id = ved.department_id AND tda.deleted_at IS NULL)))))"
            );
            $stmt->execute([$experimentId, $teacherId, $teacherId]);
            $experiment = $stmt->fetch();
            if (!$experiment) {
                $this->notFound('Experiment not found');
                return;
            }
        }

        // the same page of every copy of this topic gets the same link (see duplicateTopic())
        $pageIds = [(int) $page['id']];
        $linkedIds = $this->getLinkedTopicIds((int) $page['topic_id'], $page['content_group_id'] !== null ? (int) $page['content_group_id'] : null, $teacherId);
        foreach ($linkedIds as $linkedId) {
            $q = $db->prepare("SELECT id FROM enote_pages WHERE topic_id = ? AND order_number = ? AND deleted_at IS NULL");
            $q->execute([$linkedId, (int) $page['order_number']]);
            foreach ($q->fetchAll() as $row) {
                $pageIds[] = (int) $row['id'];
            }
        }
        foreach ($pageIds as $pid) {
            \eSpace\App\Services\ENotePageLabs::set($db, $pid, $experiment ? (int) $experiment['id'] : null, $teacherId);
        }

        $this->success([
            'lab_experiment' => $experiment ? ['id' => (int) $experiment['id'], 'title' => (string) $experiment['title'], 'category' => $experiment['category']] : null,
        ], $experiment ? 'Page linked to the experiment' : 'Experiment link removed');
    }

    /**
     * When a page deleted now is stamped: this moment, or a second after the last page deleted from
     * the same place in the topic. Several pages can go within one second (writing that flows back,
     * a topic being cleared), and the table allows one page per topic, place and deletion time.
     */
    private function pageDeletionTime(\PDO $db, int $topicId, int $order): string
    {
        $stmt = $db->prepare(
            "SELECT GREATEST(NOW(), COALESCE(MAX(deleted_at) + INTERVAL 1 SECOND, NOW()))
             FROM enote_pages WHERE topic_id = ? AND order_number = ? AND deleted_at IS NOT NULL"
        );
        $stmt->execute([$topicId, $order]);
        return (string) $stmt->fetchColumn();
    }

    /**
     * Delete a page (soft delete)
     * DELETE /teacher/enotes/pages/{id}
     */
    public function deletePage($id): void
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

        $id = (int) $id;
        $db = $this->getDb();

        // Verify page belongs to teacher's topic
        $sql = "SELECT ep.*, et.content_group_id
                FROM enote_pages ep
                INNER JOIN enote_topics et ON ep.topic_id = et.id
                WHERE ep.id = :id AND " . $this->editableSql('et.') . " AND ep.deleted_at IS NULL AND et.deleted_at IS NULL";

        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $page = $stmt->fetch();

        if (!$page) {
            $this->notFound('Page not found');
            return;
        }

        $topicId = (int) $page['topic_id'];
        $deletedOrder = (int) $page['order_number'];

        try {
            // Soft delete page
            $sql = "UPDATE enote_pages SET deleted_at = :at WHERE id = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['id' => $id, 'at' => $this->pageDeletionTime($db, $topicId, $deletedOrder)]);

            // Reorder remaining pages
            $sql = "UPDATE enote_pages SET order_number = order_number - 1
                    WHERE topic_id = :topic_id AND order_number > :deleted_order AND deleted_at IS NULL";
            $stmt = $db->prepare($sql);
            $stmt->execute(['topic_id' => $topicId, 'deleted_order' => $deletedOrder]);

            // A page that flowed on from a page the teacher started now follows a different page:
            // it stands as a page of its own. (A continuation that is deleted - emptied by writing
            // pulled back - leaves the rest of its run flowing on.)
            $resetFlow = $this->hasFlowsOn() && empty($page['flows_on']);
            if ($resetFlow) {
                $db->prepare("UPDATE enote_pages SET flows_on = 0 WHERE topic_id = :topic_id AND order_number = :o AND deleted_at IS NULL")
                    ->execute(['topic_id' => $topicId, 'o' => $deletedOrder]);
            }

            // Update topic total pages
            $updateSql = "UPDATE enote_topics SET total_pages = total_pages - 1, updated_at = NOW() WHERE id = :topic_id";
            $updateStmt = $db->prepare($updateSql);
            $updateStmt->execute(['topic_id' => $topicId]);

            // Mirror the deletion onto the corresponding page (same order_number) in every topic
            // linked to this one (see duplicateTopic()), keeping the groups' page sets aligned.
            $linkedIds = $this->getLinkedTopicIds($topicId, $page['content_group_id'] !== null ? (int) $page['content_group_id'] : null, $teacherId);
            foreach ($linkedIds as $linkedId) {
                $db->prepare(
                    "UPDATE enote_pages SET deleted_at = :at WHERE topic_id = :topic_id AND order_number = :order_number AND deleted_at IS NULL"
                )->execute(['topic_id' => $linkedId, 'order_number' => $deletedOrder, 'at' => $this->pageDeletionTime($db, $linkedId, $deletedOrder)]);

                $db->prepare(
                    "UPDATE enote_pages SET order_number = order_number - 1 WHERE topic_id = :topic_id AND order_number > :deleted_order AND deleted_at IS NULL"
                )->execute(['topic_id' => $linkedId, 'deleted_order' => $deletedOrder]);
                if ($resetFlow) {
                    $db->prepare("UPDATE enote_pages SET flows_on = 0 WHERE topic_id = :topic_id AND order_number = :o AND deleted_at IS NULL")
                        ->execute(['topic_id' => $linkedId, 'o' => $deletedOrder]);
                }

                $db->prepare(
                    "UPDATE enote_topics SET total_pages = total_pages - 1, updated_at = NOW() WHERE id = :topic_id"
                )->execute(['topic_id' => $linkedId]);
            }

            // A page emptied by its writing flowing back to the page before (?flow=1: its writing is
            // on that page now) has nothing to bring back
            $emptied = !empty($_GET['flow']) && !empty($page['flows_on']);
            if (!$emptied && trim(strip_tags((string) $page['content'], '<img><video><iframe><oembed><table>')) !== '') {
                ENotePageHistory::recordEvent($db, $topicId, $id, $teacherId, 'delete', (string) $page['title'], (string) $page['content'], $deletedOrder);
            }

            $this->success([], 'Page deleted successfully');
        } catch (\PDOException $e) {
            error_log("Failed to delete page: " . $e->getMessage());
            $this->error('Failed to delete page', 500);
        }
    }

    /**
     * Duplicate a page
     * POST /teacher/enotes/pages/{id}/duplicate
     */
    public function duplicatePage($id): void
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

        $id = (int) $id;
        $db = $this->getDb();

        // Verify page belongs to teacher's topic
        $sql = "SELECT ep.*, et.teacher_id, et.content_group_id
                FROM enote_pages ep
                INNER JOIN enote_topics et ON ep.topic_id = et.id
                WHERE ep.id = :id AND " . $this->editableSql('et.') . " AND ep.deleted_at IS NULL AND et.deleted_at IS NULL";

        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $page = $stmt->fetch();

        if (!$page) {
            $this->notFound('Page not found');
            return;
        }

        $topicId = (int) $page['topic_id'];

        // Get next order number
        $stmt = $db->prepare("SELECT MAX(order_number) as max_order FROM enote_pages WHERE topic_id = :topic_id AND deleted_at IS NULL");
        $stmt->execute(['topic_id' => $topicId]);
        $result = $stmt->fetch();
        $nextOrder = ($result && $result['max_order']) ? (int) $result['max_order'] + 1 : 1;

        try {
            // Duplicate page
            $sql = "INSERT INTO enote_pages (topic_id, order_number, title, content, is_active, created_at, updated_at)
                    VALUES (:topic_id, :order_number, :title, :content, :is_active, NOW(), NOW())";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                'topic_id' => $topicId,
                'order_number' => $nextOrder,
                'title' => $page['title'] . ' (Copy)',
                'content' => $page['content'],
                'is_active' => $page['is_active']
            ]);

            $newPageId = (int) $db->lastInsertId();

            // Update topic total pages
            $updateSql = "UPDATE enote_topics SET total_pages = total_pages + 1, updated_at = NOW() WHERE id = :topic_id";
            $updateStmt = $db->prepare($updateSql);
            $updateStmt->execute(['topic_id' => $topicId]);

            // Mirror the same new page onto every topic linked to this one (see
            // duplicateTopic()), at the same order_number, so the page sets stay aligned.
            $linkedIds = $this->getLinkedTopicIds($topicId, $page['content_group_id'] !== null ? (int) $page['content_group_id'] : null, $teacherId);
            foreach ($linkedIds as $linkedId) {
                $db->prepare($sql)->execute([
                    'topic_id' => $linkedId,
                    'order_number' => $nextOrder,
                    'title' => $page['title'] . ' (Copy)',
                    'content' => $page['content'],
                    'is_active' => $page['is_active']
                ]);
                $db->prepare("UPDATE enote_topics SET total_pages = total_pages + 1, updated_at = NOW() WHERE id = :topic_id")
                    ->execute(['topic_id' => $linkedId]);
            }

            ENotePageHistory::recordEvent(
                $db, $topicId, $newPageId, $teacherId, 'duplicate', $page['title'] . ' (Copy)', (string) $page['content'], $nextOrder,
                'Copy of page ' . (int) $page['order_number']
            );

            $this->success([
                'id' => $newPageId,
                'title' => $page['title'] . ' (Copy)',
                'order_number' => $nextOrder
            ], 'Page duplicated successfully');
        } catch (\PDOException $e) {
            error_log("Failed to duplicate page: " . $e->getMessage());
            $this->error('Failed to duplicate page', 500);
        }
    }

    /**
     * Reorder pages
     * POST /teacher/enotes/topics/{topic_id}/reorder
     */
    public function reorderPages($topicId): void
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

        $topicId = (int) $topicId;
        $data = $this->input();

        if (empty($data['page_orders']) || !is_array($data['page_orders'])) {
            $this->validationError(['page_orders' => 'Page orders array is required']);
            return;
        }

        $db = $this->getDb();

        // Verify topic belongs to teacher
        $stmt = $db->prepare("SELECT id, content_group_id FROM enote_topics WHERE id = :topic_id AND " . $this->editableSql() . " AND deleted_at IS NULL");
        $stmt->execute(['topic_id' => $topicId, 'teacher_id' => $teacherId]);
        $topicRow = $stmt->fetch();
        if (!$topicRow) {
            $this->notFound('Topic not found');
            return;
        }

        $linkedIds = $this->getLinkedTopicIds($topicId, $topicRow['content_group_id'] !== null ? (int) $topicRow['content_group_id'] : null, $teacherId);

        // Capture each page's order_number as it stands *before* this reorder, so a linked
        // topic's page currently at that same old position can be moved to the same new one.
        $oldOrderByPageId = [];
        $stmt = $db->prepare("SELECT id, order_number FROM enote_pages WHERE topic_id = :topic_id AND deleted_at IS NULL");
        $stmt->execute(['topic_id' => $topicId]);
        foreach ($stmt->fetchAll() as $row) {
            $oldOrderByPageId[(int) $row['id']] = (int) $row['order_number'];
        }

        // Each linked topic's pages, keyed by their position *before* this reorder. Moving them one
        // UPDATE ... WHERE order_number = :old at a time used to collide: after the first page moved
        // into position 2, the page already at 2 was matched too, so a swap left both copies at
        // the same position - and every later edit or delete at that position hit both pages
        // (pages that looked duplicated, or vanished). Resolving ids up front avoids that.
        $linkedByOldOrder = [];
        foreach ($linkedIds as $linkedId) {
            $stmt = $db->prepare("SELECT id, order_number FROM enote_pages WHERE topic_id = :topic_id AND deleted_at IS NULL");
            $stmt->execute(['topic_id' => $linkedId]);
            foreach ($stmt->fetchAll() as $row) {
                $linkedByOldOrder[$linkedId][(int) $row['order_number']] = (int) $row['id'];
            }
        }

        try {
            $db->beginTransaction();

            foreach ($data['page_orders'] as $pageOrder) {
                $pageId = (int) $pageOrder['id'];
                $newOrder = (int) $pageOrder['order_number'];

                $sql = "UPDATE enote_pages SET order_number = :order_number, updated_at = NOW()
                        WHERE id = :id AND topic_id = :topic_id AND deleted_at IS NULL";
                $stmt = $db->prepare($sql);
                $stmt->execute(['id' => $pageId, 'order_number' => $newOrder, 'topic_id' => $topicId]);

                if (isset($oldOrderByPageId[$pageId])) {
                    $oldOrder = $oldOrderByPageId[$pageId];
                    foreach ($linkedIds as $linkedId) {
                        $linkedPageId = $linkedByOldOrder[$linkedId][$oldOrder] ?? null;
                        if ($linkedPageId === null) {
                            continue;
                        }
                        $db->prepare(
                            "UPDATE enote_pages SET order_number = :order_number, updated_at = NOW() WHERE id = :id"
                        )->execute(['order_number' => $newOrder, 'id' => $linkedPageId]);
                    }
                }
            }

            // A page that flowed on from the page before it, and now has a different page before
            // it, stands as a page of its own: its writing never belonged to its new neighbour
            if ($this->hasFlowsOn()) {
                $before = static function (array $orderById): array {
                    asort($orderById);
                    $prev = [];
                    $last = null;
                    foreach (array_keys($orderById) as $pid) {
                        $prev[$pid] = $last;
                        $last = $pid;
                    }
                    return $prev;
                };
                $newOrderByPageId = $oldOrderByPageId;
                foreach ($data['page_orders'] as $pageOrder) {
                    if (isset($newOrderByPageId[(int) $pageOrder['id']])) {
                        $newOrderByPageId[(int) $pageOrder['id']] = (int) $pageOrder['order_number'];
                    }
                }
                $prevOld = $before($oldOrderByPageId);
                $prevNew = $before($newOrderByPageId);
                foreach ($prevNew as $pid => $prevId) {
                    if (($prevOld[$pid] ?? null) === $prevId) {
                        continue;
                    }
                    $db->prepare("UPDATE enote_pages SET flows_on = 0 WHERE id = :id AND flows_on = 1")->execute(['id' => $pid]);
                    foreach ($linkedIds as $linkedId) {
                        $db->prepare("UPDATE enote_pages SET flows_on = 0 WHERE topic_id = :topic_id AND order_number = :o AND deleted_at IS NULL")
                            ->execute(['topic_id' => $linkedId, 'o' => $newOrderByPageId[$pid]]);
                    }
                }
            }

            $db->commit();

            // Update topic updated_at
            $updateSql = "UPDATE enote_topics SET updated_at = NOW() WHERE id = :topic_id";
            $updateStmt = $db->prepare($updateSql);
            $updateStmt->execute(['topic_id' => $topicId]);

            foreach ($linkedIds as $linkedId) {
                $db->prepare("UPDATE enote_topics SET updated_at = NOW() WHERE id = :topic_id")->execute(['topic_id' => $linkedId]);
            }

            // Only worth a line in the history when something actually changed place
            $moved = 0;
            foreach ($data['page_orders'] as $pageOrder) {
                $was = $oldOrderByPageId[(int) $pageOrder['id']] ?? null;
                if ($was !== null && $was !== (int) $pageOrder['order_number']) {
                    $moved++;
                }
            }
            if ($moved > 0 || empty($oldOrderByPageId)) {
                ENotePageHistory::recordEvent($db, $topicId, null, $teacherId, 'move', null, null, null, 'Changed the order of the pages');
            }

            $this->success([], 'Pages reordered successfully');
        } catch (\PDOException $e) {
            $db->rollBack();
            error_log("Failed to reorder pages: " . $e->getMessage());
            $this->error('Failed to reorder pages', 500);
        }
    }

    /**
     * Duplicate a topic (title, competency, learning outcomes, and every page's content) into
     * one new topic per selected target class/stream in the teacher's department - e.g. reusing
     * the same lesson across S.1 A and S.1 B without re-authoring it. The copies take the source
     * topic's status - a published topic's copies are published straight away (and their students
     * notified) - unless the teacher sends status=draft to review them first; a draft or archived
     * topic's copies start as drafts. Narration audio is deliberately not
     * copied (mirrors duplicatePage()) since it's cheap to regenerate and tying cloned audio
     * files to a new topic/page id isn't worth the complexity.
     * POST /teacher/enotes/topics/{id}/duplicate
     */
    public function duplicateTopic($id): void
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

        $id = (int) $id;
        $db = $this->getDb();

        $stmt = $db->prepare("SELECT * FROM enote_topics WHERE id = :id AND teacher_id = :teacher_id AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $topic = $stmt->fetch();

        if (!$topic) {
            $this->notFound('Topic not found');
            return;
        }

        $data = $this->input();
        $targets = $data['targets'] ?? null;
        if (!is_array($targets) || count($targets) === 0) {
            $this->validationError(['targets' => 'Select at least one class/stream to duplicate to']);
            return;
        }

        $departmentId = (int) $topic['department_id'];

        // published copies only when the source is published, or the teacher asks for it
        $copyStatus = $data['status'] ?? ($topic['status'] === 'published' ? 'published' : 'draft');
        if (!in_array($copyStatus, ['draft', 'published'], true)) {
            $copyStatus = 'draft';
        }

        // The group id every duplicate (and the source topic itself) will share, so a later edit
        // to any one of them can find and mirror onto the rest (see getLinkedTopicIds()) - a
        // teacher editing a topic's title/competency/learning outcomes or any page content wants
        // that change reflected across every class/stream copy of the same lesson. Each copy still
        // keeps its own id, its own class/stream assignment, and its own independent publish
        // status - publishing/unpublishing one copy later never affects the others. Reuse an existing group if this topic is already linked (e.g.
        // duplicating a topic that was itself a duplicate) instead of starting a disconnected
        // second group.
        $groupId = $topic['content_group_id'] !== null ? (int) $topic['content_group_id'] : $id;
        $sourceGroupAssigned = $topic['content_group_id'] !== null;

        $pagesStmt = $db->prepare("SELECT * FROM enote_pages WHERE topic_id = :topic_id AND deleted_at IS NULL ORDER BY order_number ASC");
        $pagesStmt->execute(['topic_id' => $id]);
        $pages = $pagesStmt->fetchAll();

        // Where this topic already is: itself and every linked copy in its group
        $coverage = ['streams' => [], 'classes' => [], 'streamClass' => []];
        $membersStmt = $db->prepare(
            "SELECT et.id, et.class_id, et.class_group_name, c.name AS class_name
             FROM enote_topics et LEFT JOIN classes c ON c.id = et.class_id
             WHERE et.teacher_id = :teacher_id AND et.deleted_at IS NULL
               AND (et.id = :id OR (:gid IS NOT NULL AND et.content_group_id = :gid2))"
        );
        $membersStmt->execute(['teacher_id' => $teacherId, 'id' => $id, 'gid' => $topic['content_group_id'], 'gid2' => $topic['content_group_id']]);
        $groupIds = [];
        foreach ($membersStmt->fetchAll() as $m) {
            $groupIds[] = (int) $m['id'];
            $this->addToCoverage($coverage, [
                'class_id' => $m['class_id'] !== null ? (int) $m['class_id'] : null,
                'class_group_name' => $m['class_group_name'],
            ], $m['class_name']);
        }

        $created = [];
        $skipped = [];

        foreach ($targets as $target) {
            if (!is_array($target)) {
                $skipped[] = ['message' => 'Invalid target'];
                continue;
            }

            $classTarget = $this->resolveClassTargetForNotes($target, $departmentId);
            if (!$classTarget['ok']) {
                $skipped[] = ['message' => $classTarget['message']];
                continue;
            }

            // A class/stream that already has this topic (the topic itself or any linked copy,
            // directly or through an "all streams" copy of its class) can't be given it again -
            // its students would see the same lesson twice.
            if ($this->targetAlreadyCovered($classTarget, $coverage)) {
                $skipped[] = [
                    'message' => 'Already has this topic',
                    'class_id' => $classTarget['class_id'],
                    'class_group_name' => $classTarget['class_group_name']
                ];
                continue;
            }

            // ...nor can one that already has the same lesson as a separate topic (same subject and
            // title in this department, from this or another teacher)
            $clash = ENoteDuplicateGuard::conflicts($db, $departmentId, (int) $topic['subject_id'], $topic['title'],
                $classTarget['class_id'], $classTarget['class_group_name'], $groupIds);
            if ($clash) {
                $skipped[] = [
                    'message' => ENoteDuplicateGuard::message($clash, $topic['title']),
                    'class_id' => $classTarget['class_id'],
                    'class_group_name' => $classTarget['class_group_name']
                ];
                continue;
            }

            try {
                $db->beginTransaction();

                // Mark the source topic as the group's root the first time it actually produces a
                // duplicate - not upfront, so a request that ends up creating zero copies (every
                // target skipped) never mutates the source topic at all.
                if (!$sourceGroupAssigned) {
                    $db->prepare("UPDATE enote_topics SET content_group_id = :gid WHERE id = :id")
                        ->execute(['gid' => $groupId, 'id' => $id]);
                    $sourceGroupAssigned = true;
                }

                $insertTopic = $db->prepare(
                    "INSERT INTO enote_topics (teacher_id, content_group_id, class_id, class_group_name, subject_id, department_id, title, description, learning_outcomes, cover_design, page_style, status, total_pages, created_at, updated_at)
                     VALUES (:teacher_id, :content_group_id, :class_id, :class_group_name, :subject_id, :department_id, :title, :description, :learning_outcomes, :cover_design, :page_style, :status, :total_pages, NOW(), NOW())"
                );
                $insertTopic->execute([
                    'status' => $copyStatus,
                    'teacher_id' => $teacherId,
                    'content_group_id' => $groupId,
                    'class_id' => $classTarget['class_id'],
                    'class_group_name' => $classTarget['class_group_name'],
                    'subject_id' => $topic['subject_id'],
                    'department_id' => $departmentId,
                    'title' => $topic['title'],
                    'description' => $topic['description'],
                    'learning_outcomes' => $topic['learning_outcomes'],
                    'cover_design' => $topic['cover_design'] ?? null,
                    'page_style' => $topic['page_style'] ?? 'book',
                    'total_pages' => count($pages)
                ]);
                $newTopicId = (int) $db->lastInsertId();
                $groupIds[] = $newTopicId;
                if ($copyStatus === 'published') {
                    $db->prepare("UPDATE enote_topics SET published_at = NOW() WHERE id = :id")->execute(['id' => $newTopicId]);
                }

                $insertPage = $db->prepare(
                    "INSERT INTO enote_pages (topic_id, order_number, title, content, is_active, created_at, updated_at)
                     VALUES (:topic_id, :order_number, :title, :content, :is_active, NOW(), NOW())"
                );
                foreach ($pages as $page) {
                    $insertPage->execute([
                        'topic_id' => $newTopicId,
                        'order_number' => $page['order_number'],
                        'title' => $page['title'],
                        'content' => $page['content'],
                        'is_active' => $page['is_active']
                    ]);
                }

                $db->commit();

                if ($copyStatus === 'published') {
                    try {
                        (new NotificationService())->notifyDepartmentClass(
                            $departmentId,
                            $classTarget['class_id'],
                            'new_enote',
                            'New eNote',
                            "A new eNote topic \"{$topic['title']}\" is now available.",
                            ['topic_id' => $newTopicId],
                            $classTarget['class_group_name']
                        );
                    } catch (\Throwable $e) {
                        error_log('Duplicate topic: notification failed: ' . $e->getMessage());
                    }
                }

                $created[] = [
                    'id' => $newTopicId,
                    'status' => $copyStatus,
                    'class_id' => $classTarget['class_id'],
                    'class_group_name' => $classTarget['class_group_name']
                ];
                // two overlapping targets in one request (S.5-A and "S.5 all streams") make one copy
                $this->addToCoverage($coverage, $classTarget);
            } catch (\PDOException $e) {
                $db->rollBack();
                error_log('Failed to duplicate topic to target: ' . $e->getMessage());
                $skipped[] = ['message' => 'Failed to duplicate to this class/stream'];
            }
        }

        if (empty($created)) {
            $this->error('Could not duplicate to any of the selected classes/streams', 422, ['skipped' => $skipped]);
            return;
        }

        // The topic's LOA/AOI come with it to every published copy's streams (a draft copy's
        // students get them once it's published)
        ENoteAssessmentReach::trySync($db, $id);

        $this->success(
            ['created' => $created, 'skipped' => $skipped],
            count($created) . ' ' . ($copyStatus === 'published' ? 'published' : 'draft') . ' copy(ies) created' . (count($skipped) ? ' (' . count($skipped) . ' skipped)' : '')
        );
    }

    /**
     * Records a class target in the coverage of a topic group: a single stream (with its class
     * name, looked up when not given) or a whole class ("all streams").
     */
    private function addToCoverage(array &$coverage, array $classTarget, ?string $className = null): void
    {
        if (!empty($classTarget['class_group_name'])) {
            $coverage['classes'][$classTarget['class_group_name']] = true;
            return;
        }
        if (empty($classTarget['class_id'])) {
            return;
        }
        $classId = (int) $classTarget['class_id'];
        $coverage['streams'][$classId] = true;
        $coverage['streamClass'][$classId] = $className ?? $this->classNameOf($classId);
    }

    /**
     * Whether a class target is already covered: a stream that has the topic itself or through an
     * "all streams" copy of its class, or a whole class of which any stream already has it.
     */
    private function targetAlreadyCovered(array $classTarget, array $coverage): bool
    {
        if (!empty($classTarget['class_group_name'])) {
            $name = $classTarget['class_group_name'];
            return isset($coverage['classes'][$name]) || in_array($name, $coverage['streamClass'], true);
        }
        if (empty($classTarget['class_id'])) {
            return false;
        }
        $classId = (int) $classTarget['class_id'];
        if (isset($coverage['streams'][$classId])) {
            return true;
        }
        $name = $this->classNameOf($classId);
        return $name !== null && isset($coverage['classes'][$name]);
    }

    private function classNameOf(int $classId): ?string
    {
        $stmt = $this->getDb()->prepare("SELECT name FROM classes WHERE id = :id");
        $stmt->execute(['id' => $classId]);
        $name = $stmt->fetchColumn();
        return $name === false ? null : (string) $name;
    }

    /**
     * Get assigned classes and subjects for the teacher
     * GET /teacher/enotes/assignments
     * ?scope=all (the assessment form): the subjects of every department the teacher belongs to,
     * not only the active one - a teacher of several subjects picks the subject in the form.
     */
    public function assignments(): void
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

        // Get teacher's department
        $departmentId = $this->getTeacherDepartmentId();
        if (!$departmentId) {
            $this->error('Teacher must be assigned to a department', 403);
            return;
        }

        $departmentIds = $this->query('scope', '') === 'all' ? $this->teacherDepartmentIds() : [$departmentId];

        try {
            // Get subjects from teacher's department(s)
            $stmt = $db->query(
                "SELECT s.id, s.name, s.code, s.department_id, d.name AS department_name
                 FROM subjects s LEFT JOIN departments d ON d.id = s.department_id
                 WHERE s.department_id IN (" . implode(',', $departmentIds) . ") AND s.deleted_at IS NULL ORDER BY s.name ASC"
            );
            $subjects = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $ict = [];
            foreach ($departmentIds as $id) {
                $ict[$id] = \eSpace\App\Utils\FileKinds::isIct($db, $id);
            }
            foreach ($subjects as &$subject) {
                $subject['is_ict'] = $ict[(int) $subject['department_id']];
            }
            unset($subject);

            // Get enrolled classes (like TeacherClasses - using student_department_enrollments)
            $sql = "SELECT DISTINCT c.id, c.name, c.level, c.stream_name
                    FROM classes c
                    INNER JOIN student_department_enrollments se ON c.id = se.class_id
                    WHERE se.department_id = :department_id
                    AND se.deleted_at IS NULL
                    AND c.deleted_at IS NULL
                    GROUP BY c.id, c.name, c.level, c.stream_name
                    ORDER BY c.level, c.name";
            $stmt = $db->prepare($sql);
            $stmt->execute(['department_id' => $departmentId]);
            $classes = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            // Debug logging

            $this->success([
                'subjects' => $subjects,
                'classes' => $classes,
                'department_id' => $departmentId,
                // ICT can set practicals worked in Tusome's Word, Excel, PowerPoint and Access
                'is_ict' => $ict[$departmentId],
            ]);
        } catch (\PDOException $e) {
            error_log("ENote assignments error: " . $e->getMessage());
            $this->error('Failed to load assignments: ' . $e->getMessage(), 500);
        }
    }

    // ---- Sharing with colleagues (migration 104) --------------------------------------------------

    /**
     * Share one of the teacher's topics with their department, or stop sharing it
     * PUT /teacher/enotes/topics/{id}/share  { shared: bool }
     */
    public function share($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $teacherId = $this->getTeacherId();
        $db = $this->getDb();
        $stmt = $db->prepare("SELECT id FROM enote_topics WHERE id = ? AND teacher_id = ? AND deleted_at IS NULL");
        $stmt->execute([(int) $id, $teacherId]);
        if (!$teacherId || !$stmt->fetch()) {
            $this->notFound('Topic not found');
            return;
        }
        $shared = (bool) $this->input('shared', true);
        $db->prepare("UPDATE enote_topics SET shared_at = " . ($shared ? 'NOW()' : 'NULL') . " WHERE id = ?")->execute([(int) $id]);
        $this->success(['id' => (int) $id, 'shared' => $shared], $shared ? 'Shared with your department' : 'No longer shared');
    }

    /**
     * Topics colleagues in the teacher's department have shared (and the teacher's own shared ones)
     * GET /teacher/enotes/shared
     */
    public function sharedIndex(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $teacherId = $this->getTeacherId();
        $departmentId = $this->getTeacherDepartmentId();
        if (!$teacherId || !$departmentId) {
            $this->success(['topics' => []]);
            return;
        }
        $stmt = $this->getDb()->prepare(
            "SELECT et.id, et.title, et.description, et.learning_outcomes, et.cover_design, et.shared_at, et.teacher_id,
                    et.class_group_name, s.name AS subject_name, c.name AS class_name, c.stream_name,
                    t.first_name, t.last_name,
                    (SELECT COUNT(*) FROM enote_pages p WHERE p.topic_id = et.id AND p.deleted_at IS NULL AND p.is_active = 1) AS pages,
                    (SELECT COUNT(DISTINCT cp.teacher_id) FROM enote_topics cp WHERE cp.shared_from_id = et.id AND cp.deleted_at IS NULL) AS copied_by,
                    (SELECT COUNT(*) FROM enote_topics mine WHERE mine.shared_from_id = et.id AND mine.teacher_id = ? AND mine.deleted_at IS NULL) AS my_copies
             FROM enote_topics et
             LEFT JOIN subjects s ON s.id = et.subject_id
             LEFT JOIN classes c ON c.id = et.class_id
             LEFT JOIN teachers t ON t.id = et.teacher_id
             WHERE et.shared_at IS NOT NULL AND et.deleted_at IS NULL AND et.department_id = ?
             ORDER BY et.shared_at DESC
             LIMIT 200"
        );
        $stmt->execute([$teacherId, $departmentId]);
        $topics = array_map(function ($t) use ($teacherId) {
            $outcomes = !empty($t['learning_outcomes']) ? (json_decode($t['learning_outcomes'], true) ?: []) : [];
            return [
                'id' => (int) $t['id'],
                'title' => $t['title'],
                'description' => $t['description'],
                'outcomes' => count($outcomes),
                'cover_design' => $t['cover_design'],
                'subject_name' => $t['subject_name'],
                'class_label' => $t['class_group_name'] ?: trim(($t['class_name'] ?? '') . ($t['stream_name'] ? '-' . $t['stream_name'] : '')),
                'author' => trim(($t['first_name'] ?? '') . ' ' . ($t['last_name'] ?? '')),
                'mine' => (int) $t['teacher_id'] === $teacherId,
                'pages' => (int) $t['pages'],
                'copied_by' => (int) $t['copied_by'],
                'my_copies' => (int) $t['my_copies'],
                'shared_at' => $t['shared_at'],
            ];
        }, $stmt->fetchAll());
        $this->success(['topics' => $topics]);
    }

    /**
     * Copy a colleague's shared topic - all its pages - into the teacher's own class(es), as
     * independent drafts to adapt (not linked to the original, unlike duplicateTopic())
     * POST /teacher/enotes/shared/{id}/copy  { targets: [{ scope, class_id, class_group_name }] }
     */
    public function copyShared($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $teacherId = $this->getTeacherId();
        $departmentId = $this->getTeacherDepartmentId();
        if (!$teacherId || !$departmentId) {
            $this->error('Teacher must be assigned to a department', 403);
            return;
        }
        $db = $this->getDb();
        $stmt = $db->prepare("SELECT * FROM enote_topics WHERE id = ? AND shared_at IS NOT NULL AND department_id = ? AND deleted_at IS NULL");
        $stmt->execute([(int) $id, $departmentId]);
        $topic = $stmt->fetch();
        if (!$topic) {
            $this->notFound('Shared topic not found');
            return;
        }
        $targets = $this->input('targets');
        if (!is_array($targets) || !$targets) {
            $this->validationError(['targets' => 'Select at least one class/stream to copy to']);
            return;
        }
        $pagesStmt = $db->prepare("SELECT * FROM enote_pages WHERE topic_id = ? AND deleted_at IS NULL ORDER BY order_number ASC");
        $pagesStmt->execute([(int) $id]);
        $pages = $pagesStmt->fetchAll();

        $created = [];
        $skipped = [];
        foreach ($targets as $target) {
            $classTarget = is_array($target) ? $this->resolveClassTargetForNotes($target, $departmentId) : ['ok' => false, 'message' => 'Invalid target'];
            if (!$classTarget['ok']) {
                $skipped[] = ['message' => $classTarget['message']];
                continue;
            }
            try {
                $db->beginTransaction();
                $db->prepare(
                    "INSERT INTO enote_topics (teacher_id, class_id, class_group_name, subject_id, department_id, title, description, learning_outcomes, cover_design, page_style, status, total_pages, shared_from_id, created_at, updated_at)
                     VALUES (:teacher_id, :class_id, :class_group_name, :subject_id, :department_id, :title, :description, :learning_outcomes, :cover_design, :page_style, 'draft', :total_pages, :shared_from_id, NOW(), NOW())"
                )->execute([
                    'teacher_id' => $teacherId,
                    'class_id' => $classTarget['class_id'],
                    'class_group_name' => $classTarget['class_group_name'],
                    'subject_id' => $topic['subject_id'],
                    'department_id' => $departmentId,
                    'title' => $topic['title'],
                    'description' => $topic['description'],
                    'learning_outcomes' => $topic['learning_outcomes'],
                    'cover_design' => $topic['cover_design'] ?? null,
                    'page_style' => $topic['page_style'] ?? 'book',
                    'total_pages' => count($pages),
                    'shared_from_id' => (int) $id,
                ]);
                $newTopicId = (int) $db->lastInsertId();
                $insertPage = $db->prepare(
                    "INSERT INTO enote_pages (topic_id, order_number, title, content, is_active, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, NOW(), NOW())"
                );
                foreach ($pages as $page) {
                    $insertPage->execute([$newTopicId, $page['order_number'], $page['title'], $page['content'], $page['is_active']]);
                }
                $db->commit();
                $created[] = ['id' => $newTopicId, 'class_id' => $classTarget['class_id'], 'class_group_name' => $classTarget['class_group_name']];
            } catch (\PDOException $e) {
                $db->rollBack();
                error_log('Failed to copy shared topic: ' . $e->getMessage());
                $skipped[] = ['message' => 'Failed to copy to this class/stream'];
            }
        }
        if (!$created) {
            $this->error('Could not copy to any of the selected classes/streams', 422, ['skipped' => $skipped]);
            return;
        }
        $this->success(['created' => $created, 'skipped' => $skipped], count($created) . ' cop' . (count($created) === 1 ? 'y' : 'ies') . ' added to your eNotes as drafts');
    }
}
