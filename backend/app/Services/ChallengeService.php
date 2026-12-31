<?php

declare(strict_types=1);

namespace eSpace\App\Services;

/**
 * The class challenge: every week (Monday to Sunday) the streams of a class level play each other.
 * Each learner has one go at up to ten questions from their own work (PracticeService's pool).
 * A stream's points are everybody's percentages added up and shared over the WHOLE class, so any
 * learner who plays lifts the class, whatever they score - and nobody's own score is shown to others.
 */
class ChallengeService
{
    public const CARDS = 10;
    public const FEWEST = 3;

    public static function week(int $ago = 0): string
    {
        return PracticeService::day('monday this week')->modify("-{$ago} week")->format('Y-m-d');
    }

    /** Up to ten keys, going round the subjects so no one subject fills the challenge */
    public static function pick(array $pool): array
    {
        $by = [];
        foreach ($pool as $key => $p) {
            $by[$p['subject_id']][] = $key;
        }
        foreach ($by as &$keys) {
            shuffle($keys);
        }
        unset($keys);
        shuffle($by);
        $out = [];
        while ($by && count($out) < self::CARDS) {
            foreach ($by as $i => $keys) {
                $out[] = array_pop($by[$i]);
                if (!$by[$i]) {
                    unset($by[$i]);
                }
                if (count($out) >= self::CARDS) {
                    break;
                }
            }
        }
        return $out;
    }

    /** @return array<int, array{class_id: int, label: string, learners: int, played: int, points: float, place: int}> best first */
    public static function standings($db, string $className, string $week): array
    {
        $stmt = $db->prepare(
            "SELECT c.id, c.name, c.stream_name,
                    (SELECT COUNT(DISTINCT sde.student_id) FROM student_department_enrollments sde
                      INNER JOIN students st ON st.id = sde.student_id AND st.deleted_at IS NULL AND st.is_active = 1
                      WHERE sde.class_id = c.id AND sde.status = 'active' AND sde.deleted_at IS NULL) AS learners,
                    COUNT(e.id) AS played, COALESCE(SUM(e.right_count / e.total * 100), 0) AS pcts
             FROM classes c
             LEFT JOIN challenge_entries e ON e.class_id = c.id AND e.week_start = ? AND e.finished_at IS NOT NULL
             WHERE c.name = ? AND c.deleted_at IS NULL
             GROUP BY c.id, c.name, c.stream_name"
        );
        $stmt->execute([$week, $className]);
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            if (!(int) $r['learners']) {
                continue;
            }
            $rows[] = [
                'class_id' => (int) $r['id'],
                'label' => $r['name'] . ($r['stream_name'] ? ' ' . $r['stream_name'] : ''),
                'learners' => (int) $r['learners'],
                'played' => (int) $r['played'],
                'points' => self::points((float) $r['pcts'], (int) $r['learners']),
            ];
        }
        return self::rank($rows);
    }

    public static function points(float $sumOfPercentages, int $learners): float
    {
        return $learners > 0 ? round(min(100, $sumOfPercentages / $learners), 1) : 0.0;
    }

    /** Best first; equal points share a place */
    public static function rank(array $rows): array
    {
        usort($rows, fn ($a, $b) => $b['points'] <=> $a['points'] ?: strcmp($a['label'], $b['label']));
        foreach ($rows as $i => &$r) {
            $r['place'] = $i > 0 && $rows[$i - 1]['points'] === $r['points'] ? $rows[$i - 1]['place'] : $i + 1;
        }
        return $rows;
    }

    public static function entry($db, int $studentId, string $week): ?array
    {
        $stmt = $db->prepare("SELECT * FROM challenge_entries WHERE student_id = ? AND week_start = ?");
        $stmt->execute([$studentId, $week]);
        return $stmt->fetch() ?: null;
    }
}
