<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\PromotionService;

/**
 * Admin Student Promotion Controller
 *
 * Advances students from one class to the next while preserving enrollment history. A student's
 * "current class" for resource/assignment access is determined entirely by their active rows in
 * student_department_enrollments (not students.class_id, which is only a display convenience) -
 * see 068_extend_student_department_enrollments.sql for why that table, not a new one, is the
 * source of truth here.
 *
 * Promoting a student closes every one of their active enrollment rows for the from-class
 * (one per department they were enrolled in) and opens a matching new row in the to-class for
 * the destination academic year, linked back via promoted_from_enrollment_id. A student with no
 * active enrollment in the from-class (never enrolled, or already promoted) is skipped, not
 * errored - the response reports counts so the admin can see what happened across the batch.
 */
class PromotionController extends Controller
{
    protected \PDO $db;

    public function __construct()
    {
        parent::__construct();
        $this->db = \eSpace\Config\Database::getInstance();
    }

    /**
     * List students with an active enrollment in the given class, plus how many active
     * department-enrollment rows each one has (what promoting them would actually move).
     * GET /admin/promotion/students?class_id=&academic_year_id=
     */
    public function students(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }

        $classId = (int) $this->query('class_id', 0);
        $academicYearId = (int) $this->query('academic_year_id', 0);

        if (!$classId || !$academicYearId) {
            $this->validationError(['class_id' => 'class_id and academic_year_id are required']);
            return;
        }

        $academicYearName = $this->academicYearName($academicYearId);
        if ($academicYearName === null) {
            $this->validationError(['academic_year_id' => 'Academic year not found']);
            return;
        }

        $sql = "SELECT s.id, s.admission_number, s.first_name, s.last_name, s.gender,
                       COUNT(sde.id) as active_enrollment_count
                FROM students s
                INNER JOIN student_department_enrollments sde ON sde.student_id = s.id
                WHERE sde.class_id = :class_id
                  AND sde.academic_year = :academic_year
                  AND sde.status = 'active'
                  AND sde.deleted_at IS NULL
                  AND s.deleted_at IS NULL
                GROUP BY s.id, s.admission_number, s.first_name, s.last_name, s.gender
                ORDER BY s.last_name, s.first_name";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['class_id' => $classId, 'academic_year' => $academicYearName]);
        $students = $stmt->fetchAll();

        $this->success(['students' => $students]);
    }

    /**
     * Dry run: for the given students, report who's eligible to promote vs. already promoted
     * (an active enrollment already exists in the destination class/year) or has nothing to
     * move. No writes.
     * POST /admin/promotion/preview
     */
    public function preview(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }

        [$data, $error] = $this->validatePromotionInput();
        if ($error !== null) {
            $this->validationError($error);
            return;
        }

        ['from_class_id' => $fromClassId, 'to_class_id' => $toClassId, 'to_academic_year' => $toYearName, 'student_ids' => $studentIds] = $data;
        $fromYearName = $data['from_academic_year'];

        $eligible = [];
        $alreadyPromoted = [];
        $nothingToMove = [];

        foreach ($studentIds as $studentId) {
            $activeCount = $this->countActiveEnrollments($studentId, $fromClassId, $fromYearName);
            if ($activeCount === 0) {
                $nothingToMove[] = $studentId;
                continue;
            }

            $alreadyInDestination = $this->countActiveEnrollments($studentId, $toClassId, $toYearName);
            if ($alreadyInDestination > 0) {
                $alreadyPromoted[] = $studentId;
                continue;
            }

            $eligible[] = ['student_id' => $studentId, 'enrollments_to_migrate' => $activeCount];
        }

        $this->success([
            'eligible' => $eligible,
            'already_promoted' => $alreadyPromoted,
            'nothing_to_move' => $nothingToMove,
        ]);
    }

    /**
     * Promote the given students from one class to another, closing their old department
     * enrollments and opening matching new ones. Wrapped in a transaction - either the whole
     * batch's enrollment changes land or none do.
     * POST /admin/promotion/promote
     */
    public function promote(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }

        [$data, $error] = $this->validatePromotionInput();
        if ($error !== null) {
            $this->validationError($error);
            return;
        }

        $fromClassId = $data['from_class_id'];
        $toClassId = $data['to_class_id'];
        $fromYearName = $data['from_academic_year'];
        $toYearName = $data['to_academic_year'];
        $toAcademicYearId = $data['to_academic_year_id'];
        $fromAcademicYearId = $data['from_academic_year_id'];
        $studentIds = $data['student_ids'];
        $termJoinedId = !empty($data['term_id']) ? (int) $data['term_id'] : null;
        $promotedBy = $this->getCurrentUserId();

        $studentsPromoted = 0;
        $enrollmentsMigrated = 0;
        $alreadyPromoted = [];
        $nothingToMove = [];

        try {
            $this->db->beginTransaction();

            foreach ($studentIds as $studentId) {
                $activeRows = $this->activeEnrollments($studentId, $fromClassId, $fromYearName);
                if (empty($activeRows)) {
                    $nothingToMove[] = $studentId;
                    continue;
                }

                if ($this->countActiveEnrollments($studentId, $toClassId, $toYearName) > 0) {
                    $alreadyPromoted[] = $studentId;
                    continue;
                }

                $migratedForStudent = 0;
                foreach ($activeRows as $row) {
                    $closeStmt = $this->db->prepare(
                        "UPDATE student_department_enrollments
                         SET status = 'promoted', end_date = CURDATE(), updated_at = NOW()
                         WHERE id = :id"
                    );
                    $closeStmt->execute(['id' => $row['id']]);

                    $insertStmt = $this->db->prepare(
                        "INSERT INTO student_department_enrollments
                            (student_id, department_id, academic_year, class_id, start_date, status, term_joined_id, promoted_from_enrollment_id)
                         VALUES
                            (:student_id, :department_id, :academic_year, :class_id, CURDATE(), 'active', :term_joined_id, :promoted_from_enrollment_id)"
                    );
                    $insertStmt->execute([
                        'student_id' => $studentId,
                        'department_id' => $row['department_id'],
                        'academic_year' => $toYearName,
                        'class_id' => $toClassId,
                        'term_joined_id' => $termJoinedId,
                        'promoted_from_enrollment_id' => $row['id'],
                    ]);

                    $migratedForStudent++;
                }

                // Keep the student's own profile view (which reads students.class_id directly)
                // consistent with their new active enrollments.
                $updateStudent = $this->db->prepare("UPDATE students SET class_id = :class_id, updated_at = NOW() WHERE id = :id");
                $updateStudent->execute(['class_id' => $toClassId, 'id' => $studentId]);

                $auditStmt = $this->db->prepare(
                    "INSERT INTO student_promotions
                        (student_id, from_class_id, to_class_id, from_academic_year_id, to_academic_year_id, term_id, enrollments_migrated_count, promoted_by, promoted_at)
                     VALUES
                        (:student_id, :from_class_id, :to_class_id, :from_academic_year_id, :to_academic_year_id, :term_id, :enrollments_migrated_count, :promoted_by, NOW())"
                );
                $auditStmt->execute([
                    'student_id' => $studentId,
                    'from_class_id' => $fromClassId,
                    'to_class_id' => $toClassId,
                    'from_academic_year_id' => $fromAcademicYearId,
                    'to_academic_year_id' => $toAcademicYearId,
                    'term_id' => $termJoinedId,
                    'enrollments_migrated_count' => $migratedForStudent,
                    'promoted_by' => $promotedBy,
                ]);

                $studentsPromoted++;
                $enrollmentsMigrated += $migratedForStudent;
            }

            $this->db->commit();
        } catch (\PDOException $e) {
            $this->db->rollBack();
            error_log('Student promotion failed: ' . $e->getMessage());
            $this->error('Failed to promote students: ' . $e->getMessage(), 500);
            return;
        }

        $message = "Promoted {$studentsPromoted} student(s), migrating {$enrollmentsMigrated} enrollment(s)";
        if (!empty($alreadyPromoted)) {
            $message .= '; ' . count($alreadyPromoted) . ' already promoted';
        }
        if (!empty($nothingToMove)) {
            $message .= '; ' . count($nothingToMove) . ' had no active enrollment to move';
        }

        $this->success([
            'students_promoted' => $studentsPromoted,
            'enrollments_migrated' => $enrollmentsMigrated,
            'already_promoted' => $alreadyPromoted,
            'nothing_to_move' => $nothingToMove,
        ], $message);
    }

    /**
     * Promotion history / audit trail.
     * GET /admin/promotion/history
     */
    public function history(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }

        $limit = min(200, max(1, (int) $this->query('limit', 50)));

        $sql = "SELECT sp.id, sp.student_id, s.first_name, s.last_name, s.admission_number,
                       fc.name as from_class_name, fc.stream_name as from_stream_name,
                       tc.name as to_class_name, tc.stream_name as to_stream_name,
                       fy.name as from_academic_year, ty.name as to_academic_year,
                       sp.enrollments_migrated_count, sp.promoted_at,
                       u.username as promoted_by_username
                FROM student_promotions sp
                INNER JOIN students s ON sp.student_id = s.id
                INNER JOIN classes fc ON sp.from_class_id = fc.id
                INNER JOIN classes tc ON sp.to_class_id = tc.id
                INNER JOIN academic_years fy ON sp.from_academic_year_id = fy.id
                INNER JOIN academic_years ty ON sp.to_academic_year_id = ty.id
                LEFT JOIN users u ON sp.promoted_by = u.id
                ORDER BY sp.promoted_at DESC
                LIMIT {$limit}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $this->success(['promotions' => $stmt->fetchAll()]);
    }

    /**
     * What "Promote the whole school" would do, class by class. No writes.
     * GET /admin/promotion/school?from_academic_year_id=&to_academic_year_id=
     */
    public function schoolPreview(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }
        $years = $this->yearPair((int) $this->query('from_academic_year_id', 0), (int) $this->query('to_academic_year_id', 0));
        if (is_string($years)) {
            $this->validationError(['academic_year' => $years]);
            return;
        }
        $service = new PromotionService($this->db);
        $this->success($service->previewSchool($years[0], $years[1]) + [
            'standing_ready' => PromotionService::hasStanding($this->db),
            'runs' => $this->recentRuns(),
        ]);
    }

    /**
     * The button: S.1-S.3 and S.5 move up a class, S.4 finish O Level and S.6 finish A Level
     * (grayed: they still sign in and see their work). All in one transaction.
     * POST /admin/promotion/school {from_academic_year_id, to_academic_year_id, term_id?}
     */
    public function promoteSchool(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }
        if (!PromotionService::hasStanding($this->db)) {
            $this->error('This school needs its database updates first (ask the developers to run them), then try again.', 409);
            return;
        }
        $data = $this->input();
        $years = $this->yearPair((int) ($data['from_academic_year_id'] ?? 0), (int) ($data['to_academic_year_id'] ?? 0));
        if (is_string($years)) {
            $this->validationError(['academic_year' => $years]);
            return;
        }
        $termId = !empty($data['term_id']) ? (int) $data['term_id'] : null;
        $by = $this->getCurrentUserId();
        $service = new PromotionService($this->db);

        $lock = (int) $this->db->query("SELECT GET_LOCK('tusome_school_promotion', 0)")->fetchColumn();
        if ($lock !== 1) {
            $this->error('A promotion is already running. Wait for it to finish.', 409);
            return;
        }
        try {
            $this->db->beginTransaction();
            $result = $service->promoteSchool($years[0], $years[1], $termId, $by);
            $c = $result['counts'];
            $this->db->prepare(
                "INSERT INTO promotion_runs (from_academic_year_id, to_academic_year_id, promoted, completed_o, completed_a, skipped, run_by, details)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$years[0], $years[1], $c['promoted'], $c['completed_o'], $c['completed_a'], $c['skipped'], $by, json_encode($result['details'])]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('School promotion failed: ' . $e->getMessage());
            $this->error('The promotion failed and nothing was changed.', 500);
            return;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('tusome_school_promotion')");
        }

        $parts = [];
        foreach (['promoted' => 'moved up a class', 'completed_o' => 'finished S.4 (grayed until given S.5 subjects)', 'completed_a' => 'finished S.6 (grayed)'] as $k => $text) {
            if ($c[$k]) {
                $parts[] = "{$c[$k]} {$text}";
            }
        }
        $message = $parts ? implode(', ', $parts) . '.' : 'Nobody was left to move: every learner is already in the new year.';
        $this->success($result, $message);
    }

    /**
     * Grayed learners (finished S.4, finished S.6, left the school), with the last class they were in.
     * GET /admin/promotion/grayed?standing=completed_o
     */
    public function grayed(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }
        if (!PromotionService::hasStanding($this->db)) {
            $this->success(['students' => [], 'standing_ready' => false]);
            return;
        }
        $standing = (string) $this->query('standing', '');
        $where = in_array($standing, PromotionService::GRAYED, true) ? 's.standing = ?' : "s.standing IN ('completed_o','completed_a','left')";
        $stmt = $this->db->prepare(
            "SELECT s.id, s.admission_number, s.first_name, s.last_name, s.gender, s.standing, s.standing_changed_at,
                    c.name AS class_name, c.stream_name, ay.name AS academic_year
             FROM students s
             LEFT JOIN classes c ON c.id = s.class_id
             LEFT JOIN academic_years ay ON ay.id = c.academic_year_id
             WHERE s.deleted_at IS NULL AND {$where}
             ORDER BY s.standing, c.name, c.stream_name, s.last_name, s.first_name"
        );
        $stmt->execute(in_array($standing, PromotionService::GRAYED, true) ? [$standing] : []);
        $this->success(['students' => $stmt->fetchAll(), 'standing_ready' => true]);
    }

    /**
     * Finished S.4s staying on: into an S.5 class with the subjects (departments) they take.
     * POST /admin/promotion/assign {student_ids[], to_class_id, department_ids[], term_id?}
     */
    public function assign(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }
        if (!PromotionService::hasStanding($this->db)) {
            $this->error('This school needs its database updates first (ask the developers to run them), then try again.', 409);
            return;
        }
        $data = $this->input();
        $studentIds = array_values(array_filter(array_map('intval', (array) ($data['student_ids'] ?? []))));
        $departmentIds = array_values(array_filter(array_map('intval', (array) ($data['department_ids'] ?? []))));
        $toClassId = (int) ($data['to_class_id'] ?? 0);
        if (!$studentIds) {
            $this->validationError(['student_ids' => 'Choose at least one learner.']);
            return;
        }
        if (!$departmentIds) {
            $this->validationError(['department_ids' => 'Choose the subjects they will take.']);
            return;
        }
        if (!$this->classExists($toClassId)) {
            $this->validationError(['to_class_id' => 'Choose the class they are going to.']);
            return;
        }
        $in = implode(',', array_fill(0, count($departmentIds), '?'));
        $found = $this->db->prepare("SELECT COUNT(*) FROM departments WHERE id IN ({$in}) AND deleted_at IS NULL");
        $found->execute($departmentIds);
        if ((int) $found->fetchColumn() !== count($departmentIds)) {
            $this->validationError(['department_ids' => 'One of those subjects no longer exists.']);
            return;
        }

        try {
            $this->db->beginTransaction();
            $result = (new PromotionService($this->db))->assignToClass(
                $studentIds, $toClassId, $departmentIds, !empty($data['term_id']) ? (int) $data['term_id'] : null, $this->getCurrentUserId()
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Assign to class failed: ' . $e->getMessage());
            $this->error('Nothing was changed: the assignment failed.', 500);
            return;
        }
        $message = "{$result['assigned']} learner(s) put in the class with " . count($departmentIds) . ' subject(s).';
        if ($result['skipped']) {
            $message .= ' ' . count($result['skipped']) . ' skipped: they are not waiting for S.5.';
        }
        $this->success($result, $message);
    }

    /**
     * An admin marks learners as having left the school (grayed: they still sign in and see their
     * work, but hand in nothing).
     * POST /admin/promotion/left {student_ids[]}
     */
    public function markLeft(): void
    {
        if (!$this->isAdmin()) {
            $this->forbidden();
            return;
        }
        if (!PromotionService::hasStanding($this->db)) {
            $this->error('This school needs its database updates first (ask the developers to run them), then try again.', 409);
            return;
        }
        $ids = array_values(array_filter(array_map('intval', (array) ($this->input()['student_ids'] ?? []))));
        if (!$ids) {
            $this->validationError(['student_ids' => 'Choose at least one learner.']);
            return;
        }
        $service = new PromotionService($this->db);
        $check = $this->db->prepare("SELECT id FROM students WHERE id = ? AND deleted_at IS NULL AND standing = 'active'");
        $done = 0;
        try {
            $this->db->beginTransaction();
            foreach ($ids as $id) {
                $check->execute([$id]);
                if ($check->fetchColumn()) {
                    $service->gray($id, 'left');
                    $done++;
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Mark left failed: ' . $e->getMessage());
            $this->error('Nothing was changed.', 500);
            return;
        }
        $this->success(['marked' => $done], "{$done} learner(s) marked as left the school.");
    }

    /** [fromId, toId], or the message to show */
    private function yearPair(int $fromId, int $toId): array|string
    {
        if (!$fromId || !$toId) {
            return 'Choose the year you are leaving and the year you are going into.';
        }
        if ($fromId === $toId) {
            return 'The new year must be a different academic year. Add next year under Academic Years first.';
        }
        if ($this->academicYearName($fromId) === null || $this->academicYearName($toId) === null) {
            return 'Academic year not found.';
        }
        return [$fromId, $toId];
    }

    private function recentRuns(): array
    {
        if (!\eSpace\App\Support\Schema::hasTable($this->db, 'promotion_runs')) {
            return [];
        }
        return $this->db->query(
            "SELECT r.id, r.promoted, r.completed_o, r.completed_a, r.skipped, r.run_at, fy.name AS from_year, ty.name AS to_year, u.username AS run_by
             FROM promotion_runs r
             LEFT JOIN academic_years fy ON fy.id = r.from_academic_year_id
             LEFT JOIN academic_years ty ON ty.id = r.to_academic_year_id
             LEFT JOIN users u ON u.id = r.run_by
             ORDER BY r.id DESC LIMIT 5"
        )->fetchAll();
    }

    /**
     * Shared validation for preview()/promote(): resolves class/year ids, checks student_ids is
     * a non-empty array. Returns [data, null] on success or [[], errors] on failure.
     *
     * @return array{0: array, 1: array|null}
     */
    private function validatePromotionInput(): array
    {
        $data = $this->input();

        $errors = $this->validateRequired(['from_class_id', 'to_class_id', 'from_academic_year_id', 'to_academic_year_id', 'student_ids']);
        if (!empty($errors)) {
            return [[], $errors];
        }

        if (!is_array($data['student_ids']) || empty($data['student_ids'])) {
            return [[], ['student_ids' => 'At least one student must be selected']];
        }

        $fromClassId = (int) $data['from_class_id'];
        $toClassId = (int) $data['to_class_id'];
        $fromAcademicYearId = (int) $data['from_academic_year_id'];
        $toAcademicYearId = (int) $data['to_academic_year_id'];

        if (!$this->classExists($fromClassId)) {
            return [[], ['from_class_id' => 'Class not found']];
        }
        if (!$this->classExists($toClassId)) {
            return [[], ['to_class_id' => 'Class not found']];
        }

        $fromYearName = $this->academicYearName($fromAcademicYearId);
        if ($fromYearName === null) {
            return [[], ['from_academic_year_id' => 'Academic year not found']];
        }
        $toYearName = $this->academicYearName($toAcademicYearId);
        if ($toYearName === null) {
            return [[], ['to_academic_year_id' => 'Academic year not found']];
        }

        return [[
            'from_class_id' => $fromClassId,
            'to_class_id' => $toClassId,
            'from_academic_year_id' => $fromAcademicYearId,
            'to_academic_year_id' => $toAcademicYearId,
            'from_academic_year' => $fromYearName,
            'to_academic_year' => $toYearName,
            'term_id' => $data['term_id'] ?? null,
            'student_ids' => array_map('intval', $data['student_ids']),
        ], null];
    }

    private function classExists(int $classId): bool
    {
        $stmt = $this->db->prepare("SELECT id FROM classes WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$classId]);
        return (bool) $stmt->fetch();
    }

    private function academicYearName(int $academicYearId): ?string
    {
        $stmt = $this->db->prepare("SELECT name FROM academic_years WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$academicYearId]);
        $row = $stmt->fetch();
        return $row ? $row['name'] : null;
    }

    private function countActiveEnrollments(int $studentId, int $classId, string $academicYear): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) as total FROM student_department_enrollments
             WHERE student_id = ? AND class_id = ? AND academic_year = ? AND status = 'active' AND deleted_at IS NULL"
        );
        $stmt->execute([$studentId, $classId, $academicYear]);
        return (int) $stmt->fetch()['total'];
    }

    /**
     * @return array<int, array{id: int, department_id: int}>
     */
    private function activeEnrollments(int $studentId, int $classId, string $academicYear): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, department_id FROM student_department_enrollments
             WHERE student_id = ? AND class_id = ? AND academic_year = ? AND status = 'active' AND deleted_at IS NULL"
        );
        $stmt->execute([$studentId, $classId, $academicYear]);
        return $stmt->fetchAll();
    }

    private function isAdmin(): bool
    {
        $role = $this->getCurrentUserRole();
        return $role === 'admin' || $role === 'super_admin';
    }
}
