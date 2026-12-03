<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ReportRelease;
use eSpace\App\Services\StudentReport;
use RuntimeException;

/**
 * Student Report Card Controller
 *
 * The learner's own reports, read-only: only the ones the admin has released to them
 * (ReportRelease - the report card, LOA, AOI, EOC or yearly report, for a term, to the whole
 * school, their class or just them).
 */
class ReportCardController extends Controller
{
    private function getStudentId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    /**
     * GET /student/report-cards/access - whether the menu shows My reports
     */
    public function access(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $studentId = $this->getStudentId();
        $this->success(['allowed' => $studentId && ReportRelease::termsForStudent($studentId)]);
    }

    /**
     * GET /student/report-cards/latest - the newest release reaching the learner (the dashboard's
     * congratulations), or null
     */
    public function latest(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $studentId = $this->getStudentId();
        $this->success(['release' => $studentId ? ReportRelease::latestForStudent($studentId) : null]);
    }

    /**
     * GET /student/report-cards/terms
     */
    public function listTerms(): void
    {
        $this->index();
    }

    /**
     * GET /student/report-cards - the terms with something released to the learner, newest first,
     * each with the reports open in it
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
        $terms = ReportRelease::termsForStudent($studentId);
        if (!$terms) {
            $this->forbidden('No reports have been released to you yet');
            return;
        }
        $this->success(['terms' => $terms]);
    }

    /**
     * GET /student/report-cards/{termId}?type=card|LOA|AOI|EOC|yearly (default card)
     */
    public function show($termId): void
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
        $type = (string) ($this->query('type', 'card') ?: 'card');
        $type = in_array(strtoupper($type), ['LOA', 'AOI', 'EOC'], true) ? strtoupper($type) : strtolower($type);
        if (!in_array($type, ReportRelease::TYPES, true)) {
            $this->validationError(['type' => 'Unknown report']);
            return;
        }
        if (!ReportRelease::covers('students', $type, $studentId, (int) $termId)) {
            $this->forbidden('That report has not been released to you');
            return;
        }
        try {
            $this->success(StudentReport::build($type, $studentId, (int) $termId));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage(), 404);
        }
    }
}
