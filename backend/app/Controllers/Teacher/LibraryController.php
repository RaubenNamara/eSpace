<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Utils\LibraryAudience;
use eSpace\App\Utils\MimeType;
use eSpace\App\Utils\CoverDesign;
use eSpace\App\Controllers\Controller;
use eSpace\App\Services\NotificationService;
use eSpace\App\Services\DepartmentContent;

/**
 * Teacher Library Controller
 *
 * Handles PDF library resource management for teachers. Books are scoped to the teacher's
 * department, a subject in that department, and a class in that department - mirroring how
 * eNotes topics are scoped - and are only visible to students once published.
 */
class LibraryController extends Controller
{
    private const MAX_FILE_SIZE = 50 * 1024 * 1024; // 50MB
    private const UPLOAD_SUBDIR = 'library';

    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /**
     * create()/replaceFile() receive multipart/form-data (they carry a file), where every field
     * - including a checkbox's value - arrives as a plain string ("true"/"1"/"false"/"0"), unlike
     * update()'s JSON body where it could already be a real boolean. Handles both.
     */
    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * The value the books this user manages are picked out by (see scopeClause()): for a teacher,
     * their teachers.id. SchoolLibraryController (HOD and admin) overrides it.
     */
    protected function getTeacherId(): ?int
    {
        if (($_SESSION['role'] ?? null) === 'hod') {
            return $_SESSION['teacher_id'] ?? null;
        }
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Which books this user manages: a teacher's own - and, when their HOD allows it, every book in
     * that department (Services/DepartmentContent). A HOD's department and an admin's whole school
     * override it.
     */
    protected function scopeClause(string $alias, string $placeholder): string
    {
        return DepartmentContent::editable($alias, 'uploaded_by', $placeholder, (int) $this->getTeacherId());
    }

    /**
     * What this user may OPEN: everything they may change (scopeClause()), plus everything in
     * their department - a teacher sees colleagues' work read-only (Services/DepartmentContent).
     */
    protected function viewClause(string $alias, string $placeholder): string
    {
        $edit = $this->scopeClause($alias, $placeholder);
        $dept = $this->getActiveDepartmentId();
        return $dept ? "({$edit} OR {$alias}department_id = " . (int) $dept . ")" : $edit;
    }

    /** Whether this user may change one row (their own, or as a department editor) */
    protected function canEditRow($db, int $id): bool
    {
        $stmt = $db->prepare("SELECT 1 FROM library_books WHERE id = :id AND " . $this->scopeClause('', ':teacher_id') . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $this->getTeacherId()]);
        return (bool) $stmt->fetch();
    }

    /** The department a new book goes to (and an edited one is checked against) */
    protected function writeDepartmentId(array $data, ?int $current): ?int
    {
        return $this->getTeacherDepartmentId();
    }

    /** Whether a book must be aimed at a class (a teacher's must; a HOD or admin may give it to the whole department) */
    protected function classTargetRequired(): bool
    {
        return true;
    }

    /** Whether an edit may move a book to another department (only an admin's) */
    protected function canMoveDepartment(): bool
    {
        return false;
    }

    /** Who is recorded as uploading a new book */
    protected function uploaderColumns(): array
    {
        $id = $this->getTeacherId();
        return ['uploaded_by' => $id, 'uploader_role' => 'teacher', 'uploader_id' => $id];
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

    /** The students a book is aimed at (sde = their enrollment, sde_c = its class) */
    private const AUDIENCE_MATCH = "sde.department_id = lb.department_id AND sde.deleted_at IS NULL AND sde.status = 'active'
        AND ((lb.class_id IS NULL AND lb.class_group_name IS NULL)
             OR sde.class_id = lb.class_id
             OR (lb.class_group_name IS NOT NULL AND sde_c.name = lb.class_group_name))";

    /** AUDIENCE_MATCH, or - for a book whose classes were ticked - exactly those streams */
    private function audienceMatch(\PDO $db): string
    {
        if (!LibraryAudience::exists($db)) {
            return self::AUDIENCE_MATCH;
        }
        return "sde.department_id = lb.department_id AND sde.deleted_at IS NULL AND sde.status = 'active'
            AND (EXISTS (SELECT 1 FROM library_book_classes lbc_me WHERE lbc_me.book_id = lb.id AND lbc_me.class_id = sde.class_id)
                 OR (NOT EXISTS (SELECT 1 FROM library_book_classes lbc_any WHERE lbc_any.book_id = lb.id)
                     AND ((lb.class_id IS NULL AND lb.class_group_name IS NULL)
                          OR sde.class_id = lb.class_id
                          OR (lb.class_group_name IS NOT NULL AND sde_c.name = lb.class_group_name))))";
    }

    /**
     * The streams ticked in the teacher's form (class_ids): checked against the department, the
     * first one kept as the book's class (its label). null when the form didn't send a list.
     * @return array{ok: bool, ids: int[], class_id: ?int, class_group_name: ?string, message: ?string}|null
     */
    private function tickedClasses(\PDO $db, array $data, int $departmentId): ?array
    {
        $ids = LibraryAudience::fromRequest($data);
        if ($ids === null) {
            return null;
        }
        $ids = LibraryAudience::validIds($db, $ids, $departmentId);
        if (!$ids) {
            return ['ok' => false, 'ids' => [], 'class_id' => null, 'class_group_name' => null, 'message' => 'Tick at least one class that can see this book'];
        }
        return ['ok' => true, 'ids' => $ids, 'class_id' => $ids[0], 'class_group_name' => null, 'message' => null];
    }

    /** Tells the learners of each ticked stream (or the book's one class) about a newly published book */
    private function notifyNewBook(int $departmentId, array $classIds, ?int $classId, ?string $classGroupName, string $title, int $bookId): void
    {
        $service = new NotificationService();
        $message = "A new library resource \"{$title}\" is now available.";
        if ($classIds) {
            foreach ($classIds as $cid) {
                $service->notifyDepartmentClass($departmentId, (int) $cid, 'new_library_resource', 'New eLibrary resource', $message, ['book_id' => $bookId], null);
            }
            return;
        }
        $service->notifyDepartmentClass($departmentId, $classId, 'new_library_resource', 'New eLibrary resource', $message, ['book_id' => $bookId], $classGroupName);
    }

    /**
     * Who has read a book: every student it's aimed at, with how far they got
     * GET /teacher/library/{id}/readers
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
        $stmt = $db->prepare("SELECT id FROM library_books WHERE id = :id AND " . $this->viewClause('', ':teacher_id') . " AND deleted_at IS NULL");
        $stmt->execute(['id' => (int) $id, 'teacher_id' => $teacherId]);
        if (!$stmt->fetch()) {
            $this->notFound('Book not found');
            return;
        }

        $stmt = $db->prepare(
            "SELECT st.id, st.first_name, st.last_name, st.gender,
                    CONCAT(sde_c.name, IF(sde_c.stream_name IS NULL OR sde_c.stream_name = '', '', CONCAT('-', sde_c.stream_name))) AS class_label,
                    pr.percentage_completed, pr.current_page, pr.last_read_at, pr.updated_at AS progress_at
             FROM library_books lb
             INNER JOIN student_department_enrollments sde ON 1 = 1
             LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
             INNER JOIN students st ON st.id = sde.student_id AND st.deleted_at IS NULL
             LEFT JOIN library_progress pr ON pr.book_id = lb.id AND pr.student_id = st.id
             WHERE lb.id = :id AND " . $this->audienceMatch($db) . "
             GROUP BY st.id
             ORDER BY st.first_name, st.last_name"
        );
        $stmt->execute(['id' => (int) $id]);
        $students = array_map(static function (array $row): array {
            $percent = $row['percentage_completed'] !== null ? (int) round((float) $row['percentage_completed']) : null;
            return [
                'id' => (int) $row['id'],
                'name' => trim($row['first_name'] . ' ' . $row['last_name']),
                'gender' => $row['gender'],
                'class_label' => $row['class_label'],
                'percent' => $percent,
                'current_page' => $row['current_page'] !== null ? (int) $row['current_page'] : null,
                'last_at' => $row['last_read_at'] ?? $row['progress_at'],
                'completed' => $percent !== null && $percent >= 95,
            ];
        }, $stmt->fetchAll(\PDO::FETCH_ASSOC));

        $this->success(['students' => $students]);
    }

    /**
     * Get all books uploaded by the teacher
     * GET /teacher/library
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

        $status = $this->query('status', '');
        $subjectId = $this->query('subject_id', '');
        $search = $this->query('search', '');

        $db = $this->getDb();

        // ?scope=department: the colleagues' work in this department (read-only unless this
        // teacher is a department editor). Otherwise a teacher's own list - the HOD and admin
        // subclasses list everything they manage.
        if ($this->query('scope', '') === 'department') {
            $where = ['lb.department_id = ' . (int) $this->getActiveDepartmentId(), 'NOT (lb.uploaded_by <=> :teacher_id)', 'lb.deleted_at IS NULL'];
        } elseif (static::class === self::class) {
            $where = ['lb.uploaded_by = :teacher_id', 'lb.deleted_at IS NULL'];
        } else {
            $where = [$this->scopeClause('lb.', ':teacher_id'), 'lb.deleted_at IS NULL'];
        }
        $params = ['teacher_id' => $teacherId, 'teacher_edit' => $teacherId];

        if (!empty($status)) {
            $where[] = 'lb.status = :status';
            $params['status'] = $status;
        }

        $departmentFilter = (int) $this->query('department_id', 0);
        if ($departmentFilter) {
            $where[] = 'lb.department_id = :department_filter';
            $params['department_filter'] = $departmentFilter;
        }

        if (!empty($subjectId)) {
            $where[] = 'lb.subject_id = :subject_id';
            $params['subject_id'] = $subjectId;
        }

        if (!empty($search)) {
            $where[] = '(lb.title LIKE :search OR lb.description LIKE :search)';
            $params['search'] = "%{$search}%";
        }

        $whereClause = implode(' AND ', $where);

        // Each book also carries how far its audience has got: the students it's aimed at
        // (same rule students see it by), how many have opened it, finished it (read to 95%+),
        // and the average share read among those who opened it
        $sql = "SELECT lb.*,
                       CASE WHEN " . $this->scopeClause('lb.', ':teacher_edit') . " THEN 1 ELSE 0 END AS can_edit,
                       s.name as subject_name,
                       s.code as subject_code,
                       c.name as class_name,
                       c.level as class_level,
                       c.stream_name as class_stream_name,
                       d.name as department_name,
                       d.code as department_code,
                       CASE lb.uploader_role
                           WHEN 'admin' THEN 'School admin'
                           WHEN 'hod' THEN COALESCE(CONCAT(h.first_name, ' ', h.last_name), 'Head of department')
                           ELSE CONCAT(t.first_name, ' ', t.last_name)
                       END AS uploader_name,
                       (SELECT COUNT(DISTINCT sde.student_id) FROM student_department_enrollments sde
                        LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                        WHERE " . $this->audienceMatch($db) . ") AS audience,
                       COALESCE(lp.readers, 0) AS readers,
                       COALESCE(lp.finished, 0) AS finished,
                       lp.avg_read
                FROM library_books lb
                LEFT JOIN subjects s ON lb.subject_id = s.id
                LEFT JOIN classes c ON lb.class_id = c.id
                LEFT JOIN departments d ON d.id = lb.department_id
                LEFT JOIN teachers t ON t.id = lb.uploaded_by
                LEFT JOIN hods h ON lb.uploader_role = 'hod' AND h.id = lb.uploader_id
                LEFT JOIN (
                    SELECT book_id, COUNT(DISTINCT student_id) AS readers,
                           COUNT(DISTINCT CASE WHEN percentage_completed >= 95 THEN student_id END) AS finished,
                           ROUND(AVG(percentage_completed)) AS avg_read
                    FROM library_progress GROUP BY book_id
                ) lp ON lp.book_id = lb.id
                WHERE {$whereClause}
                ORDER BY lb.updated_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $books = $stmt->fetchAll();
        $ticked = LibraryAudience::forBooks($db, array_column($books, 'id'));
        foreach ($books as &$b) {
            $b['audience_classes'] = $ticked[(int) $b['id']] ?? [];
        }
        unset($b);

        $this->success(['books' => $books]);
    }

    /**
     * "Preview as Student" - the eLibrary exactly as a student enrolled in the given class would
     * see it (published books scoped to this teacher's department + that class).
     * GET /teacher/library/preview?class_id=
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
        $this->success(['books' => $service->getLibraryBooks($departmentId, $classId)]);
    }

    /**
     * Get a single book
     * GET /teacher/library/{id}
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

        $sql = "SELECT lb.*,
                       s.name as subject_name,
                       s.code as subject_code,
                       c.name as class_name,
                       c.level as class_level,
                       c.stream_name as class_stream_name
                FROM library_books lb
                LEFT JOIN subjects s ON lb.subject_id = s.id
                LEFT JOIN classes c ON lb.class_id = c.id
                WHERE lb.id = :id AND " . $this->viewClause('lb.', ':teacher_id') . " AND lb.deleted_at IS NULL";

        $stmt = $db->prepare($sql);
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $book = $stmt->fetch();

        if (!$book) {
            $this->notFound('Book not found');
            return;
        }

        $book['can_edit'] = $this->canEditRow($db, $id);
        $book['audience_classes'] = LibraryAudience::forBooks($db, [$id])[$id] ?? [];
        $this->success($book);
    }

    /**
     * Upload a new PDF to the library
     * POST /teacher/library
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

        $errors = $this->validateRequired(['title', 'subject_id']);
        if (!empty($errors)) {
            $this->validationError($errors);
            return;
        }

        $db = $this->getDb();

        $departmentId = $this->writeDepartmentId($data, null);
        if (!$departmentId) {
            $this->error('Choose the department this book is for', 403);
            return;
        }

        // Verify subject belongs to the book's department
        $stmt = $db->prepare("SELECT id FROM subjects WHERE id = :subject_id AND department_id = :department_id");
        $stmt->execute(['subject_id' => $data['subject_id'], 'department_id' => $departmentId]);
        if (!$stmt->fetch()) {
            $this->validationError(['subject_id' => 'Subject not found in your department']);
            return;
        }

        // Verify class/class-level is real and present in the department (individual stream or
        // "All Streams" for a class level)
        $classTarget = $this->tickedClasses($db, $data, $departmentId)
            ?? $this->resolveClassTarget($data, $departmentId, $this->classTargetRequired());
        if (!$classTarget['ok']) {
            $this->validationError(['class_id' => $classTarget['message']]);
            return;
        }
        $tickedIds = $classTarget['ids'] ?? [];
        if ($tickedIds) {
            LibraryAudience::ensureSchema($db);
        }

        $upload = $this->handleUpload();
        if ($upload === null) {
            return; // handleUpload() already sent the error response
        }

        $status = in_array($data['status'] ?? 'draft', ['draft', 'published', 'archived'], true) ? $data['status'] : 'draft';
        $allowDownload = $this->toBool($data['allow_download'] ?? false) ? 1 : 0;

        $sanitizedData = [
            'title' => htmlspecialchars(trim($data['title']), ENT_QUOTES, 'UTF-8'),
            'description' => !empty($data['description']) ? htmlspecialchars(trim($data['description']), ENT_QUOTES, 'UTF-8') : null,
            'subject_id' => (int) $data['subject_id'],
            'class_id' => $classTarget['class_id'],
            'class_group_name' => $classTarget['class_group_name'],
            'department_id' => $departmentId,
            'status' => $status,
            'author' => mb_substr(trim(strip_tags((string) ($data['author'] ?? ''))), 0, 100) ?: null
        ];

        $sql = "INSERT INTO library_books
                    (title, description, author, subject_id, class_id, class_group_name, department_id, file_path, file_type, file_size,
                     allow_download, uploaded_by, uploader_role, uploader_id, is_approved, status, published_at, created_at, updated_at)
                VALUES
                    (:title, :description, :author, :subject_id, :class_id, :class_group_name, :department_id, :file_path, :file_type, :file_size,
                     :allow_download, :uploaded_by, :uploader_role, :uploader_id, 1, :status, :published_at, NOW(), NOW())";

        $stmt = $db->prepare($sql);

        try {
            $stmt->execute(array_merge($sanitizedData, $this->uploaderColumns(), [
                'file_path' => $upload['url'],
                'file_type' => $upload['type'],
                'file_size' => $upload['size'],
                'allow_download' => $allowDownload,
                'published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null
            ]));

            $bookId = (int) $db->lastInsertId();
            if ($tickedIds) {
                LibraryAudience::save($db, $bookId, $tickedIds);
            }

            if ($sanitizedData['status'] === 'published') {
                $this->notifyNewBook($departmentId, $tickedIds, $sanitizedData['class_id'], $sanitizedData['class_group_name'], $sanitizedData['title'], $bookId);
            }

            $this->success([
                'id' => $bookId,
                'title' => $sanitizedData['title'],
                'status' => $sanitizedData['status']
            ], 'Book uploaded successfully');
        } catch (\PDOException $e) {
            @unlink($upload['path']);
            \eSpace\App\Services\PresentationToPdf::remove($upload['path']);
            error_log('Failed to save library book: ' . $e->getMessage());
            $this->error('Failed to save library book', 500);
        }
    }

    /**
     * Update book metadata (title/description/subject/class/status/allow_download). Does not
     * touch the file itself - see replaceFile() for swapping the underlying document.
     * PUT /teacher/library/{id}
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

        $stmt = $db->prepare("SELECT id, status, title, department_id, class_id, class_group_name FROM library_books WHERE id = :id AND " . $this->scopeClause('', ':teacher_id') . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $book = $stmt->fetch();

        if (!$book) {
            $this->notFound('Book not found');
            return;
        }

        $oldStatus = $book['status'];
        $newStatus = $data['status'] ?? $oldStatus;

        $updates = [];
        $params = ['id' => $id];

        if (!empty($data['title'])) {
            $updates[] = 'title = :title';
            $params['title'] = htmlspecialchars(trim($data['title']), ENT_QUOTES, 'UTF-8');
        }

        if (array_key_exists('description', $data)) {
            $desc = trim((string) $data['description']);
            $updates[] = 'description = :description';
            $params['description'] = $desc !== '' ? htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') : null;
        }

        // The book's department - an admin may move it to another one
        $bookDepartment = (int) $book['department_id'];
        $targetDepartment = $bookDepartment;
        if ($this->canMoveDepartment() && !empty($data['department_id']) && (int) $data['department_id'] !== $bookDepartment) {
            $targetDepartment = (int) $this->writeDepartmentId($data, $bookDepartment);
            if (!$targetDepartment) {
                $this->validationError(['department_id' => 'Department not found']);
                return;
            }
            if (empty($data['subject_id']) || (!array_key_exists('class_id', $data) && !array_key_exists('scope', $data))) {
                $this->validationError(['department_id' => 'Choose a subject and classes in the new department']);
                return;
            }
            $updates[] = 'department_id = :department_id';
            $params['department_id'] = $targetDepartment;
        }

        if (!empty($data['subject_id'])) {
            if ($this->canMoveDepartment() || ($_SESSION['role'] ?? '') === 'hod') {
                $check = $db->prepare('SELECT id FROM subjects WHERE id = ? AND department_id = ?');
                $check->execute([(int) $data['subject_id'], $targetDepartment]);
                if (!$check->fetch()) {
                    $this->validationError(['subject_id' => 'Subject not found in that department']);
                    return;
                }
            }
            $updates[] = 'subject_id = :subject_id';
            $params['subject_id'] = (int) $data['subject_id'];
        }

        $tickedIds = null; // the new class list, when the form sent one
        if (array_key_exists('class_ids', $data) || array_key_exists('class_id', $data) || array_key_exists('class_group_name', $data) || array_key_exists('scope', $data)) {
            $departmentId = $this->canMoveDepartment() ? $targetDepartment : $this->writeDepartmentId($data, $bookDepartment);
            if (!$departmentId) {
                $this->error('Teacher must be assigned to a department', 403);
                return;
            }
            $classTarget = $this->tickedClasses($db, $data, (int) $departmentId)
                ?? $this->resolveClassTarget($data, $departmentId, $this->classTargetRequired());
            // a class picked the old way (HOD/admin) clears any ticked list
            $tickedIds = $classTarget['ids'] ?? [];
            if (!$classTarget['ok']) {
                $this->validationError(['class_id' => $classTarget['message']]);
                return;
            }
            $updates[] = 'class_id = :class_id';
            $params['class_id'] = $classTarget['class_id'];
            $updates[] = 'class_group_name = :class_group_name';
            $params['class_group_name'] = $classTarget['class_group_name'];
        }

        if (!empty($data['status']) && in_array($data['status'], ['draft', 'published', 'archived'], true)) {
            $updates[] = 'status = :status';
            $params['status'] = $data['status'];
        }

        if (array_key_exists('author', $data)) {
            $author = mb_substr(trim(strip_tags((string) $data['author'])), 0, 100);
            $updates[] = 'author = :author';
            $params['author'] = $author !== '' ? $author : null;
        }

        // A cover designed in eSpace (template, colour, picture, words); null goes back to the
        // cover picture / first page
        if (array_key_exists('cover_design', $data)) {
            $design = $data['cover_design'] === null ? null : CoverDesign::normalize($data['cover_design'], ['/uploads/' . self::COVER_SUBDIR . '/', '/uploads/enotes/']);
            if ($data['cover_design'] !== null && $design === null) {
                $this->validationError(['cover_design' => 'That cover design is not valid']);
                return;
            }
            $updates[] = 'cover_design = :cover_design';
            $params['cover_design'] = $design;
        }

        if (array_key_exists('allow_download', $data)) {
            $updates[] = 'allow_download = :allow_download';
            $params['allow_download'] = $this->toBool($data['allow_download']) ? 1 : 0;
        }

        if (empty($updates)) {
            $this->error('No fields to update', 400);
            return;
        }

        $updates[] = 'updated_at = NOW()';
        $sql = "UPDATE library_books SET " . implode(', ', $updates) . " WHERE id = :id";

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            if ($tickedIds !== null && ($tickedIds || LibraryAudience::exists($db))) {
                LibraryAudience::save($db, $id, $tickedIds);
            }

            if ($oldStatus !== 'published' && $newStatus === 'published') {
                $updateSql = "UPDATE library_books SET published_at = NOW() WHERE id = :id";
                $updateStmt = $db->prepare($updateSql);
                $updateStmt->execute(['id' => $id]);

                $title = !empty($data['title']) ? trim($data['title']) : $book['title'];
                $classId = $params['class_id'] ?? ($book['class_id'] !== null ? (int) $book['class_id'] : null);
                $classGroupName = $params['class_group_name'] ?? $book['class_group_name'];
                $notifyIds = $tickedIds ?? array_column(LibraryAudience::forBooks($db, [$id])[$id] ?? [], 'id');
                $this->notifyNewBook((int) ($params['department_id'] ?? $book['department_id']), $notifyIds, $classId, $classGroupName, $title, $id);
            }

            $this->success([], 'Book updated successfully');
        } catch (\PDOException $e) {
            error_log('Failed to update library book: ' . $e->getMessage());
            $this->error('Failed to update library book', 500);
        }
    }

    /**
     * Replace the underlying file (e.g. a corrected PDF) without touching title/description/
     * subject/class/status/allow_download or losing the book's id/history. Same validation as a
     * fresh upload; the old physical file is deleted only after the new one is confirmed valid
     * and the DB row is updated, so a failed replace never leaves the book without a file.
     * POST /teacher/library/{id}/replace-file
     */
    public function replaceFile($id): void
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

        $stmt = $db->prepare("SELECT id, file_path, cover_image FROM library_books WHERE id = :id AND " . $this->scopeClause('', ':teacher_id') . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $book = $stmt->fetch();

        if (!$book) {
            $this->notFound('Book not found');
            return;
        }

        $upload = $this->handleUpload();
        if ($upload === null) {
            return; // handleUpload() already sent the error response
        }

        try {
            $updateStmt = $db->prepare(
                "UPDATE library_books SET file_path = :file_path, file_type = :file_type, file_size = :file_size, updated_at = NOW() WHERE id = :id"
            );
            $updateStmt->execute([
                'file_path' => $upload['url'],
                'file_type' => $upload['type'],
                'file_size' => $upload['size'],
                'id' => $id
            ]);

            // An automatic cover was a picture of the OLD file's first page - drop it so the
            // teacher's library page regenerates it from the new file. A cover the teacher
            // uploaded themselves is kept.
            if ($this->isAutoCover($book['cover_image'] ?? null)) {
                $this->deleteCoverFile($book['cover_image']);
                $db->prepare("UPDATE library_books SET cover_image = NULL WHERE id = :id")->execute(['id' => $id]);
            }

            // Old file's path is root-relative (e.g. '/uploads/library/xyz.pdf') - resolve it back
            // to a real filesystem path the same way handleUpload() builds new ones, then remove
            // it now that the new file is safely referenced by the DB row.
            $oldRelative = ltrim((string) $book['file_path'], '/');
            if (str_starts_with($oldRelative, 'uploads/' . self::UPLOAD_SUBDIR . '/')) {
                $oldPath = __DIR__ . '/../../../public/' . $oldRelative;
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
                \eSpace\App\Services\PresentationToPdf::remove($oldPath);
            }

            $this->success([
                'file_path' => $upload['url'],
                'file_type' => $upload['type'],
                'file_size' => $upload['size']
            ], 'File replaced successfully');
        } catch (\PDOException $e) {
            @unlink($upload['path']);
            \eSpace\App\Services\PresentationToPdf::remove($upload['path']);
            error_log('Failed to replace library book file: ' . $e->getMessage());
            $this->error('Failed to replace file', 500);
        }
    }

    private const COVER_SUBDIR = 'library/covers';
    private const MAX_COVER_SIZE = 8 * 1024 * 1024; // 8MB

    /** Covers generated in the browser from the PDF's first page are saved with this prefix. */
    private function isAutoCover(?string $coverPath): bool
    {
        return $coverPath !== null && str_starts_with(basename($coverPath), 'auto_');
    }

    private function deleteCoverFile(?string $coverPath): void
    {
        $relative = ltrim((string) $coverPath, '/');
        if ($relative !== '' && str_starts_with($relative, 'uploads/' . self::COVER_SUBDIR . '/')) {
            $path = __DIR__ . '/../../../public/' . $relative;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Set a book's cover picture - either the PDF's first page rendered in the teacher's browser
     * (auto=1) or an image the teacher chose. Stored under uploads/library/covers/, downscaled to
     * shelf size when GD is available.
     * POST /teacher/library/{id}/cover   (multipart: cover, auto)
     */
    public function uploadCover($id): void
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
        $stmt = $db->prepare("SELECT id, cover_image FROM library_books WHERE id = :id AND " . $this->scopeClause('', ':teacher_id') . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $book = $stmt->fetch();
        if (!$book) {
            $this->notFound('Book not found');
            return;
        }

        $file = $_FILES['cover'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $this->error('No cover image uploaded', 400);
            return;
        }
        if ($file['size'] > self::MAX_COVER_SIZE) {
            $this->error('Cover image must be under 8MB', 400);
            return;
        }

        $mimeType = MimeType::detect($file['tmp_name'], $file['name'] ?? null);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extensions[$mimeType]) || @getimagesize($file['tmp_name']) === false) {
            $this->error('Cover must be a JPEG, PNG or WebP image', 400);
            return;
        }

        // purpose=art: a picture to use inside a designed cover - stored, but the book's cover
        // picture is left as it is (the design is saved with the book's other details)
        $art = ($_POST['purpose'] ?? '') === 'art';
        $auto = !$art && $this->toBool($_POST['auto'] ?? false);
        // A background auto-cover must never overwrite a cover the teacher chose themselves
        // (e.g. a stale auto-generation finishing after they uploaded their own).
        if ($auto && !empty($book['cover_image']) && !$this->isAutoCover($book['cover_image'])) {
            $this->success(['cover_image' => $book['cover_image']], 'Custom cover kept');
            return;
        }

        $dir = __DIR__ . '/../../../public/uploads/' . self::COVER_SUBDIR . '/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $this->error('Could not save cover image', 500);
            return;
        }

        $filename = ($art ? 'art_' : ($auto ? 'auto_' : 'cover_')) . $id . '_' . bin2hex(random_bytes(6)) . '.' . $extensions[$mimeType];
        $path = $dir . $filename;
        if (!move_uploaded_file($file['tmp_name'], $path)) {
            $this->error('Could not save cover image', 500);
            return;
        }

        try {
            $this->shrinkCover($path, $mimeType);
        } catch (\Throwable $e) {
            error_log('Library cover resize skipped: ' . $e->getMessage());
        }

        $url = '/uploads/' . self::COVER_SUBDIR . '/' . $filename;
        if ($art) {
            $this->success(['image' => $url], 'Picture ready');
            return;
        }
        $db->prepare("UPDATE library_books SET cover_image = :cover, updated_at = NOW() WHERE id = :id")
            ->execute(['cover' => $url, 'id' => $id]);

        // The browser that rendered an auto-cover also learned the PDF's page count - the shelf
        // uses it for the book's thickness.
        $totalPages = (int) ($_POST['total_pages'] ?? 0);
        if ($auto && $totalPages > 0 && $totalPages < 100000) {
            $db->prepare("UPDATE library_books SET total_pages = :pages WHERE id = :id")
                ->execute(['pages' => $totalPages, 'id' => $id]);
        }
        $this->deleteCoverFile($book['cover_image'] ?? null);

        $this->success(['cover_image' => $url], 'Cover saved');
    }

    /**
     * Remove a book's cover picture (the shelf falls back to a printed jacket design).
     * DELETE /teacher/library/{id}/cover
     */
    public function deleteCover($id): void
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
        $stmt = $db->prepare("SELECT id, cover_image FROM library_books WHERE id = :id AND " . $this->scopeClause('', ':teacher_id') . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        $book = $stmt->fetch();
        if (!$book) {
            $this->notFound('Book not found');
            return;
        }

        $db->prepare("UPDATE library_books SET cover_image = NULL, updated_at = NOW() WHERE id = :id")->execute(['id' => $id]);
        $this->deleteCoverFile($book['cover_image'] ?? null);
        $this->success([], 'Cover removed');
    }

    /** Downscales a cover to at most 600px wide - it's only ever shown at shelf size. */
    private function shrinkCover(string $path, string $mimeType): void
    {
        if (!extension_loaded('gd')) {
            return;
        }
        [$width, $height] = getimagesize($path) ?: [0, 0];
        $maxWidth = 600;
        if ($width <= $maxWidth || $height <= 0) {
            return;
        }
        $source = match ($mimeType) {
            'image/jpeg' => imagecreatefromjpeg($path),
            'image/png' => imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($path) : false,
            default => false,
        };
        if (!$source) {
            return;
        }
        $newHeight = (int) round($height * $maxWidth / $width);
        $resized = imagecreatetruecolor($maxWidth, $newHeight);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
        match ($mimeType) {
            'image/jpeg' => imagejpeg($resized, $path, 85),
            'image/png' => imagepng($resized, $path, 6),
            'image/webp' => function_exists('imagewebp') ? imagewebp($resized, $path, 85) : null,
            default => null,
        };
        imagedestroy($source);
        imagedestroy($resized);
    }

    /**
     * Delete a book (soft delete)
     * DELETE /teacher/library/{id}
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

        $stmt = $db->prepare("SELECT id FROM library_books WHERE id = :id AND " . $this->scopeClause('', ':teacher_id') . " AND deleted_at IS NULL");
        $stmt->execute(['id' => $id, 'teacher_id' => $teacherId]);
        if (!$stmt->fetch()) {
            $this->notFound('Book not found');
            return;
        }

        try {
            $stmt = $db->prepare("UPDATE library_books SET deleted_at = NOW() WHERE id = :id");
            $stmt->execute(['id' => $id]);

            $this->success([], 'Book deleted successfully');
        } catch (\PDOException $e) {
            error_log('Failed to delete library book: ' . $e->getMessage());
            $this->error('Failed to delete library book', 500);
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
        $stmt = $db->prepare("SELECT id FROM library_books WHERE id IN ($placeholders) AND " . $this->scopeClause('', '?') . " AND deleted_at IS NULL");
        $stmt->execute([...$ids, $teacherId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'id'));
    }

    /**
     * Turn students' downloading (and saving for offline reading) on or off across selected books.
     * POST /teacher/library/bulk-download  { ids: [...], allow: true|false }
     */
    public function bulkDownload(): void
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
            $this->validationError(['ids' => 'No valid resources selected']);
            return;
        }

        $allow = $this->toBool($data['allow'] ?? false) ? 1 : 0;
        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        try {
            $stmt = $db->prepare("UPDATE library_books SET allow_download = ?, updated_at = NOW() WHERE id IN ($placeholders)");
            $stmt->execute([$allow, ...$ids]);
            $this->success(['updated' => count($ids)], count($ids) . ' resource(s) updated');
        } catch (\PDOException $e) {
            error_log('Failed to bulk update library downloads: ' . $e->getMessage());
            $this->error('Failed to update resources', 500);
        }
    }

    /**
     * Bulk status change (draft/published/archived) across selected books.
     * POST /teacher/library/bulk-status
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
            $this->validationError(['ids' => 'No valid resources selected']);
            return;
        }

        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        try {
            $publishedAtClause = $status === 'published' ? ", published_at = NOW()" : "";
            $sql = "UPDATE library_books SET status = ?{$publishedAtClause}, updated_at = NOW() WHERE id IN ($placeholders)";
            $stmt = $db->prepare($sql);
            $stmt->execute([$status, ...$ids]);

            $this->success(['updated' => count($ids)], count($ids) . ' resource(s) updated');
        } catch (\PDOException $e) {
            error_log('Failed to bulk update library books: ' . $e->getMessage());
            $this->error('Failed to update resources', 500);
        }
    }

    /**
     * Bulk soft delete across selected books.
     * POST /teacher/library/bulk-delete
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
            $this->validationError(['ids' => 'No valid resources selected']);
            return;
        }

        $db = $this->getDb();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        try {
            $stmt = $db->prepare("UPDATE library_books SET deleted_at = NOW() WHERE id IN ($placeholders)");
            $stmt->execute($ids);

            $this->success(['deleted' => count($ids)], count($ids) . ' resource(s) deleted');
        } catch (\PDOException $e) {
            error_log('Failed to bulk delete library books: ' . $e->getMessage());
            $this->error('Failed to delete resources', 500);
        }
    }

    /**
     * CSV export of selected books (or, with no ids, every book matching the current filters).
     * POST /teacher/library/bulk-export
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
        $where = [$this->scopeClause('lb.', '?'), 'lb.deleted_at IS NULL'];
        $params = [$teacherId];

        if (!empty($ids)) {
            $where[] = 'lb.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        $sql = "SELECT lb.title, lb.status, s.name as subject_name, c.name as class_name, lb.class_group_name,
                       lb.file_size, lb.created_at, lb.updated_at
                FROM library_books lb
                LEFT JOIN subjects s ON lb.subject_id = s.id
                LEFT JOIN classes c ON lb.class_id = c.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY lb.updated_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['class'] = $row['class_name'] ?? $row['class_group_name'] ?? '';
        }

        $this->downloadCsv('library.csv', [
            'Title' => 'title',
            'Status' => 'status',
            'Subject' => 'subject_name',
            'Class' => 'class',
            'File Size (bytes)' => 'file_size',
            'Created At' => 'created_at',
            'Updated At' => 'updated_at',
        ], $rows);
    }

    /**
     * MIME type -> [our short type label, file extension to store]. verifyFileContent() then
     * checks the saved bytes really start with %PDF-.
     */
    // PDF only, so every book opens in the book reader. (Books uploaded earlier as PPT/PPTX
    // still open: their PDF copy is made by scripts/convert_library_presentations.php.)
    private const ALLOWED_TYPES = [
        'application/pdf' => ['pdf', 'pdf'],
    ];

    private const ALLOWED_EXTENSIONS = ['pdf'];

    private const REJECT_MESSAGE = 'Only PDF files are allowed. For a PowerPoint, save it as PDF first (File > Save As > PDF).';

    /**
     * Validate and store an uploaded PDF, returning its public URL/type/size, or null
     * (having already sent an error response) if validation fails.
     */
    private function handleUpload(): ?array
    {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->error('No file uploaded or upload error occurred', 400);
            return null;
        }

        $file = $_FILES['file'];

        if ($file['size'] > self::MAX_FILE_SIZE) {
            $this->error('File exceeds maximum size of 50MB', 400);
            return null;
        }

        // Extension is only ever used as a friendly early-out (and is never trusted for what
        // actually gets stored/served) - the real gate is the MIME sniff below plus the
        // post-move content check in verifyFileContent().
        $extension = strtolower((string) pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $this->error(self::REJECT_MESSAGE, 400);
            return null;
        }

        $mimeType = MimeType::detect($file['tmp_name'], $file['name'] ?? null);

        if (!isset(self::ALLOWED_TYPES[$mimeType])) {
            $this->error(self::REJECT_MESSAGE, 400);
            return null;
        }

        [$type, $ext] = self::ALLOWED_TYPES[$mimeType];

        $uploadDir = __DIR__ . '/../../../public/uploads/' . self::UPLOAD_SUBDIR . '/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Never trust the original filename; generate a unique one from random bytes.
        $filename = 'library_' . bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
        $filepath = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            $this->serverError('Failed to save uploaded file');
            return null;
        }

        // Re-validate actual file content after the move (MIME sniffing can be spoofed pre-upload).
        if (!$this->verifyFileContent($filepath, $type)) {
            unlink($filepath);
            $this->error(self::REJECT_MESSAGE, 400);
            return null;
        }

        return [
            'url' => '/uploads/' . self::UPLOAD_SUBDIR . '/' . $filename,
            'path' => $filepath,
            'type' => $type,
            'size' => (int) $file['size']
        ];
    }

    /**
     * Content-level check that the saved file really is what its MIME type claimed, run after
     * move_uploaded_file() so it's checking the actual bytes on disk. PDF and legacy .ppt each
     * have a distinct file-format signature; .pptx is an Office Open XML package, which is a ZIP
     * file - the ZIP signature alone doesn't distinguish it from a plain .zip or a renamed
     * .docx/.xlsx (same container format), so for pptx this also opens the archive and looks for
     * ppt/presentation.xml, an entry that only exists inside a genuine PowerPoint package.
     */
    private function verifyFileContent(string $filepath, string $type): bool
    {
        if ($type === 'pdf') {
            return substr((string) file_get_contents($filepath, false, null, 0, 5), 0, 5) === '%PDF-';
        }

        if ($type === 'ppt') {
            // Legacy binary PowerPoint files are OLE/CFBF compound documents (same container
            // format .doc/.xls also use) - the MIME sniff above is what actually distinguishes
            // them (libmagic reads into the OLE stream to identify the authoring application);
            // this is just a sanity check that it's a real OLE file at all.
            $header = (string) file_get_contents($filepath, false, null, 0, 8);
            return $header === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
        }

        if ($type === 'pptx') {
            $signature = (string) file_get_contents($filepath, false, null, 0, 4);
            if ($signature !== "PK\x03\x04") {
                return false;
            }

            if (class_exists(\ZipArchive::class)) {
                $zip = new \ZipArchive();
                if ($zip->open($filepath) !== true) {
                    return false;
                }
                $hasPresentation = $zip->locateName('ppt/presentation.xml') !== false;
                $zip->close();
                return $hasPresentation;
            }

            // ZipArchive isn't compiled in on this server - fall back to a raw-byte scan for the
            // same entry name. A ZIP's per-entry filename sits in its (uncompressed) local file
            // header, so "ppt/presentation.xml" appears as literal text in the file regardless of
            // whether the entry's *content* is compressed - not as airtight as parsing the
            // central directory, but still rejects a plain .zip or a renamed .docx/.xlsx, which
            // don't contain that path at all.
            $contents = (string) file_get_contents($filepath);
            return str_contains($contents, 'ppt/presentation.xml');
        }

        return false;
    }
}
