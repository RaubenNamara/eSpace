<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\Config\Config;

/**
 * Base Controller Class
 * 
 * Provides common functionality for all controllers.
 * Handles JSON responses, request validation, and HTTP methods.
 */

abstract class Controller
{
    protected array $requestData = [];
    protected array $queryParams = [];
    protected array $headers = [];

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->parseRequest();
        // mark sheets nobody has marked on yet move to the wide page, once after deploy
        \eSpace\App\Support\AnswerStyle::upgradeOnce();
    }

    /**
     * Parse incoming request data
     */
    protected function parseRequest(): void
    {
        $this->queryParams = $_GET;
        
        // Handle getallheaders() not available in CLI
        if (function_exists('getallheaders')) {
            $this->headers = getallheaders();
        } else {
            $this->headers = [];
            foreach ($_SERVER as $key => $value) {
                if (str_starts_with($key, 'HTTP_')) {
                    $header = str_replace('HTTP_', '', $key);
                    $header = str_replace('_', '-', $header);
                    $this->headers[$header] = $value;
                }
            }
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        
        if (strpos($contentType, 'application/json') !== false || strpos($contentType, 'json') !== false) {
            $rawInput = file_get_contents('php://input');
            if (!empty($rawInput)) {
                // a body that isn't an object ("text", 5) is no fields at all, not a crash
                $body = json_decode($rawInput, true);
                $this->requestData = is_array($body) ? $body : [];
            } else {
                $this->requestData = [];
            }
        } else {
            $this->requestData = $_POST;
        }
    }

    /**
     * Get request data
     */
    protected function input(string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->requestData;
        }

        return $this->requestData[$key] ?? $default;
    }

    /**
     * Get query parameter
     */
    protected function query(string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->queryParams;
        }

        return $this->queryParams[$key] ?? $default;
    }

    /**
     * Get header value
     */
    protected function header(string $key, mixed $default = null): mixed
    {
        return $this->headers[$key] ?? $default;
    }

    /**
     * Send JSON response
     */
    protected function json(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        // one badly encoded character (text pasted from an old Word file) must not blank the whole answer
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /**
     * Stream a CSV file download and end the request - bypasses json()/success() since a file
     * download isn't a JSON envelope. $rows is an array of associative arrays; $columns maps
     * output header label => array key, so callers don't need to pre-flatten their data.
     *
     * @param array<string, string> $columns Header label => row array key
     * @param array<int, array<string, mixed>> $rows
     */
    protected function downloadCsv(string $filename, array $columns, array $rows): void
    {
        http_response_code(200);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');

        $out = fopen('php://output', 'w');
        // Excel needs a UTF-8 BOM to render non-ASCII (e.g. names with accents) correctly.
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_keys($columns));

        foreach ($rows as $row) {
            fputcsv($out, array_map(fn($key) => self::csvCell($row[$key] ?? ''), array_values($columns)));
        }

        fclose($out);
        exit;
    }

    /**
     * Text that starts like a formula (=, +, -, @) runs as one when the file is opened in Excel, so
     * someone could put a formula in a name and have it run on the computer of whoever downloads the
     * list. A quote in front keeps it as text; real numbers, phone numbers included, stay as they are.
     */
    public static function csvCell(mixed $value): mixed
    {
        if (!is_string($value) || $value === '' || !str_contains("=+-@\t\r", $value[0])) {
            return $value;
        }
        return preg_match('/^[+-]?[\d\s().,-]+%?$/', $value) ? $value : "'" . $value;
    }

    /**
     * Send success response
     */
    protected function success(array $data = [], string $message = 'Success'): void
    {
        $this->json([
            'success' => true,
            'message' => $message,
            'data' => $data
        ], 200);
    }

    /**
     * Send error response
     */
    public function error(string $message, int $statusCode = 400, array $errors = [], bool $hide = false): void
    {
        // A server error gets a short reference code, on the answer and on the error_log line, so
        // support can find what happened from what the person reads out ("ref ABC123" in the log)
        $ref = null;
        if ($statusCode >= 500) {
            $ref = strtoupper(bin2hex(random_bytes(3)));
            $where = ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . strtok($_SERVER['REQUEST_URI'] ?? '', '?');
            error_log("[ref {$ref}] {$statusCode} ({$where}): {$message}");
        }

        // A database error names tables and columns - it goes to the log, not the browser
        if (!Config::isDebug()) {
            if (self::namesInternals($message)) {
                if ($ref === null) {
                    error_log("{$statusCode} answer hidden: {$message}");
                }
                $message = 'An error occurred';
            } elseif ($statusCode >= 500 && $hide) {
                $message = 'An error occurred';
            }
            array_walk_recursive($errors, static function (&$text): void {
                if (is_string($text) && self::namesInternals($text)) {
                    error_log("field error hidden: {$text}");
                    $text = 'This could not be checked. Please try again.';
                }
            });
        }

        $response = [
            'success' => false,
            'message' => $message
        ];
        if ($ref !== null) {
            $response['ref'] = $ref;
        }

        if (!empty($errors)) {
            $response['errors'] = $errors;
        }

        $this->json($response, $statusCode);
    }

    /** Whether a message carries what only the log should: database wording or a file of ours */
    public static function namesInternals(string $message): bool
    {
        return (bool) preg_match('/SQLSTATE|PDOException|\.php\b/', $message);
    }

    /**
     * Send validation error response
     */
    protected function validationError(array $errors, string $message = 'Validation failed'): void
    {
        $this->error($message, 422, $errors);
    }

    /**
     * Send unauthorized response
     */
    public function unauthorized(string $message = 'Unauthorized'): void
    {
        $this->error($message, 401);
    }

    /**
     * Send forbidden response
     */
    public function forbidden(string $message = 'Forbidden'): void
    {
        $this->error($message, 403);
    }

    /**
     * Send not found response
     */
    protected function notFound(string $message = 'Resource not found'): void
    {
        $this->error($message, 404);
   }

    /**
     * Send server error response
     */
    protected function serverError(string $message = 'Internal server error'): void
    {
        // the real message goes to the log (with the reference code); people see "An error occurred"
        $this->error($message, 500, [], true);
    }

    /**
     * Validate required fields
     */
    protected function validateRequired(array $fields, array $data = null): array
    {
        $data = $data ?? $this->requestData;
        $errors = [];

        foreach ($fields as $field) {
            if (!isset($data[$field])) {
                $errors[$field] = "The {$field} field is required";
            } else {
                // Check if value is empty (handle both strings and non-strings)
                $value = $data[$field];
                if (is_string($value)) {
                    if (trim($value) === '') {
                        $errors[$field] = "The {$field} field is required";
                    }
                } elseif (is_numeric($value)) {
                    // Numeric values (including 0) are considered valid
                    // Only check if it's actually null or empty in a different way
                    if ($value === null || $value === '') {
                        $errors[$field] = "The {$field} field is required";
                    }
                } elseif (empty($value)) {
                    $errors[$field] = "The {$field} field is required";
                }
            }
        }

        return $errors;
    }

    /**
     * Validate email format
     */
    protected function validateEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Sanitize input data
     */
    protected function sanitize(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $sanitized[$key] = htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitize($value);
            } else {
                $sanitized[$key] = $value;
            }
        }
        return $sanitized;
    }

    /**
     * Get current user ID from session
     */
    protected function getCurrentUserId(): ?int
    {
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Get current user role from session
     */
    protected function getCurrentUserRole(): ?string
    {
        return $_SESSION['role'] ?? null;
    }

    /**
     * Check if user is authenticated
     */
    public function isAuthenticated(): bool
    {
        if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
            return false;
        }
        // An account suspended or deleted by an admin is signed out on its next request, not when the
        // session happens to expire. (An admin looking at the system as somebody is let through.)
        if (empty($_SESSION['impersonator']) && !self::accountStillOpen((string) $_SESSION['role'], (int) $_SESSION['user_id'])) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            return false;
        }
        return true;
    }

    /** Where each role's account is kept */
    private const ACCOUNT_TABLES = ['teacher' => 'teachers', 'student' => 'students', 'hod' => 'hods', 'admin' => 'users', 'super_admin' => 'users'];

    /** @var array<string, bool> per request */
    private static array $accountOpen = [];

    private static function accountStillOpen(string $role, int $id): bool
    {
        $table = self::ACCOUNT_TABLES[$role] ?? null;
        if ($table === null) {
            return true;
        }
        $key = $table . ':' . $id;
        if (!isset(self::$accountOpen[$key])) {
            try {
                $stmt = \eSpace\Config\Database::getInstance()->prepare("SELECT 1 FROM {$table} WHERE id = ? AND is_active = 1 AND deleted_at IS NULL");
                $stmt->execute([$id]);
                self::$accountOpen[$key] = (bool) $stmt->fetchColumn();
            } catch (\Throwable $e) {
                self::$accountOpen[$key] = true; // never lock everyone out on a DB hiccup
            }
        }
        return self::$accountOpen[$key];
    }

    /**
     * Require authentication (throw error if not authenticated)
     */
    protected function requireAuth(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
        }
    }

    /**
     * Require specific role (throw error if user doesn't have role)
     */
    protected function requireRole(string $role): void
    {
        if (!$this->hasRole($role)) {
            $this->forbidden();
        }
    }

    /**
     * Check if user has specific role
     */
    protected function hasRole(string $role): bool
    {
        $currentRole = $this->getCurrentUserRole();
        if ($currentRole === $role) {
            return true;
        }

        // A HOD assigned from an existing teacher account ("Assign Teacher as HOD") keeps full
        // teacher access via their linked teacher_id (stored in session at login - see
        // AuthService::createSession). This is the dual-role bridge that lets them act as HOD
        // (department oversight) and as their underlying teacher account without a second login.
        if ($role === 'teacher' && $currentRole === 'hod' && !empty($_SESSION['teacher_id'])) {
            return true;
        }

        return false;
    }

    /**
     * Check if user has any of the specified roles
     */
    public function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Make $departmentId the given teacher's primary department: demotes any other membership
     * row to non-primary, then upserts the membership row for $departmentId as primary. Does
     * NOT remove the teacher's other department memberships - a teacher can belong to more than
     * one department, this only changes which one is "active" (teachers.department_id, which the
     * rest of the app - dashboards, content stamping, HOD scoping that still reads the column
     * directly - continues to treat as the teacher's department). Callers are still responsible
     * for updating teachers.department_id itself; this only keeps the membership table in sync.
     */
    protected function syncTeacherPrimaryDepartment(int $teacherId, int $departmentId): void
    {
        $db = \eSpace\Config\Database::getInstance();

        $demote = $db->prepare("UPDATE teacher_department_assignments SET is_primary = 0 WHERE teacher_id = :teacher_id AND department_id != :department_id");
        $demote->execute(['teacher_id' => $teacherId, 'department_id' => $departmentId]);

        $existing = $db->prepare("SELECT id FROM teacher_department_assignments WHERE teacher_id = :teacher_id AND department_id = :department_id");
        $existing->execute(['teacher_id' => $teacherId, 'department_id' => $departmentId]);

        if ($existing->fetch()) {
            $update = $db->prepare("UPDATE teacher_department_assignments SET is_primary = 1 WHERE teacher_id = :teacher_id AND department_id = :department_id");
            $update->execute(['teacher_id' => $teacherId, 'department_id' => $departmentId]);
        } else {
            $insert = $db->prepare("INSERT INTO teacher_department_assignments (teacher_id, department_id, is_primary, created_at, updated_at) VALUES (:teacher_id, :department_id, 1, NOW(), NOW())");
            $insert->execute(['teacher_id' => $teacherId, 'department_id' => $departmentId]);
        }
    }

    /**
     * Resolve the teachers.id backing the current session, honoring the HOD/teacher dual-role
     * bridge (an HOD assigned from an existing teacher account acts as that teacher via
     * $_SESSION['teacher_id'] - see AuthService::createSession and Controller::hasRole()).
     */
    protected function resolveActiveTeacherId(): ?int
    {
        if (($_SESSION['role'] ?? null) === 'hod') {
            return !empty($_SESSION['teacher_id']) ? (int) $_SESSION['teacher_id'] : null;
        }

        return $this->getCurrentUserId();
    }

    /**
     * The teacher's department for the current login session - what their dashboard, roster
     * views, and new content they create are scoped to. Distinct from teachers.department_id
     * ("primary", admin-controlled - see syncTeacherPrimaryDepartment()): a teacher who belongs
     * to more than one department (teacher_department_assignments) can switch their *active*
     * one for the session via PUT /teacher/departments/active, without changing their primary.
     * Defaults to and caches their primary department_id the first time it's read in a session.
     */
    protected function getActiveDepartmentId(): ?int
    {
        if (isset($_SESSION['active_department_id'])) {
            return (int) $_SESSION['active_department_id'];
        }

        $teacherId = $this->resolveActiveTeacherId();
        if (!$teacherId) {
            return null;
        }

        $db = \eSpace\Config\Database::getInstance();
        $stmt = $db->prepare("SELECT department_id FROM teachers WHERE id = :teacher_id AND deleted_at IS NULL");
        $stmt->execute(['teacher_id' => $teacherId]);
        $teacher = $stmt->fetch();

        if (!$teacher || $teacher['department_id'] === null) {
            return null;
        }

        $departmentId = (int) $teacher['department_id'];
        $_SESSION['active_department_id'] = $departmentId;

        return $departmentId;
    }

    /**
     * Every department the signed-in teacher belongs to: the active one first, then their
     * primary and the others (teacher_department_assignments). A teacher of several subjects is
     * in the department of each. For any other user, only what getActiveDepartmentId() gives.
     *
     * @return int[]
     */
    protected function teacherDepartmentIds(): array
    {
        $active = $this->getActiveDepartmentId();
        $ids = $active ? [$active] : [];
        $teacherId = in_array($_SESSION['role'] ?? null, ['teacher', 'hod'], true) ? $this->resolveActiveTeacherId() : null;
        if ($teacherId) {
            $stmt = \eSpace\Config\Database::getInstance()->prepare(
                'SELECT department_id FROM teachers WHERE id = ? AND department_id IS NOT NULL AND deleted_at IS NULL
                 UNION
                 SELECT department_id FROM teacher_department_assignments WHERE teacher_id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([$teacherId, $teacherId]);
            $ids = array_merge($ids, array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));
        }
        return array_values(array_unique($ids));
    }

    /**
     * The department to check work against when its subject is known: the subject's own, when the
     * teacher belongs to it - so a teacher of several subjects needn't switch department first.
     * Otherwise the active one (and the subject then fails the caller's own check).
     */
    protected function departmentForSubject(?int $subjectId): ?int
    {
        if ($subjectId) {
            $stmt = \eSpace\Config\Database::getInstance()->prepare('SELECT department_id FROM subjects WHERE id = ? AND deleted_at IS NULL');
            $stmt->execute([$subjectId]);
            $departmentId = (int) $stmt->fetchColumn();
            if ($departmentId && in_array($departmentId, $this->teacherDepartmentIds(), true)) {
                return $departmentId;
            }
        }
        return $this->getActiveDepartmentId();
    }

    /**
     * True if the given class (one specific stream row) has at least one actively-enrolled
     * student in the given department - the same check every content module (Live Class, eNotes,
     * eLibrary, Videos, Item Bank) already ran inline at create-time, extracted so "All Streams"
     * validation and the individual-stream path share one rule.
     */
    protected function classBelongsToDepartment(int $classId, int $departmentId): bool
    {
        $db = \eSpace\Config\Database::getInstance();
        $stmt = $db->prepare(
            "SELECT 1 FROM classes c
             INNER JOIN student_department_enrollments se ON c.id = se.class_id
             WHERE c.id = :class_id AND se.department_id = :department_id
               AND se.deleted_at IS NULL AND c.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute(['class_id' => $classId, 'department_id' => $departmentId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * True if class_group_name (e.g. "S.1") names a real class level with at least one stream
     * actively enrolled in the given department - the "All Streams" equivalent of
     * classBelongsToDepartment(), so a teacher can't target a class level that doesn't exist or
     * has no presence in their department.
     */
    protected function classGroupBelongsToDepartment(string $classGroupName, int $departmentId): bool
    {
        $db = \eSpace\Config\Database::getInstance();
        $stmt = $db->prepare(
            "SELECT 1 FROM classes c
             INNER JOIN student_department_enrollments se ON c.id = se.class_id
             WHERE c.name = :class_group_name AND se.department_id = :department_id
               AND se.deleted_at IS NULL AND c.deleted_at IS NULL
             LIMIT 1"
        );
        $stmt->execute(['class_group_name' => $classGroupName, 'department_id' => $departmentId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Resolve and validate a content module's class target from raw request input, covering both
     * an individual stream (`class_id`) and "All Streams" for a class level (`class_group_name`,
     * e.g. "S.1" - never a fabricated class_id, matched at read time by classes.name). Exactly one
     * of the two ends up set in the returned array; never both. Every one of the seven content
     * modules (Live Class, eNotes, eLibrary, Videos, Item Bank, Assignments, Virtual Lab) should
     * call this rather than trusting $data['class_id'] directly - it's what actually enforces "a
     * teacher cannot target another department" and "the class/class-level must be real and
     * present in that department" for both scopes.
     *
     * @return array{ok: bool, class_id: ?int, class_group_name: ?string, message: ?string}
     */
    protected function resolveClassTarget(array $data, int $departmentId, bool $required = true): array
    {
        $scope = $data['scope'] ?? ($data['class_group_name'] ?? '' !== '' ? 'all_streams' : 'stream');
        $classGroupName = trim((string) ($data['class_group_name'] ?? ''));
        $classId = $data['class_id'] ?? null;
        $classId = ($classId === '' || $classId === null) ? null : (int) $classId;

        if ($scope === 'all_streams' || ($classGroupName !== '' && $classId === null)) {
            if ($classGroupName === '') {
                return ['ok' => false, 'class_id' => null, 'class_group_name' => null, 'message' => 'class_group_name is required for scope=all_streams'];
            }
            if (!$this->classGroupBelongsToDepartment($classGroupName, $departmentId)) {
                return ['ok' => false, 'class_id' => null, 'class_group_name' => null, 'message' => 'That class level has no students in your department'];
            }
            return ['ok' => true, 'class_id' => null, 'class_group_name' => $classGroupName, 'message' => null];
        }

        if ($classId === null) {
            if ($required) {
                return ['ok' => false, 'class_id' => null, 'class_group_name' => null, 'message' => 'A class or "All Streams" selection is required'];
            }
            return ['ok' => true, 'class_id' => null, 'class_group_name' => null, 'message' => null];
        }

        if (!$this->classBelongsToDepartment($classId, $departmentId)) {
            return ['ok' => false, 'class_id' => null, 'class_group_name' => null, 'message' => 'Class not found in your department'];
        }

        return ['ok' => true, 'class_id' => $classId, 'class_group_name' => null, 'message' => null];
    }

    /**
     * Every actively-enrolled student in $departmentId across every stream of $classLevel (e.g.
     * "S.1" matches classes named "S.1" regardless of stream) - the read-side counterpart to
     * resolveClassTarget()'s "all_streams" scope, and what a resource stored with
     * class_id=NULL, class_group_name=$classLevel actually resolves to for visibility/notification
     * purposes. Naturally deduplicated (DISTINCT on student_id, not one row per stream).
     */
    protected function getStudentIdsByDepartmentAndClassLevel(int $departmentId, string $classLevel): array
    {
        $db = \eSpace\Config\Database::getInstance();
        $stmt = $db->prepare(
            "SELECT DISTINCT sde.student_id
             FROM student_department_enrollments sde
             INNER JOIN classes c ON c.id = sde.class_id
             WHERE c.name = :class_level AND c.deleted_at IS NULL
               AND sde.department_id = :department_id
               AND sde.status = 'active' AND sde.deleted_at IS NULL"
        );
        $stmt->execute(['class_level' => $classLevel, 'department_id' => $departmentId]);
        return array_map('intval', array_column($stmt->fetchAll(), 'student_id'));
    }

    /**
     * Convenience wrapper matching the shape used outside a per-request session context (e.g. a
     * notification/dispatch step that only has a teacher id on hand): resolves that teacher's
     * (primary) department, then defers to getStudentIdsByDepartmentAndClassLevel(). Prefer the
     * department-first version above when $departmentId is already known (e.g. inside a
     * controller that already called getActiveDepartmentId()) - it's what stays correct for a
     * teacher who switched their active department away from their primary one this session.
     */
    protected function getDepartmentStudentsByClassLevel(int $teacherId, string $classLevel): array
    {
        $db = \eSpace\Config\Database::getInstance();
        $stmt = $db->prepare("SELECT department_id FROM teachers WHERE id = :teacher_id AND deleted_at IS NULL");
        $stmt->execute(['teacher_id' => $teacherId]);
        $teacher = $stmt->fetch();

        if (!$teacher || $teacher['department_id'] === null) {
            return [];
        }

        return $this->getStudentIdsByDepartmentAndClassLevel((int) $teacher['department_id'], $classLevel);
    }

    /**
     * Record a de-enroll/re-enroll event to enrollment_audit_log. See that migration's comment
     * for why this doesn't use the AuditLog model (its columns don't match the real audit_logs
     * table, and every existing caller is unreachable dead code since it always runs after a
     * success()/error() call, which already exits).
     */
    protected function logEnrollmentAudit(
        int $studentId,
        string $action,
        ?int $teacherId,
        int $departmentId,
        int $performedById,
        string $performedByRole,
        ?string $reason = null
    ): void {
        $db = \eSpace\Config\Database::getInstance();
        $stmt = $db->prepare(
            "INSERT INTO enrollment_audit_log (student_id, action, teacher_id, department_id, performed_by_id, performed_by_role, reason, created_at)
             VALUES (:student_id, :action, :teacher_id, :department_id, :performed_by_id, :performed_by_role, :reason, NOW())"
        );
        $stmt->execute([
            'student_id' => $studentId,
            'action' => $action,
            'teacher_id' => $teacherId,
            'department_id' => $departmentId,
            'performed_by_id' => $performedById,
            'performed_by_role' => $performedByRole,
            'reason' => $reason !== '' ? $reason : null,
        ]);
    }

    /**
     * Get client IP address
     */
    protected function getClientIp(): string
    {
        return \eSpace\App\Support\ClientIp::get();
    }

    /**
     * Get user agent
     */
    protected function getUserAgent(): string
    {
        return $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    }

    /**
     * Get route parameter
     */
    protected function routeParam(string $key, mixed $default = null): mixed
    {
        global $routeParams;
        return $routeParams[$key] ?? $default;
    }
}
