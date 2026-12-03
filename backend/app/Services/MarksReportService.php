<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use RuntimeException;

/**
 * One learner's marks for a term or a whole academic year - every marked assessment (online and
 * paper), subject by subject, with each term's average, weight and grade and, for a year, the
 * year's. Built from each term's report card (ReportCardView::build), so the grades, the weights
 * and what counts as missed are exactly the report card's.
 */
class MarksReportService
{
    private static function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** The terms of an academic year that have begun, in order */
    public static function termsOfYear(int $yearId): array
    {
        $stmt = self::db()->prepare(
            'SELECT id FROM terms WHERE academic_year_id = ? AND deleted_at IS NULL AND start_date <= CURDATE() ORDER BY start_date'
        );
        $stmt->execute([$yearId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param int[] $termIds in order
     */
    public static function build(int $studentId, array $termIds, string $scope, string $title): array
    {
        if (!$termIds) {
            throw new RuntimeException('No term of that year has begun yet.');
        }
        $cards = [];
        foreach ($termIds as $tid) {
            $cards[$tid] = ReportCardView::build($studentId, $tid);
        }
        $last = $cards[end($termIds)];
        $maxWeight = (int) $last['max_weight'];

        $subjects = [];
        $terms = [];
        foreach ($cards as $tid => $card) {
            $terms[] = [
                'id' => $tid,
                'name' => $card['term']['name'],
                'academic_year' => $card['term']['academic_year'] ?? null,
                'overall_avg_weight' => $card['overall_avg_weight'] ?: null,
                'performance_level' => $card['performance_level'],
                'graded_subjects' => (int) ($card['graded_subjects'] ?? 0),
                'previous_term' => $card['previous_term'] ?? null,
            ];
            $record = $card['activity']['record'] ?? [];
            foreach ($card['subjects'] as $s) {
                $sid = (int) $s['subject_id'];
                $subjects[$sid] ??= [
                    'subject_id' => $sid,
                    'subject_name' => $s['subject_name'],
                    'teacher_initials' => $s['teacher_initials'] ?? null,
                    'terms' => [],
                    'items' => [],
                ];
                $items = array_values(array_filter($record, fn($r) => (int) $r['subject_id'] === $sid));
                $done = array_values(array_filter($items, fn($r) => empty($r['missed']) && $r['percentage'] !== null));
                $assessed = ($s['assessed'] ?? false) && $s['grade'] !== null;
                $subjects[$sid]['terms'][$tid] = [
                    'count' => count($done),
                    'missed' => count($items) - count($done),
                    'avg_pct' => $done ? round(array_sum(array_column($done, 'percentage')) / count($done), 1) : null,
                    'avg_weight' => $assessed ? (float) $s['avg_weight'] : null,
                    'grade' => $assessed ? $s['grade'] : null,
                    'graded' => (bool) ($s['graded'] ?? false),
                    'prev_avg_pct' => $s['prev_avg_pct'] ?? null,
                ];
                foreach ($items as $it) {
                    $subjects[$sid]['items'][] = [
                        'term_id' => $tid,
                        'date' => $it['date'],
                        'title' => $it['title'],
                        'kind' => $it['kind'],
                        'score' => $it['score'],
                        'out_of' => $it['out_of'],
                        'percentage' => $it['percentage'],
                        'missed' => !empty($it['missed']),
                        'topic' => $it['topic'] ?? null,
                        'theme' => $it['theme'] ?? null,
                    ];
                }
            }
        }

        // the year: every mark of every term, on the report card's weights
        $yearWeights = [];
        foreach ($subjects as &$sub) {
            $done = array_values(array_filter($sub['items'], fn($i) => !$i['missed'] && $i['percentage'] !== null));
            if (!$done) {
                $sub['year'] = null;
                continue;
            }
            $avg = ReportCardGradingService::averageWeight(array_map(fn($i) => ReportCardGradingService::percentageToWeight((float) $i['percentage'], $maxWeight), $done));
            $sub['year'] = [
                'count' => count($done),
                'avg_pct' => round(array_sum(array_column($done, 'percentage')) / count($done), 1),
                'avg_weight' => $avg,
                'grade' => ReportCardGradingService::weightToGrade($avg, $maxWeight),
            ];
            $yearWeights[] = $avg;
        }
        unset($sub);
        $subjects = array_values($subjects);
        usort($subjects, fn($a, $b) => strcasecmp((string) $a['subject_name'], (string) $b['subject_name']));

        $yearAvg = $yearWeights ? round(array_sum($yearWeights) / count($yearWeights), 1) : null;
        $allDone = array_merge(...array_map(fn($s) => array_values(array_filter($s['items'], fn($i) => !$i['missed'] && $i['percentage'] !== null)), $subjects ?: [['items' => []]]));

        return [
            'scope' => $scope,
            'title' => $title,
            'student' => $last['student'],
            'class_name' => $last['class_name'] ?? null,
            'stream_name' => $last['stream_name'] ?? null,
            'class_level' => $last['class_level'] ?? null,
            'max_weight' => $maxWeight,
            'school' => $last['school'] ?? null,
            'terms' => $terms,
            'subjects' => $subjects,
            'summary' => [
                'assessments' => count($allDone),
                'missed' => array_sum(array_map(fn($s) => count(array_filter($s['items'], fn($i) => $i['missed'])), $subjects)),
                'avg_pct' => $allDone ? round(array_sum(array_column($allDone, 'percentage')) / count($allDone), 1) : null,
                'avg_weight' => $yearAvg,
                'performance_level' => $yearAvg !== null ? ReportCardGradingService::weightToPerformanceLevel($yearAvg, $maxWeight) : null,
                'grade' => $yearAvg !== null ? ReportCardGradingService::weightToGrade($yearAvg, $maxWeight) : null,
            ],
            'pass_from' => ReportCardView::PASS_FROM,
            'generated_at' => date('c'),
        ];
    }
}
