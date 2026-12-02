<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\CompetencyReportService;
use eSpace\App\Services\ReportCardGradingService;
use eSpace\App\Services\ReportCardService;
use eSpace\App\Services\ReportCardView;
use RuntimeException;

/**
 * Admin Report Card Controller
 *
 * Full access: generate/regenerate any student's report card for any term, view any report,
 * and edit the Head Teacher's Comment.
 */
class ReportCardController extends Controller
{
    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /**
     * GET /admin/report-cards/terms
     */
    public function listTerms(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        \eSpace\App\Services\TermService::syncCurrent();
        $stmt = $this->getDb()->query(
            "SELECT t.id, t.name, ay.name AS academic_year, t.is_current
             FROM terms t LEFT JOIN academic_years ay ON t.academic_year_id = ay.id
             WHERE t.deleted_at IS NULL ORDER BY t.start_date DESC"
        );

        $this->success(['terms' => $stmt->fetchAll()]);
    }

    /**
     * GET /admin/report-cards/students?term_id=&class_id=
     */
    public function listStudents(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $termId = (int) $this->query('term_id', 0);
        if (!$termId) {
            $this->validationError(['term_id' => 'term_id is required']);
            return;
        }

        $classId = (int) $this->query('class_id', 0);

        $where = ['s.deleted_at IS NULL'];
        $params = ['term_id' => $termId];
        if ($classId) {
            $where[] = 's.class_id = :class_id';
            $params['class_id'] = $classId;
        }

        $stmt = $this->getDb()->prepare(
            "SELECT s.id, s.first_name, s.last_name, s.admission_number, s.class_id,
                    IF(EXISTS (SELECT 1 FROM report_card_subjects rcs WHERE rcs.report_card_id = rc.id), rc.id, NULL) AS report_card_id,
                    rc.performance_level, rc.total_points
             FROM students s
             LEFT JOIN report_cards rc ON rc.student_id = s.id AND rc.term_id = :term_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY s.first_name, s.last_name"
        );
        $stmt->execute($params);

        $this->success(['students' => $stmt->fetchAll()]);
    }

    /**
     * Before a class's report cards are made: for every assessment that goes on them (returned
     * online work due in the term, and paper exams set to count - the same rule ReportCardService
     * uses), how many of the class's learners have a mark, are waiting to be marked, or never
     * handed in. And the learners with no mark at all, whose card cannot be made yet.
     * GET /admin/report-cards/readiness?term_id=&class_id=
     */
    public function readiness(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $termId = (int) $this->query('term_id', 0);
        $classId = (int) $this->query('class_id', 0);
        if (!$termId || !$classId) {
            $this->validationError(['class_id' => 'term_id and class_id are required']);
            return;
        }
        $db = $this->getDb();
        $stmt = $db->prepare('SELECT id, start_date, end_date FROM terms WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$termId]);
        $term = $stmt->fetch();
        $stmt = $db->prepare('SELECT id, name FROM classes WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$classId]);
        $class = $stmt->fetch();
        if (!$term || !$class) {
            $this->notFound('Term or class not found');
            return;
        }

        // the class's learners, and the departments each is enrolled in
        $stmt = $db->prepare('SELECT id, first_name, last_name FROM students WHERE class_id = ? AND deleted_at IS NULL ORDER BY first_name, last_name');
        $stmt->execute([$classId]);
        $learners = $stmt->fetchAll();
        $ids = array_map(fn ($l) => (int) $l['id'], $learners);
        if (!$ids) {
            $this->success(['learners' => 0, 'subjects' => [], 'no_marks' => []]);
            return;
        }
        $in = implode(',', $ids);
        $inDept = [];
        foreach ($db->query("SELECT DISTINCT student_id, department_id FROM student_department_enrollments
                             WHERE student_id IN ($in) AND deleted_at IS NULL AND status = 'active'")->fetchAll() as $r) {
            $inDept[(int) $r['department_id']][(int) $r['student_id']] = true;
        }

        $subjects = [];
        $hasMark = [];
        $add = function (array $row, string $kind, array $statusByStudent, bool $open) use (&$subjects, &$hasMark, $inDept) {
            $expected = array_keys($inDept[(int) $row['department_id']] ?? []);
            $marked = $waiting = 0;
            foreach ($expected as $sid) {
                $st = $statusByStudent[$sid] ?? null;
                if ($st === 'marked') { $marked++; $hasMark[$sid] = true; }
                elseif ($st === 'waiting') $waiting++;
            }
            $sub = (int) $row['subject_id'];
            $subjects[$sub] ??= ['subject' => $row['subject_name'], 'items' => []];
            $subjects[$sub]['items'][] = [
                'title' => $row['title'],
                'kind' => $kind,
                'expected' => count($expected),
                'marked' => $marked,
                'waiting' => $waiting,
                'missing' => $open ? 0 : max(0, count($expected) - $marked - $waiting),
                'open' => $open,
            ];
        };

        // online assessments that go on the card
        $stmt = $db->prepare(
            "SELECT a.id, a.title, a.subject_id, s.name AS subject_name, s.department_id, COALESCE(a.deadline_at, a.due_date) AS deadline
             FROM assignments a JOIN subjects s ON s.id = a.subject_id
             WHERE a.deleted_at IS NULL AND a.status = 'published' AND a.subject_id IS NOT NULL
               AND COALESCE(a.due_date, a.published_at, a.created_at) BETWEEN :start AND :end
               AND (a.class_id = :cid OR a.class_group_name = :cname
                    OR EXISTS (SELECT 1 FROM assignment_classes ac WHERE ac.assignment_id = a.id AND ac.class_id = :cid2))
             ORDER BY s.name, a.due_date"
        );
        $stmt->execute(['start' => $term['start_date'], 'end' => $term['end_date'], 'cid' => $classId, 'cname' => $class['name'], 'cid2' => $classId]);
        $subStmt = $db->prepare(
            "SELECT student_id, MAX(CASE WHEN status IN ('graded','returned') THEN 2 WHEN status IN ('submitted','marking') THEN 1 ELSE 0 END) AS st
             FROM assignment_submissions WHERE assignment_id = ? AND deleted_at IS NULL AND student_id IN ($in) GROUP BY student_id"
        );
        foreach ($stmt->fetchAll() as $a) {
            $subStmt->execute([(int) $a['id']]);
            $status = [];
            foreach ($subStmt->fetchAll() as $s) {
                $status[(int) $s['student_id']] = (int) $s['st'] === 2 ? 'marked' : ((int) $s['st'] === 1 ? 'waiting' : null);
            }
            $add($a, 'online', $status, $a['deadline'] && strtotime((string) $a['deadline']) > time());
        }

        // paper exams set to count on the card
        $stmt = $db->prepare(
            "SELECT pa.id, pa.title, pa.subject_id, s.name AS subject_name, s.department_id
             FROM physical_assessments pa JOIN subjects s ON s.id = pa.subject_id
             WHERE pa.class_id = ? AND pa.term_id = ? AND pa.include_on_report = 1 AND pa.deleted_at IS NULL
             ORDER BY s.name, pa.exam_date"
        );
        $stmt->execute([$classId, $termId]);
        $scoreStmt = $db->prepare("SELECT student_id FROM physical_assessment_scores WHERE physical_assessment_id = ? AND score IS NOT NULL");
        foreach ($stmt->fetchAll() as $p) {
            $scoreStmt->execute([(int) $p['id']]);
            $status = [];
            foreach ($scoreStmt->fetchAll(\PDO::FETCH_COLUMN) as $sid) $status[(int) $sid] = 'marked';
            $add($p, 'paper', $status, false);
        }

        ksort($subjects);
        $list = array_values($subjects);
        usort($list, fn ($x, $y) => strcmp($x['subject'], $y['subject']));
        $noMarks = [];
        foreach ($learners as $l) {
            if (empty($hasMark[(int) $l['id']])) $noMarks[] = ['id' => (int) $l['id'], 'name' => trim($l['first_name'] . ' ' . $l['last_name'])];
        }
        $this->success(['learners' => count($learners), 'subjects' => $list, 'no_marks' => $noMarks]);
    }

    /**
     * POST /admin/report-cards/{studentId}/{termId}/generate
     */
    public function generate($studentId, $termId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $adminId = $_SESSION['user_id'] ?? null;
        if (!$adminId) {
            $this->error('Admin not found', 403);
            return;
        }

        $force = (bool) ($this->input('force') ?? false);

        try {
            $report = (new ReportCardService())->generateFullReport((int) $studentId, (int) $termId, (int) $adminId, 'admin', $force);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage(), 502);
            return;
        }

        $this->success($report);
    }

    /**
     * GET /admin/report-cards/{studentId}/{termId}
     */
    public function show($studentId, $termId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        // Always a card: made ones as made, otherwise provisional, with every subject listed
        try {
            $this->success(ReportCardView::build((int) $studentId, (int) $termId));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage(), 404);
        }
    }

    /**
     * GET /admin/report-cards/visibility - who besides the admins sees report cards
     */
    public function visibility(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $this->success(ReportCardView::visibility() + ['can_change' => $this->getCurrentUserRole() === 'super_admin']);
    }

    /**
     * PUT /admin/report-cards/visibility {students?, teachers?, parents?} - super admin only
     */
    public function updateVisibility(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        if ($this->getCurrentUserRole() !== 'super_admin') {
            $this->forbidden('Only the super admin can choose who sees report cards');
            return;
        }
        $set = [];
        $params = [];
        foreach (['students', 'teachers', 'parents'] as $who) {
            $v = $this->input($who);
            if ($v !== null) {
                $set[] = "report_cards_{$who} = ?";
                $params[] = filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }
        }
        if (!$set) {
            $this->validationError(['students' => 'Nothing to change']);
            return;
        }
        $this->getDb()->prepare('UPDATE school_settings SET ' . implode(', ', $set) . ' WHERE id = 1')->execute($params);
        $this->success(ReportCardView::visibility() + ['can_change' => true], 'Saved');
    }

    /**
     * PUT /admin/report-cards/{studentId}/{termId}/head-teacher-comment
     *
     * Overrides the auto-generated comment (ReportCardService writes one from the student's
     * computed grades on every full-report generation) - kept as a manual touch-up path, not the
     * primary way this field gets filled in.
     */
    public function updateHeadTeacherComment($studentId, $termId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $comment = trim((string) ($this->input('comment') ?? ''));

        $db = $this->getDb();
        $stmt = $db->prepare('SELECT id FROM report_cards WHERE student_id = :student_id AND term_id = :term_id');
        $stmt->execute(['student_id' => (int) $studentId, 'term_id' => (int) $termId]);
        $report = $stmt->fetch();

        if (!$report) {
            // the comment can be written before the card is made: keep it on an empty card
            $cls = $db->prepare('SELECT class_id FROM students WHERE id = ? AND deleted_at IS NULL');
            $cls->execute([(int) $studentId]);
            $classId = $cls->fetchColumn();
            if ($classId === false) {
                $this->notFound('Student not found');
                return;
            }
            $report = ['id' => (new ReportCardService())->ensureReportShell((int) $studentId, (int) $termId, $classId !== null ? (int) $classId : null)];
        }

        $stmt = $db->prepare('UPDATE report_cards SET head_teacher_comment = :comment, updated_at = NOW() WHERE id = :id');
        $stmt->execute(['comment' => $comment, 'id' => $report['id']]);

        $this->success(['head_teacher_comment' => $comment], 'Comment updated');
    }

    /**
     * GET /admin/reports/find-learners?q= - learners across the whole school by name or admission
     * number (up to 20), so one learner's reports can be opened without picking their class first
     */
    public function findLearners(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $q = trim((string) $this->query('q', ''));
        if (mb_strlen($q) < 2) {
            $this->success(['learners' => []]);
            return;
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $stmt = $this->getDb()->prepare(
            "SELECT s.id, s.first_name, s.last_name, s.admission_number, s.class_id, c.name AS class_name, c.stream_name
             FROM students s LEFT JOIN classes c ON c.id = s.class_id
             WHERE s.deleted_at IS NULL
               AND (s.admission_number LIKE ? OR CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR CONCAT(s.last_name, ' ', s.first_name) LIKE ?)
             ORDER BY (s.admission_number = ?) DESC, s.first_name, s.last_name
             LIMIT 20"
        );
        $stmt->execute([$like, $like, $like, $q]);
        $this->success(['learners' => array_map(fn($r) => [
            'id' => (int) $r['id'],
            'first_name' => $r['first_name'],
            'last_name' => $r['last_name'],
            'admission_number' => $r['admission_number'],
            'class_id' => $r['class_id'] !== null ? (int) $r['class_id'] : null,
            'class_name' => $r['class_name'],
            'stream_name' => $r['stream_name'],
        ], $stmt->fetchAll())]);
    }

    /**
     * GET /admin/reports/students/{studentId}/marks?term_id= | ?year_id=
     * One learner's marks for a term, or for every term of an academic year that has begun
     */
    public function marks($studentId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $db = $this->getDb();
        $termId = (int) $this->query('term_id', 0);
        $yearId = (int) $this->query('year_id', 0);
        try {
            if ($yearId) {
                $stmt = $db->prepare('SELECT name FROM academic_years WHERE id = ?');
                $stmt->execute([$yearId]);
                $year = $stmt->fetchColumn();
                if ($year === false) {
                    $this->notFound('Academic year not found');
                    return;
                }
                $report = \eSpace\App\Services\MarksReportService::build((int) $studentId, \eSpace\App\Services\MarksReportService::termsOfYear($yearId), 'year', "Academic year {$year}");
            } elseif ($termId) {
                $stmt = $db->prepare('SELECT t.name, ay.name AS year FROM terms t LEFT JOIN academic_years ay ON ay.id = t.academic_year_id WHERE t.id = ? AND t.deleted_at IS NULL');
                $stmt->execute([$termId]);
                $term = $stmt->fetch();
                if (!$term) {
                    $this->notFound('Term not found');
                    return;
                }
                $report = \eSpace\App\Services\MarksReportService::build((int) $studentId, [$termId], 'term', trim($term['name'] . ($term['year'] ? ' · ' . $term['year'] : '')));
            } else {
                $this->validationError(['term_id' => 'Choose a term or a year']);
                return;
            }
            $this->success($report);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage(), 404);
        }
    }

    /**
     * GET /admin/reports/students?class_id=&term_id=&search=
     * Every student in a class with a LOA/AOI/EOC availability flag per category - the "Reports"
     * column on the admin student-listing table. academic_year_id isn't filtered on here (term_id
     * already implies a year); it's accepted purely so the frontend's Year->Term cascade reads
     * consistently, matching how every other admin filter bar in this app works.
     */
    public function listCompetencyStudents(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $classId = (int) $this->query('class_id', 0);
        $termId = (int) $this->query('term_id', 0);
        $search = trim((string) $this->query('search', ''));

        if (!$classId || !$termId) {
            $this->validationError(['class_id' => 'class_id and term_id are required']);
            return;
        }

        $this->success(['students' => (new CompetencyReportService())->listStudentsWithReportAvailability($classId, $termId, $search)]);
    }

    /**
     * GET /admin/reports/students/{studentId}/terms/{termId}
     * The "Student Report Overview" - identifying info plus a summary card per LOA/AOI/EOC
     * category (count, average %, status, descriptor, weight), each flagged available/not so the
     * UI can show "Report not available yet" instead of a fabricated 0%/E.
     */
    public function competencyOverview($studentId, $termId): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = (int) $studentId;
        $termId = (int) $termId;

        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT s.id, s.first_name, s.last_name, s.admission_number, s.class_id,
                    c.name AS class_name, c.stream_name, c.level AS class_level,
                    t.name AS term_name, ay.name AS academic_year_name
             FROM students s
             LEFT JOIN classes c ON s.class_id = c.id
             INNER JOIN terms t ON t.id = :term_id
             LEFT JOIN academic_years ay ON t.academic_year_id = ay.id
             WHERE s.id = :student_id AND s.deleted_at IS NULL"
        );
        $stmt->execute(['student_id' => $studentId, 'term_id' => $termId]);
        $student = $stmt->fetch();

        if (!$student) {
            $this->notFound('Student not found');
            return;
        }
        if (!$student['class_id']) {
            $this->error('This student has no class assigned', 422);
            return;
        }

        $classLevel = $student['class_level'];
        $maxWeight = ReportCardGradingService::maxWeightForClassLevel($classLevel);
        $service = new CompetencyReportService();

        $categories = [];
        foreach (['LOA', 'AOI', 'EOC'] as $category) {
            $avg = $service->calculateStudentCategoryAverage($studentId, $termId, $category);
            if ($avg['count'] === 0 || $avg['percentage'] === null) {
                $categories[$category] = [
                    'available' => false, 'assessment_count' => 0, 'percentage' => null,
                    'status' => null, 'performance_descriptor' => null, 'weight' => null,
                    'total_marks_sum' => 0, 'total_score_sum' => 0,
                ];
                continue;
            }

            $level = ReportCardGradingService::getPerformanceLevel($avg['percentage']);
            $categories[$category] = [
                'available' => true,
                'assessment_count' => $avg['count'],
                'percentage' => $avg['percentage'],
                'status' => $level['status'],
                'performance_descriptor' => $level['descriptor'],
                'weight' => ReportCardGradingService::convertToWeight($avg['percentage'], $classLevel),
                'total_marks_sum' => $avg['total_marks_sum'],
                'total_score_sum' => $avg['total_score_sum'],
            ];
        }

        $this->success([
            'student' => [
                'id' => (int) $student['id'],
                'first_name' => $student['first_name'],
                'last_name' => $student['last_name'],
                'admission_number' => $student['admission_number'],
                'class_name' => $student['class_name'],
                'stream_name' => $student['stream_name'],
            ],
            'term' => ['id' => $termId, 'name' => $student['term_name'], 'academic_year' => $student['academic_year_name']],
            'max_weight' => $maxWeight,
            'categories' => $categories,
        ]);
    }

    /**
     * GET /admin/reports/students/{studentId}/terms/{termId}/categories/{category}
     * One category's full detail report - subject-by-subject (LOA/AOI) or topic-by-topic (EOC)
     * breakdown across every subject the student is assessed in this term, for View/Print/Download.
     */
    public function competencyDetail($studentId, $termId, $category): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = (int) $studentId;
        $termId = (int) $termId;
        $category = strtoupper((string) $category);

        if (!in_array($category, ['LOA', 'AOI', 'EOC'], true)) {
            $this->validationError(['category' => 'category must be LOA, AOI or EOC']);
            return;
        }

        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT s.id, s.first_name, s.last_name, s.admission_number, s.class_id, s.profile_photo, s.gender, s.lin,
                    c.name AS class_name, c.stream_name, c.level AS class_level,
                    t.name AS term_name, ay.name AS academic_year_name
             FROM students s
             LEFT JOIN classes c ON s.class_id = c.id
             INNER JOIN terms t ON t.id = :term_id
             LEFT JOIN academic_years ay ON t.academic_year_id = ay.id
             WHERE s.id = :student_id AND s.deleted_at IS NULL"
        );
        $stmt->execute(['student_id' => $studentId, 'term_id' => $termId]);
        $student = $stmt->fetch();

        if (!$student || !$student['class_id']) {
            $this->notFound('Student not found or has no class assigned');
            return;
        }

        $classLevel = $student['class_level'];
        $service = new CompetencyReportService();

        // one row per topic with its descriptor sentence (name-first, per the reporting spec)
        $rows = $service->detailRowsWithDescriptors($studentId, $termId, $category, $student['first_name']);

        $summary = $service->calculateStudentCategoryAverage($studentId, $termId, $category);
        $overallLevel = $summary['percentage'] !== null ? ReportCardGradingService::getPerformanceLevel($summary['percentage']) : null;

        $school = $db->query('SELECT * FROM school_settings WHERE id = 1')->fetch() ?: null;

        $this->success([
            'student' => [
                'id' => (int) $student['id'],
                'first_name' => $student['first_name'],
                'last_name' => $student['last_name'],
                'admission_number' => $student['admission_number'],
                'class_name' => $student['class_name'],
                'stream_name' => $student['stream_name'],
                'profile_photo' => $student['profile_photo'],
                'gender' => $student['gender'],
                'lin' => $student['lin'],
            ],
            'term' => ['id' => $termId, 'name' => $student['term_name'], 'academic_year' => $student['academic_year_name']],
            'category' => $category,
            'class_level' => $classLevel,
            'max_weight' => ReportCardGradingService::maxWeightForClassLevel($classLevel),
            'available' => $summary['count'] > 0,
            'summary' => [
                'assessment_count' => $summary['count'],
                'percentage' => $summary['percentage'],
                'status' => $overallLevel['status'] ?? null,
                'performance_descriptor' => $overallLevel['descriptor'] ?? null,
                'weight' => $summary['percentage'] !== null ? ReportCardGradingService::convertToWeight($summary['percentage'], $classLevel) : null,
                'total_marks_sum' => $summary['total_marks_sum'],
                'total_score_sum' => $summary['total_score_sum'],
            ],
            'rows' => $rows,
            'school' => $school,
            'generated_at' => date('c'),
        ]);
    }
}
