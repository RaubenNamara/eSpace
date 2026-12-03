<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\HOD;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ReportCardView;
use eSpace\App\Services\ReportRelease;
use eSpace\App\Services\StudentReport;
use RuntimeException;

/**
 * HOD Report Card Controller
 *
 * Read-only, and only while the school lets HODs see report cards (school_settings.report_cards_hods,
 * the Reports page). Scoped to students enrolled in the HOD's own department - same
 * department-scoping idea as ChatService::listConversationsInScope(), just simpler here since a
 * report card always belongs to exactly one student (department membership resolves it
 * directly via student_department_enrollments, no participant-list join needed).
 */
class ReportCardController extends Controller
{
    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    private function getHodDepartmentId(): ?int
    {
        $hodId = $_SESSION['user_id'] ?? null;
        if (!$hodId) {
            return null;
        }

        $stmt = $this->getDb()->prepare('SELECT department_id FROM hods WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => $hodId]);
        $row = $stmt->fetch();

        return $row ? (int) $row['department_id'] : null;
    }

    private function studentInDepartment(int $studentId, int $departmentId): bool
    {
        $stmt = $this->getDb()->prepare(
            'SELECT id FROM student_department_enrollments WHERE student_id = :student_id AND department_id = :department_id AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute(['student_id' => $studentId, 'department_id' => $departmentId]);
        return (bool) $stmt->fetch();
    }

    /**
     * GET /hod/report-cards/access - whether the menu shows Report cards
     */
    public function access(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $this->success(['allowed' => ReportRelease::anyFor('hods')]);
    }

    /**
     * GET /hod/report-cards/learners?term_id=
     * Every learner in the HOD's department with the terms, and whether each card is made yet -
     * the same shape as the teacher's list, so both use one page.
     */
    public function learners(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        if (!ReportRelease::anyFor('hods')) {
            $this->forbidden('No reports have been released to HODs yet');
            return;
        }
        $departmentId = $this->getHodDepartmentId();
        if (!$departmentId) {
            $this->error('HOD department not found', 403);
            return;
        }
        $db = $this->getDb();
        \eSpace\App\Services\TermService::syncCurrent();
        $terms = $db->query(
            "SELECT t.id, t.name, ay.name AS academic_year, t.is_current
             FROM terms t LEFT JOIN academic_years ay ON ay.id = t.academic_year_id
             WHERE t.deleted_at IS NULL AND t.start_date <= CURDATE() ORDER BY t.start_date DESC"
        )->fetchAll();
        $termId = (int) $this->query('term_id', 0);
        if (!$termId) {
            foreach ($terms as $t) {
                if ((int) $t['is_current']) {
                    $termId = (int) $t['id'];
                }
            }
            $termId = $termId ?: (int) ($terms[0]['id'] ?? 0);
        }
        $stmt = $db->prepare(
            "SELECT DISTINCT s.id, s.first_name, s.last_name, s.admission_number, c.id AS class_id, c.name AS class_name, c.stream_name,
                    EXISTS (SELECT 1 FROM report_cards rc INNER JOIN report_card_subjects rcs ON rcs.report_card_id = rc.id
                            WHERE rc.student_id = s.id AND rc.term_id = :term) AS made
             FROM students s
             INNER JOIN student_department_enrollments sde ON sde.student_id = s.id AND sde.department_id = :department_id AND sde.deleted_at IS NULL
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE s.deleted_at IS NULL
             ORDER BY c.name, c.stream_name, s.first_name, s.last_name"
        );
        $stmt->execute(['department_id' => $departmentId, 'term' => $termId]);
        $learners = array_map(fn($r) => [
            'id' => (int) $r['id'],
            'name' => trim($r['first_name'] . ' ' . $r['last_name']),
            'admission_number' => $r['admission_number'],
            'class_id' => $r['class_id'] !== null ? (int) $r['class_id'] : null,
            'class_label' => $r['class_name'] ? $r['class_name'] . ($r['stream_name'] ? ' ' . $r['stream_name'] : '') : 'No class',
            'my_class' => false,
            'made' => (bool) $r['made'],
        ], $stmt->fetchAll());
        // only the learners with something released to HODs for this term, and what
        $open = ReportRelease::typesFor('hods', array_column($learners, 'id'), $termId);
        $learners = array_values(array_filter(array_map(fn($l) => $l + ['types' => $open[$l['id']] ?? []], $learners), fn($l) => $l['types']));
        $this->success(['terms' => $terms, 'term_id' => $termId, 'learners' => $learners]);
    }

    /**
     * GET /hod/report-cards/terms
     */
    public function listTerms(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $stmt = $this->getDb()->query(
            "SELECT t.id, t.name, ay.name AS academic_year, t.is_current
             FROM terms t LEFT JOIN academic_years ay ON t.academic_year_id = ay.id
             WHERE t.deleted_at IS NULL ORDER BY t.start_date DESC"
        );

        $this->success(['terms' => $stmt->fetchAll()]);
    }

    /**
     * GET /hod/report-cards/students?term_id=
     * Every student in the HOD's department, with whether a report card exists for the term.
     */
    public function listStudents(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        if (!ReportRelease::anyFor('hods')) {
            $this->forbidden('No reports have been released to HODs yet');
            return;
        }
        $departmentId = $this->getHodDepartmentId();
        if (!$departmentId) {
            $this->error('HOD department not found', 403);
            return;
        }

        $termId = (int) $this->query('term_id', 0);
        if (!$termId) {
            $this->validationError(['term_id' => 'term_id is required']);
            return;
        }

        $stmt = $this->getDb()->prepare(
            "SELECT DISTINCT s.id, s.first_name, s.last_name, s.admission_number,
                    rc.id AS report_card_id, rc.performance_level, rc.total_points
             FROM students s
             INNER JOIN student_department_enrollments sde ON sde.student_id = s.id AND sde.department_id = :department_id AND sde.deleted_at IS NULL
             LEFT JOIN report_cards rc ON rc.student_id = s.id AND rc.term_id = :term_id
             WHERE s.deleted_at IS NULL
             ORDER BY s.first_name, s.last_name"
        );
        $stmt->execute(['department_id' => $departmentId, 'term_id' => $termId]);

        $this->success(['students' => $stmt->fetchAll()]);
    }

    /**
     * GET /hod/report-cards/{studentId}/{termId}?type=card|LOA|AOI|EOC|yearly
     */
    public function show($studentId, $termId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        if (!ReportRelease::anyFor('hods')) {
            $this->forbidden('No reports have been released to HODs yet');
            return;
        }

        $departmentId = $this->getHodDepartmentId();
        if (!$departmentId) {
            $this->error('HOD department not found', 403);
            return;
        }

        $studentId = (int) $studentId;

        if (!$this->studentInDepartment($studentId, $departmentId)) {
            $this->notFound('Student not found in your department');
            return;
        }

        // ?type= one of the five reports, and only one released to HODs for this learner and term
        $type = self::reportType((string) $this->query('type', 'card'));
        if (!$type || !ReportRelease::covers('hods', $type, $studentId, (int) $termId)) {
            $this->forbidden('That report has not been released to HODs');
            return;
        }
        try {
            $this->success(StudentReport::build($type, $studentId, (int) $termId));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage(), 404);
        }
    }

    /** "loa" / "card" / "Yearly" -> the report type, or null */
    private static function reportType(string $t): ?string
    {
        $t = trim($t) ?: 'card';
        $t = in_array(strtoupper($t), ['LOA', 'AOI', 'EOC'], true) ? strtoupper($t) : strtolower($t);
        return in_array($t, ReportRelease::TYPES, true) ? $t : null;
    }
}
