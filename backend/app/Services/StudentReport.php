<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use RuntimeException;

/**
 * The five reports of one learner, built the same way for every reader (admin, the learner, their
 * teachers and HOD): the report card (ReportCardView), the LOA / AOI / EOC report
 * (CompetencyReportService) and the yearly report (MarksReportService). Who may read which is
 * decided by the caller (ReportRelease).
 */
final class StudentReport
{
    private static function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** @throws RuntimeException when the learner, term or kind of report is unknown */
    public static function build(string $type, int $studentId, int $termId): array
    {
        return match ($type) {
            'card' => ReportCardView::build($studentId, $termId),
            'LOA', 'AOI', 'EOC' => self::competency($studentId, $termId, $type),
            'yearly' => self::yearly($studentId, $termId),
            default => throw new RuntimeException('Unknown report'),
        };
    }

    /** The learner's LOA, AOI or EOC report for a term */
    public static function competency(int $studentId, int $termId, string $category): array
    {
        $db = self::db();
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
            throw new RuntimeException('Student not found or has no class assigned');
        }

        $classLevel = $student['class_level'];
        $service = new CompetencyReportService();
        // one row per topic with its descriptor sentence (name-first, per the reporting spec)
        $rows = $service->detailRowsWithDescriptors($studentId, $termId, $category, $student['first_name']);
        $summary = $service->calculateStudentCategoryAverage($studentId, $termId, $category);
        $overallLevel = $summary['percentage'] !== null ? ReportCardGradingService::getPerformanceLevel($summary['percentage']) : null;
        $school = $db->query('SELECT * FROM school_settings WHERE id = 1')->fetch() ?: null;

        return [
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
        ];
    }

    /** The learner's yearly report: the academic year of the given term */
    public static function yearly(int $studentId, int $termId): array
    {
        $stmt = self::db()->prepare('SELECT ay.id, ay.name FROM terms t INNER JOIN academic_years ay ON ay.id = t.academic_year_id WHERE t.id = ?');
        $stmt->execute([$termId]);
        $year = $stmt->fetch();
        if (!$year) {
            throw new RuntimeException('Academic year not found');
        }
        return MarksReportService::build($studentId, MarksReportService::termsOfYear((int) $year['id']), 'year', "Academic year {$year['name']}");
    }
}
