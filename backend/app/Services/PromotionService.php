<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\App\Support\Schema;

/**
 * Moving learners on at the end of a year, shared by the "Promote the whole school" button
 * (Admin\PromotionController), the bulk assign of finished S.4s to S.5, and the SMIS sync (which
 * just follows what SMIS already did).
 *
 *  - S.1, S.2, S.3 and S.5 move up to the next class in the same stream. Their old enrolments are
 *    closed as 'promoted' with an end date, never deleted, so they keep all their work, marks,
 *    eNotes and books from the old class (StudentAccess::keptEnrollmentSql).
 *  - S.4 finish O Level: enrolments closed as 'completed' and standing 'completed_o' (grayed). They
 *    can still sign in and see their work. Those staying on are bulk-assigned to an S.5 class with
 *    the subjects they take (assignToClass), which makes them active again.
 *  - S.6 finish A Level: closed as 'completed', standing 'completed_a' (grayed for good).
 *  - Left the school: closed as 'transferred', standing 'left' (grayed).
 *
 * Callers own the transaction.
 */
final class PromotionService
{
    public const GRAYED = ['completed_o', 'completed_a', 'left'];

    public function __construct(private \PDO $db)
    {
    }

    public static function hasStanding(\PDO $db): bool
    {
        return Schema::hasColumn($db, 'students', 'standing');
    }

    /** "S.1", "S1", "s 3", "Senior 4" -> 1..6, or null for anything else */
    public static function classNumber(?string $name): ?int
    {
        if ($name !== null && preg_match('/^\s*(?:S|SENIOR)\.?\s*([1-6])\s*$/i', $name, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    /** What the year-end button does with a class: 'up', 'complete_o', 'complete_a' or 'none' */
    public static function stepFor(?string $className): string
    {
        $n = self::classNumber($className);
        if ($n === null) {
            return 'none';
        }
        return match ($n) {
            4 => 'complete_o',
            6 => 'complete_a',
            default => 'up',
        };
    }

    public static function levelFor(int $number): string
    {
        return $number >= 5 ? 'A Level' : 'O Level';
    }

    /**
     * The class a learner moves into: the same stream, next number, in the given year. Made when
     * the school has not set it up yet (like the SMIS sync does).
     *
     * @return array{id: int, created: bool}
     */
    public function destinationClass(string $name, ?string $stream, int $yearId, bool $create = true): array
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM classes WHERE name = ? AND " . ($stream === null || $stream === '' ? "(stream_name IS NULL OR stream_name = '')" : "stream_name = ?") . "
             AND academic_year_id = ? AND deleted_at IS NULL ORDER BY id LIMIT 1"
        );
        $stmt->execute($stream === null || $stream === '' ? [$name, $yearId] : [$name, $stream, $yearId]);
        $id = (int) $stmt->fetchColumn();
        if ($id || !$create) {
            return ['id' => $id, 'created' => false];
        }
        $number = (int) self::classNumber($name);
        $this->db->prepare("INSERT INTO classes (name, level, stream_name, academic_year_id, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())")
            ->execute([$name, self::levelFor($number), $stream === '' ? null : $stream, $yearId]);
        return ['id' => (int) $this->db->lastInsertId(), 'created' => true];
    }

    /**
     * Into another class: every active enrolment is closed as 'promoted' (kept for the learner's
     * history) and one is opened in the new class for each department - the same departments, or
     * the ones given (a change of level, where O Level subjects do not carry on). The learner is
     * made active again if they were grayed, and the move is written to student_promotions.
     *
     * @param int[]|null $departmentIds null = carry on the departments they have now
     * @return int enrolments opened
     */
    public function moveTo(int $studentId, int $toClassId, ?array $departmentIds, ?int $termId, ?int $by): int
    {
        $student = $this->db->prepare(
            "SELECT s.class_id, c.academic_year_id FROM students s LEFT JOIN classes c ON c.id = s.class_id WHERE s.id = ?"
        );
        $student->execute([$studentId]);
        $before = $student->fetch(\PDO::FETCH_ASSOC) ?: ['class_id' => null, 'academic_year_id' => null];

        $to = $this->db->prepare(
            "SELECT c.id, c.academic_year_id, ay.name AS year_name FROM classes c
             INNER JOIN academic_years ay ON ay.id = c.academic_year_id WHERE c.id = ?"
        );
        $to->execute([$toClassId]);
        $toClass = $to->fetch(\PDO::FETCH_ASSOC);
        if (!$toClass) {
            throw new \RuntimeException('That class no longer exists.');
        }

        $active = $this->db->prepare(
            "SELECT id, department_id FROM student_department_enrollments
             WHERE student_id = ? AND status = 'active' AND deleted_at IS NULL"
        );
        $active->execute([$studentId]);
        $rows = $active->fetchAll(\PDO::FETCH_ASSOC);

        $close = $this->db->prepare(
            "UPDATE student_department_enrollments SET status = 'promoted', end_date = CURDATE() WHERE id = ?"
        );
        $fromByDept = [];
        foreach ($rows as $row) {
            $close->execute([(int) $row['id']]);
            $fromByDept[(int) $row['department_id']] = (int) $row['id'];
        }

        $departments = $departmentIds !== null
            ? array_values(array_unique(array_map('intval', $departmentIds)))
            : array_keys($fromByDept);
        $open = $this->db->prepare(
            "INSERT INTO student_department_enrollments
                (student_id, department_id, academic_year, class_id, start_date, status, term_joined_id, promoted_from_enrollment_id, enrolled_at)
             VALUES (?, ?, ?, ?, CURDATE(), 'active', ?, ?, NOW())"
        );
        foreach ($departments as $deptId) {
            $open->execute([$studentId, $deptId, $toClass['year_name'], $toClassId, $termId, $fromByDept[$deptId] ?? null]);
        }

        $standing = self::hasStanding($this->db)
            ? ", standing = 'active', standing_changed_at = IF(standing = 'active', standing_changed_at, NOW())"
            : '';
        $this->db->prepare("UPDATE students SET class_id = ?{$standing}, updated_at = NOW() WHERE id = ?")
            ->execute([$toClassId, $studentId]);

        if ($before['class_id'] && $before['academic_year_id'] && (int) $before['class_id'] !== $toClassId) {
            $this->db->prepare(
                "INSERT INTO student_promotions
                    (student_id, from_class_id, to_class_id, from_academic_year_id, to_academic_year_id, term_id, enrollments_migrated_count, promoted_by, promoted_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
            )->execute([
                $studentId, (int) $before['class_id'], $toClassId, (int) $before['academic_year_id'],
                (int) $toClass['academic_year_id'], $termId, count($departments), $by,
            ]);
        }
        return count($departments);
    }

    /**
     * Grays a learner: active enrolments closed ('completed' when they finished S.4/S.6,
     * 'transferred' when they left) and their standing set. Their class stays, as the last one
     * they were in.
     *
     * @return int[] the enrolments closed (the SMIS sync keeps them, to undo this if they come back)
     */
    public function gray(int $studentId, string $standing): array
    {
        if (!in_array($standing, self::GRAYED, true)) {
            throw new \InvalidArgumentException('Unknown standing');
        }
        $active = $this->db->prepare("SELECT id FROM student_department_enrollments WHERE student_id = ? AND status = 'active' AND deleted_at IS NULL");
        $active->execute([$studentId]);
        $ids = array_map('intval', $active->fetchAll(\PDO::FETCH_COLUMN));
        $this->db->prepare(
            "UPDATE student_department_enrollments SET status = ?, end_date = CURDATE()
             WHERE student_id = ? AND status = 'active' AND deleted_at IS NULL"
        )->execute([$standing === 'left' ? 'transferred' : 'completed', $studentId]);
        if (self::hasStanding($this->db)) {
            $this->db->prepare("UPDATE students SET standing = ?, standing_changed_at = NOW(), updated_at = NOW() WHERE id = ?")
                ->execute([$standing, $studentId]);
        }
        return $ids;
    }

    /** The grayed standing a learner gets when they stop being on the roster, from their last class */
    public static function standingWhenGone(?string $className): string
    {
        return match (self::classNumber($className)) {
            4 => 'completed_o',
            6 => 'completed_a',
            default => 'left',
        };
    }

    /**
     * What the button would do, class by class: no writes.
     *
     * @return array{classes: array<int, array>, totals: array<string, int>}
     */
    public function previewSchool(int $fromYearId, int $toYearId): array
    {
        $classes = [];
        $totals = ['up' => 0, 'complete_o' => 0, 'complete_a' => 0, 'none' => 0];
        foreach ($this->learnersByClass($fromYearId) as $class) {
            $step = self::stepFor($class['name']);
            $destination = null;
            if ($step === 'up') {
                $name = 'S.' . (self::classNumber($class['name']) + 1);
                $found = $this->destinationClass($name, $class['stream_name'], $toYearId, false);
                $destination = ['name' => $name, 'stream_name' => $class['stream_name'], 'exists' => $found['id'] > 0];
            }
            $count = count($class['students']);
            $totals[$step] += $count;
            $classes[] = [
                'class_id' => (int) $class['id'],
                'name' => $class['name'],
                'stream_name' => $class['stream_name'],
                'learners' => $count,
                'step' => $step,
                'destination' => $destination,
            ];
        }
        return ['classes' => $classes, 'totals' => $totals];
    }

    /**
     * The button. Learners already moved (by an earlier run, or by the SMIS sync) are no longer in
     * the old year's classes, so running it twice changes nothing more.
     *
     * @return array{counts: array<string, int>, details: array<string, array>}
     */
    public function promoteSchool(int $fromYearId, int $toYearId, ?int $termId, ?int $by): array
    {
        $counts = ['promoted' => 0, 'completed_o' => 0, 'completed_a' => 0, 'skipped' => 0];
        $details = ['created_classes' => [], 'skipped' => [], 'no_subjects' => []];
        foreach ($this->learnersByClass($fromYearId) as $class) {
            $step = self::stepFor($class['name']);
            $label = $class['name'] . ($class['stream_name'] ? ' ' . $class['stream_name'] : '');
            if ($step === 'none') {
                $counts['skipped'] += count($class['students']);
                $details['skipped'][] = "{$label}: not an S.1-S.6 class, so its learners were left where they are";
                continue;
            }
            if ($step === 'up') {
                $name = 'S.' . (self::classNumber($class['name']) + 1);
                $dest = $this->destinationClass($name, $class['stream_name'], $toYearId);
                if ($dest['created']) {
                    $details['created_classes'][] = $name . ($class['stream_name'] ? ' ' . $class['stream_name'] : '');
                }
                foreach ($class['students'] as $s) {
                    if ($this->moveTo((int) $s['id'], $dest['id'], null, $termId, $by) === 0) {
                        $details['no_subjects'][] = trim("{$s['admission_number']} {$s['first_name']} {$s['last_name']}");
                    }
                    $counts['promoted']++;
                }
                continue;
            }
            $standing = $step === 'complete_o' ? 'completed_o' : 'completed_a';
            foreach ($class['students'] as $s) {
                $this->gray((int) $s['id'], $standing);
                $counts[$standing]++;
            }
        }
        return ['counts' => $counts, 'details' => $details];
    }

    /**
     * Finished S.4s (or anyone grayed as completed_o) into an S.5 class with the subjects they take.
     *
     * @param int[] $studentIds
     * @param int[] $departmentIds
     * @return array{assigned: int, skipped: int[]}
     */
    public function assignToClass(array $studentIds, int $toClassId, array $departmentIds, ?int $termId, ?int $by): array
    {
        $check = $this->db->prepare(
            "SELECT id FROM students WHERE id = ? AND deleted_at IS NULL AND standing = 'completed_o'"
        );
        $assigned = 0;
        $skipped = [];
        foreach (array_unique(array_map('intval', $studentIds)) as $sid) {
            $check->execute([$sid]);
            if (!$check->fetchColumn()) {
                $skipped[] = $sid;
                continue;
            }
            $this->moveTo($sid, $toClassId, $departmentIds, $termId, $by);
            $assigned++;
        }
        return ['assigned' => $assigned, 'skipped' => $skipped];
    }

    /**
     * Active learners in the year's classes, grouped by class. Content-only accounts and accounts
     * an admin turned off are not part of the register, so the button leaves them.
     *
     * @return array<int, array{id: int, name: string, stream_name: ?string, students: array}>
     */
    private function learnersByClass(int $yearId): array
    {
        $contentOnly = Schema::hasColumn($this->db, 'students', 'is_content_only') ? ' AND s.is_content_only = 0' : '';
        $standing = self::hasStanding($this->db) ? " AND s.standing = 'active'" : '';
        $stmt = $this->db->prepare(
            "SELECT c.id AS class_id, c.name, c.stream_name, s.id, s.admission_number, s.first_name, s.last_name
             FROM classes c
             INNER JOIN students s ON s.class_id = c.id AND s.deleted_at IS NULL AND s.is_active = 1{$contentOnly}{$standing}
             WHERE c.academic_year_id = ? AND c.deleted_at IS NULL
             ORDER BY c.name, c.stream_name, s.last_name, s.first_name"
        );
        $stmt->execute([$yearId]);
        $out = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $cid = (int) $row['class_id'];
            $out[$cid] ??= ['id' => $cid, 'name' => $row['name'], 'stream_name' => $row['stream_name'], 'students' => []];
            $out[$cid]['students'][] = $row;
        }
        return array_values($out);
    }
}
