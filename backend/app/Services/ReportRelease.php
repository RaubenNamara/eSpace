<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use RuntimeException;

/**
 * Which reports are open to whom (report_releases, migration 179). The admin releases a kind of
 * report (the report card, LOA, AOI, EOC or the yearly report) to an audience (students, teachers
 * or HODs) for a term - the yearly one for an academic year - and for the whole school, one class
 * or one learner. Until something is released, only admins see reports. A class release covers
 * the learners in that class now.
 */
final class ReportRelease
{
    public const AUDIENCES = ['students', 'teachers', 'hods'];
    public const TYPES = ['card', 'LOA', 'AOI', 'EOC', 'yearly'];
    public const LABELS = ['card' => 'report card', 'LOA' => 'LOA report', 'AOI' => 'AOI report', 'EOC' => 'EOC report', 'yearly' => 'yearly report'];
    /** A learner has a report card for a term only with marks in at least this many subjects in it */
    public const MIN_SUBJECTS_FOR_CARD = 5;

    /** @var array<string, int> "termId:studentId" => subjects with marks (one request) */
    private static array $markedCache = [];

    private static function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** Whether anything at all is released to an audience (the menu item shows) */
    public static function anyFor(string $audience): bool
    {
        try {
            $stmt = self::db()->prepare('SELECT 1 FROM report_releases WHERE audience = ? LIMIT 1');
            $stmt->execute([$audience]);
            return (bool) $stmt->fetchColumn();
        } catch (\PDOException $e) {
            return false; // migration 179 not run yet
        }
    }

    /**
     * The releases to an audience that reach these learners, for one term (and that term's year,
     * for the yearly report): learner id => the report types open to the audience.
     *
     * @param int[] $studentIds
     * @return array<int, string[]>
     */
    public static function typesFor(string $audience, array $studentIds, int $termId): array
    {
        if (!$studentIds) {
            return [];
        }
        $db = self::db();
        $yearId = (int) ($db->query('SELECT academic_year_id FROM terms WHERE id = ' . $termId)->fetchColumn() ?: 0);
        try {
            $stmt = $db->prepare(
                "SELECT report_type, class_id, student_id FROM report_releases
                 WHERE audience = ?
                   AND ((report_type <> 'yearly' AND (term_id IS NULL OR term_id = ?))
                     OR (report_type = 'yearly' AND (academic_year_id IS NULL OR academic_year_id = ?)))"
            );
            $stmt->execute([$audience, $termId, $yearId]);
            $releases = $stmt->fetchAll();
        } catch (\PDOException $e) {
            return [];
        }
        if (!$releases) {
            return [];
        }
        $in = implode(',', array_fill(0, count($studentIds), '?'));
        $stmt = $db->prepare("SELECT id, class_id FROM students WHERE id IN ({$in})");
        $stmt->execute(array_values($studentIds));
        $classOf = [];
        foreach ($stmt->fetchAll() as $s) {
            $classOf[(int) $s['id']] = $s['class_id'] !== null ? (int) $s['class_id'] : null;
        }
        $out = [];
        foreach ($classOf as $sid => $cid) {
            $types = [];
            foreach ($releases as $r) {
                if ($r['student_id'] !== null ? (int) $r['student_id'] === $sid
                    : ($r['class_id'] === null || ($cid !== null && (int) $r['class_id'] === $cid))) {
                    $types[$r['report_type']] = true;
                }
            }
            if ($types) {
                $out[$sid] = array_values(array_filter(self::TYPES, fn($t) => isset($types[$t])));
            }
        }
        // no report card for a learner with marks in fewer than MIN_SUBJECTS_FOR_CARD subjects that term
        $withCard = array_keys(array_filter($out, fn($t) => in_array('card', $t, true)));
        if ($withCard) {
            $marked = self::subjectsMarked($withCard, $termId);
            foreach ($withCard as $sid) {
                if (($marked[$sid] ?? 0) < self::MIN_SUBJECTS_FOR_CARD) {
                    $out[$sid] = array_values(array_filter($out[$sid], fn($t) => $t !== 'card'));
                    if (!$out[$sid]) {
                        unset($out[$sid]);
                    }
                }
            }
        }
        return $out;
    }

    /**
     * How many subjects each learner has marks in for a term: online work handed back (marked) in
     * the term's dates, and paper exam marks of the term.
     *
     * @param int[] $studentIds
     * @return array<int, int>
     */
    public static function subjectsMarked(array $studentIds, int $termId): array
    {
        $out = [];
        $ask = [];
        foreach ($studentIds as $sid) {
            $key = "{$termId}:{$sid}";
            if (isset(self::$markedCache[$key])) {
                $out[$sid] = self::$markedCache[$key];
            } else {
                $ask[] = (int) $sid;
                $out[$sid] = 0;
            }
        }
        if (!$ask) {
            return $out;
        }
        $db = self::db();
        $stmt = $db->prepare('SELECT start_date, end_date FROM terms WHERE id = ?');
        $stmt->execute([$termId]);
        $term = $stmt->fetch();
        if ($term) {
            $subjects = [];
            foreach (array_chunk($ask, 500) as $chunk) {
                $in = implode(',', $chunk);
                $rows = $db->prepare(
                    "SELECT DISTINCT sb.student_id, a.subject_id
                     FROM assignment_submissions sb
                     INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL AND a.status = 'published' AND a.subject_id IS NOT NULL
                     WHERE sb.student_id IN ({$in}) AND sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.percentage IS NOT NULL
                       AND COALESCE(a.due_date, a.published_at, a.created_at) BETWEEN ? AND ?"
                );
                $rows->execute([$term['start_date'] . ' 00:00:00', $term['end_date'] . ' 23:59:59']);
                foreach ($rows->fetchAll() as $r) {
                    $subjects[(int) $r['student_id']][(int) $r['subject_id']] = true;
                }
                try {
                    $rows = $db->prepare(
                        "SELECT DISTINCT pas.student_id, pa.subject_id
                         FROM physical_assessment_scores pas
                         INNER JOIN physical_assessments pa ON pa.id = pas.physical_assessment_id AND pa.deleted_at IS NULL
                         WHERE pas.student_id IN ({$in}) AND pa.term_id = ? AND pas.score IS NOT NULL AND pa.subject_id IS NOT NULL"
                    );
                    $rows->execute([$termId]);
                    foreach ($rows->fetchAll() as $r) {
                        $subjects[(int) $r['student_id']][(int) $r['subject_id']] = true;
                    }
                } catch (\PDOException $e) {
                    // no paper exams table here
                }
            }
            foreach ($ask as $sid) {
                $out[$sid] = count($subjects[$sid] ?? []);
            }
        }
        foreach ($ask as $sid) {
            self::$markedCache["{$termId}:{$sid}"] = $out[$sid];
        }
        return $out;
    }

    /** Whether one report of one learner for one term is open to an audience */
    public static function covers(string $audience, string $type, int $studentId, int $termId): bool
    {
        return in_array($type, self::typesFor($audience, [$studentId], $termId)[$studentId] ?? [], true);
    }

    /**
     * Every term a learner can open something in, newest first, with what is open in each.
     *
     * @return array<int, array{id: int, name: string, academic_year: ?string, academic_year_id: ?int, is_current: bool, types: string[]}>
     */
    public static function termsForStudent(int $studentId): array
    {
        $out = [];
        foreach (ReportCardView::termsFor($studentId) as $t) {
            $types = self::typesFor('students', [$studentId], (int) $t['id'])[$studentId] ?? [];
            if ($types) {
                $stmt = self::db()->prepare('SELECT academic_year_id FROM terms WHERE id = ?');
                $stmt->execute([(int) $t['id']]);
                $out[] = $t + ['academic_year_id' => ((int) $stmt->fetchColumn()) ?: null, 'types' => $types];
            }
        }
        return $out;
    }

    /**
     * The learners a release reaches now (for its notice).
     *
     * @return int[]
     */
    public static function studentsReached(?int $classId, ?int $studentId): array
    {
        $db = self::db();
        if ($studentId) {
            return [$studentId];
        }
        if ($classId) {
            $stmt = $db->prepare('SELECT id FROM students WHERE class_id = ? AND deleted_at IS NULL');
            $stmt->execute([$classId]);
        } else {
            $stmt = $db->query('SELECT id FROM students WHERE deleted_at IS NULL');
        }
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Every release, newest first, described for the admin's list.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        try {
            return self::db()->query(
                "SELECT r.id, r.audience, r.report_type, r.term_id, r.academic_year_id, r.class_id, r.student_id, r.created_at,
                        t.name AS term_name, tay.name AS term_year, ay.name AS year_name,
                        c.name AS class_name, c.stream_name,
                        CONCAT(s.first_name, ' ', s.last_name) AS student_name, s.admission_number
                 FROM report_releases r
                 LEFT JOIN terms t ON t.id = r.term_id
                 LEFT JOIN academic_years tay ON tay.id = t.academic_year_id
                 LEFT JOIN academic_years ay ON ay.id = r.academic_year_id
                 LEFT JOIN classes c ON c.id = r.class_id
                 LEFT JOIN students s ON s.id = r.student_id
                 ORDER BY r.created_at DESC, r.id DESC"
            )->fetchAll();
        } catch (\PDOException $e) {
            return [];
        }
    }

    /**
     * Open reports to audiences, for a term, for the whole school / a class / a learner, and tell
     * the learners concerned when students are among the audiences. Already-open combinations are
     * skipped. Returns how many releases were added and how many learners were told.
     *
     * @param string[] $audiences
     * @param string[] $types
     * @return array{added: int, told: int}
     */
    public static function release(array $audiences, array $types, int $termId, ?int $classId, ?int $studentId, int $by, string $byRole): array
    {
        $db = self::db();
        $stmt = $db->prepare('SELECT t.id, t.name, t.academic_year_id, ay.name AS year_name FROM terms t LEFT JOIN academic_years ay ON ay.id = t.academic_year_id WHERE t.id = ? AND t.deleted_at IS NULL');
        $stmt->execute([$termId]);
        $term = $stmt->fetch();
        if (!$term) {
            throw new RuntimeException('Term not found');
        }
        $yearId = $term['academic_year_id'] !== null ? (int) $term['academic_year_id'] : null;
        $added = 0;
        $newForStudents = [];
        $exists = $db->prepare(
            'SELECT 1 FROM report_releases WHERE audience = ? AND report_type = ? AND term_id <=> ? AND academic_year_id <=> ? AND class_id <=> ? AND student_id <=> ? LIMIT 1'
        );
        $insert = $db->prepare(
            'INSERT INTO report_releases (audience, report_type, term_id, academic_year_id, class_id, student_id, released_by, released_by_role) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $releaseIds = [];
        foreach ($audiences as $aud) {
            foreach ($types as $type) {
                $t = $type === 'yearly' ? null : $termId;
                $y = $type === 'yearly' ? $yearId : null;
                $exists->execute([$aud, $type, $t, $y, $classId, $studentId]);
                if ($exists->fetchColumn()) {
                    continue;
                }
                $insert->execute([$aud, $type, $t, $y, $classId, $studentId, $by, $byRole]);
                $added++;
                if ($aud === 'students') {
                    $newForStudents[] = $type;
                    $releaseIds[] = (int) $db->lastInsertId();
                }
            }
        }

        $told = 0;
        if ($newForStudents) {
            $notifier = new NotificationService();
            $reached = self::studentsReached($classId, $studentId);
            // the report card goes only to learners with marks in enough subjects; a learner left
            // with nothing new gets no notice
            $marked = in_array('card', $newForStudents, true) ? self::subjectsMarked($reached, $termId) : [];
            foreach ($reached as $sid) {
                $theirs = array_values(array_filter($newForStudents, fn($t) => $t !== 'card' || ($marked[$sid] ?? 0) >= self::MIN_SUBJECTS_FOR_CARD));
                if (!$theirs) {
                    continue;
                }
                $names = array_map(fn($t) => self::LABELS[$t], $theirs);
                $what = count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' and ' . end($names) : $names[0];
                // "Term 3 2026 report card and AOI report"; the yearly report on its own: "2026 yearly report"
                $termLabel = $theirs === ['yearly'] ? (string) ($term['year_name'] ?? '') : trim($term['name'] . ' ' . ($term['year_name'] ?? ''));
                $title = count($names) > 1 ? 'Congratulations! Your reports are ready' : 'Congratulations! Your ' . $names[0] . ' is ready';
                $message = trim("Your {$termLabel}") . " {$what} " . (count($names) > 1 ? 'are' : 'is') . ' ready. Tap here to open ' . (count($names) > 1 ? 'them' : 'it') . '.';
                try {
                    $notifier->notify($sid, 'student', 'report_ready', $title, $message, [
                        'term_id' => $termId,
                        'types' => $theirs,
                        'release_ids' => $releaseIds,
                    ]);
                    $told++;
                } catch (\Throwable $e) {
                    error_log('Report release notice: ' . $e->getMessage());
                }
            }
        }
        return ['added' => $added, 'told' => $told];
    }

    public static function withdraw(int $id): bool
    {
        $stmt = self::db()->prepare('DELETE FROM report_releases WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * The newest release reaching a learner, for the dashboard's congratulations: what is open and
     * for which term, or null.
     *
     * @return array{release_id: int, term_id: ?int, term_name: ?string, academic_year: ?string, types: string[], released_at: string}|null
     */
    public static function latestForStudent(int $studentId): ?array
    {
        $db = self::db();
        try {
            $stmt = $db->prepare(
                "SELECT r.id, r.report_type, r.term_id, r.academic_year_id, r.created_at, t.name AS term_name, COALESCE(tay.name, ay.name) AS year_name
                 FROM report_releases r
                 LEFT JOIN terms t ON t.id = r.term_id
                 LEFT JOIN academic_years tay ON tay.id = t.academic_year_id
                 LEFT JOIN academic_years ay ON ay.id = r.academic_year_id
                 WHERE r.audience = 'students'
                   AND (r.student_id = :sid OR (r.student_id IS NULL AND (r.class_id IS NULL OR r.class_id = (SELECT class_id FROM students WHERE id = :sid2))))
                 ORDER BY r.created_at DESC, r.id DESC LIMIT 10"
            );
            $stmt->execute(['sid' => $studentId, 'sid2' => $studentId]);
            $rows = $stmt->fetchAll();
        } catch (\PDOException $e) {
            return null;
        }
        if (!$rows) {
            return null;
        }
        // the newest release, with the others made in the same moment (one "Release" press)
        $top = $rows[0];
        $types = [];
        $termId = null;
        foreach ($rows as $r) {
            if (abs(strtotime($r['created_at']) - strtotime($top['created_at'])) > 5) {
                break;
            }
            $types[$r['report_type']] = true;
            if ($termId === null && $r['term_id'] !== null) {
                $termId = (int) $r['term_id'];
                $top['term_name'] = $r['term_name'];
            }
        }
        if ($termId === null) {
            // a yearly-only release: open the newest term of that year the learner can see
            $stmt = $db->prepare('SELECT id, name FROM terms WHERE academic_year_id <=> ? AND deleted_at IS NULL AND start_date <= CURDATE() ORDER BY start_date DESC LIMIT 1');
            $stmt->execute([$top['academic_year_id']]);
            $t = $stmt->fetch();
            $termId = $t ? (int) $t['id'] : null;
            $top['term_name'] = $t['name'] ?? null;
        }
        // no report card without marks in enough subjects: nothing to celebrate if that was all
        if (isset($types['card']) && (!$termId || (self::subjectsMarked([$studentId], $termId)[$studentId] ?? 0) < self::MIN_SUBJECTS_FOR_CARD)) {
            unset($types['card']);
        }
        if (!$types) {
            return null;
        }
        return [
            'release_id' => (int) $top['id'],
            'term_id' => $termId,
            'term_name' => $top['term_name'],
            'academic_year' => $top['year_name'],
            'types' => array_values(array_filter(self::TYPES, fn($t) => isset($types[$t]))),
            'released_at' => (string) $top['created_at'],
            // the term's average score, which sets the tone of the dashboard's congratulations
            'average_pct' => $termId ? self::averageFor($studentId, $termId) : null,
        ];
    }

    private static function averageFor(int $studentId, int $termId): ?float
    {
        try {
            return ReportCardView::termAveragePct($studentId, $termId);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
