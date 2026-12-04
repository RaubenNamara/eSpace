<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use RuntimeException;

/**
 * A learner's report card for a term, as it is shown - to the admin, and (when the super admin
 * allows it) to the learner, their teachers and their parent.
 *
 * The card is always there, even before any mark: every subject the learner takes this term
 * (their department enrolments) has a row, marked "not yet assessed" until marks come in.
 *  - A card the school has made (ReportCardService::generateFullReport) is shown as made: "final".
 *  - Otherwise it is "provisional": grades are worked out live from released marks only (work the
 *    teacher has returned, and paper exams set to count), with no AI remarks and nothing saved.
 * On top of the grades it carries the term on Tusome, subject by subject: work set and handed in
 * (and on time), eNote topics read, live classes attended, plus days active and revision.
 */
final class ReportCardView
{
    /** A piece of marked work counts as passed from this percentage */
    public const PASS_FROM = 50.0;

    /** An assessment's curriculum topics and themes (its linked topics, else its eNote topic), for the marks record. Needs the assignment as `a`. */
    private const TOPIC_COLUMNS = "(SELECT GROUP_CONCAT(DISTINCT ct.topic ORDER BY ct.topic SEPARATOR '; ') FROM assignment_curriculum_topics act
                 INNER JOIN enote_curriculum_topics ct ON ct.id = act.curriculum_topic_id AND ct.deleted_at IS NULL WHERE act.assignment_id = a.id) AS topic_names,
            (SELECT GROUP_CONCAT(DISTINCT ct.theme_branch ORDER BY ct.theme_branch SEPARATOR '; ') FROM assignment_curriculum_topics act
                 INNER JOIN enote_curriculum_topics ct ON ct.id = act.curriculum_topic_id AND ct.deleted_at IS NULL WHERE act.assignment_id = a.id) AS theme_names,
            (SELECT et.title FROM enote_topics et WHERE et.id = a.enote_topic_id AND et.deleted_at IS NULL) AS enote_topic";

    private static function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** Who besides the admins may see report cards (school_settings, migrations 160 and 178) */
    public static function visibility(): array
    {
        try {
            // SELECT * so a missing column (a migration not run yet) just reads as "off"
            $row = self::db()->query('SELECT * FROM school_settings WHERE id = 1')->fetch() ?: null;
        } catch (\PDOException $e) {
            $row = null;
        }
        return [
            'students' => (bool) ($row['report_cards_students'] ?? false),
            'teachers' => (bool) ($row['report_cards_teachers'] ?? false),
            'hods' => (bool) ($row['report_cards_hods'] ?? false),
            'parents' => (bool) ($row['report_cards_parents'] ?? false),
        ];
    }

    public static function allowed(string $who): bool
    {
        return self::visibility()[$who] ?? false;
    }

    /**
     * Tell a learner their card for a term is ready once it is made - only when the report card is
     * released to them (ReportRelease), and not when they were already told about it (on release).
     */
    public static function announceReady(int $studentId, int $termId): void
    {
        if (!ReportRelease::covers('students', 'card', $studentId, $termId)) {
            return;
        }
        $db = self::db();
        try {
            $stmt = $db->prepare(
                "SELECT rc.id, t.name AS term_name, ay.name AS academic_year
                 FROM report_cards rc INNER JOIN terms t ON t.id = rc.term_id LEFT JOIN academic_years ay ON ay.id = t.academic_year_id
                 WHERE rc.student_id = ? AND rc.term_id = ? AND EXISTS (SELECT 1 FROM report_card_subjects s WHERE s.report_card_id = rc.id)"
            );
            $stmt->execute([$studentId, $termId]);
            $card = $stmt->fetch();
            if (!$card) {
                return;
            }
            $stmt = $db->prepare(
                "SELECT 1 FROM notifications WHERE user_id = ? AND user_role = 'student'
                   AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.term_id')) = ?
                   AND (type = 'report_card_ready' OR (type = 'report_ready' AND JSON_CONTAINS(JSON_EXTRACT(data, '$.types'), '\"card\"')))
                 LIMIT 1"
            );
            $stmt->execute([$studentId, (string) $termId]);
            if ($stmt->fetchColumn()) {
                return;
            }
            $term = trim($card['term_name'] . ' ' . ($card['academic_year'] ?? ''));
            (new NotificationService())->notify(
                $studentId,
                'student',
                'report_ready',
                'Congratulations! Your report card is ready',
                "Your {$term} report card has been generated. Tap here to open it.",
                ['term_id' => $termId, 'types' => ['card'], 'report_card_id' => (int) $card['id']]
            );
        } catch (\Throwable $e) {
            error_log('Report card notice: ' . $e->getMessage()); // a notice must never stop a card
        }
    }

    /**
     * The terms a learner has been at school for (from their first enrolment up to now), newest
     * first - the ones their card can be opened for.
     */
    public static function termsFor(int $studentId): array
    {
        $db = self::db();
        $stmt = $db->prepare(
            "SELECT MIN(start_date) FROM student_department_enrollments WHERE student_id = ? AND deleted_at IS NULL"
        );
        $stmt->execute([$studentId]);
        $since = $stmt->fetchColumn() ?: null;

        $stmt = $db->prepare(
            "SELECT t.id, t.name, ay.name AS academic_year, t.is_current, t.start_date, t.end_date
             FROM terms t LEFT JOIN academic_years ay ON ay.id = t.academic_year_id
             WHERE t.deleted_at IS NULL AND t.start_date <= CURDATE()
               AND (:since IS NULL OR t.end_date >= :since2
                    OR EXISTS (SELECT 1 FROM report_cards rc WHERE rc.term_id = t.id AND rc.student_id = :sid))
             ORDER BY t.start_date DESC"
        );
        $stmt->execute(['since' => $since, 'since2' => $since, 'sid' => $studentId]);
        return array_map(fn($t) => [
            'id' => (int) $t['id'],
            'name' => $t['name'],
            'academic_year' => $t['academic_year'],
            'is_current' => (bool) $t['is_current'],
        ], $stmt->fetchAll());
    }

    /** @throws RuntimeException when the learner or the term doesn't exist */
    public static function build(int $studentId, int $termId): array
    {
        $db = self::db();

        $stmt = $db->prepare('SELECT id, name, start_date, end_date FROM terms WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$termId]);
        $term = $stmt->fetch();
        if (!$term) {
            throw new RuntimeException('Term not found.');
        }
        $from = $term['start_date'] . ' 00:00:00';
        $to = $term['end_date'] . ' 23:59:59';

        $stmt = $db->prepare('SELECT id FROM report_cards WHERE student_id = ? AND term_id = ?');
        $stmt->execute([$studentId, $termId]);
        $storedId = (int) ($stmt->fetchColumn() ?: 0);

        $service = new ReportCardService();
        $card = $storedId ? $service->getFullReport($storedId) : self::skeleton($studentId, $termId);
        $final = $storedId && count($card['subjects']) > 0;
        $maxWeight = (int) $card['max_weight'];

        if (!$final) {
            self::gradeLive($card, $studentId, $termId, $from, $to, $maxWeight);
        }

        foreach ($card['subjects'] as &$s) {
            $s['assessed'] = true;
        }
        unset($s);

        // every subject the learner takes this term, with or without marks
        $teachers = self::teachersByDepartment($studentId);
        $have = array_flip(array_map(fn($s) => (int) $s['subject_id'], $card['subjects']));
        foreach (self::subjectsTaken($studentId, $term['start_date'], $term['end_date']) as $sub) {
            $dept = (int) $sub['department_id'];
            if (isset($have[(int) $sub['id']])) {
                continue;
            }
            $card['subjects'][] = [
                'subject_id' => (int) $sub['id'],
                'subject_name' => $sub['name'],
                'subject_code' => $sub['code'],
                'avg_weight' => 0.0,
                'grade' => null,
                'descriptor_text' => null,
                'teacher_initials' => $teachers[$dept]['initials'] ?? null,
                'assignments_included_count' => 0,
                'assignments_total_count' => 0,
                'constructs' => [],
                'competencies' => [],
                'assessed' => false,
            ];
        }
        $deptOf = self::departmentsOf(array_map(fn($s) => (int) $s['subject_id'], $card['subjects']));
        // Tr: whoever set the work the learner was assessed on in the subject this term (their
        // teacher account); with nothing assessed yet, the teacher they are enrolled with
        $assessors = self::assessorsBySubject($studentId, $termId, $from, $to);
        foreach ($card['subjects'] as &$s) {
            $by = $assessors[(int) $s['subject_id']] ?? null;
            if ($by) {
                $s['teacher_initials'] = $by['initials'];
                $s['teacher_name'] = $by['name'];
                continue;
            }
            $t = $teachers[$deptOf[(int) $s['subject_id']] ?? 0] ?? null;
            $s['teacher_name'] = $t['name'] ?? null;
            if (empty($s['teacher_initials']) && $t) {
                $s['teacher_initials'] = $t['initials'];
            }
        }
        unset($s);
        usort($card['subjects'], fn($a, $b) => strcasecmp((string) $a['subject_name'], (string) $b['subject_name']));

        $card['status'] = $final ? 'final' : 'provisional';
        $card['term']['start_date'] = $term['start_date'];
        $card['term']['end_date'] = $term['end_date'];
        $card['activity'] = self::activity($studentId, $termId, $from, $to);
        $card['platform'] = ['name' => 'Tusome', 'tagline' => 'Online learning platform'];

        // A subject is graded only when every assessment already due in it was done. One missed
        // (an online assessment past its deadline and never handed in, or a paper exam the class
        // was marked on but this learner has no mark for) and the subject is not graded: the card
        // names what was missed, and the overall result counts only the subjects that are graded.
        $missed = self::missedBySubject($studentId, $termId, $from, $to);
        foreach ($card['subjects'] as &$s) {
            $list = $missed[(int) $s['subject_id']] ?? [];
            $s['missed'] = array_column($list, 'title');
            $s['graded'] = ($s['assessed'] ?? false) && !$list;
        }
        unset($s);
        // Only subjects with assessments are on the card: marks, or work set and missed. A subject
        // the learner takes but in which nothing was assessed this term is left off.
        $card['subjects'] = array_values(array_filter($card['subjects'], fn($s) => ($s['assessed'] ?? false) || !empty($s['missed'])));
        // a paper exam the class sat but this learner has no mark for: set, not done
        foreach ($missed as $subjectId => $list) {
            $exams = count(array_filter($list, fn($m) => ($m['kind'] ?? '') === 'Exam'));
            if (!$exams) {
                continue;
            }
            foreach ($card['activity']['subjects'] as &$a) {
                if ((int) $a['subject_id'] === (int) $subjectId) {
                    $a['set'] += $exams;
                }
            }
            unset($a);
            $card['activity']['totals']['set'] += $exams;
        }
        foreach ($missed as $subjectId => $list) {
            foreach ($list as $m) {
                $card['activity']['record'][] = ['subject_id' => $subjectId, 'title' => $m['title'], 'kind' => $m['kind'], 'date' => $m['date'], 'score' => null, 'out_of' => null, 'percentage' => null, 'missed' => true, 'topic' => $m['topic'] ?? null, 'theme' => $m['theme'] ?? null];
            }
        }
        usort($card['activity']['record'], fn($x, $y) => strcmp((string) $x['date'], (string) $y['date']));
        $card['activity']['missed_count'] = array_sum(array_map('count', $missed));
        self::overall($card);

        // Progress: each subject's average score on this term's marked work against the same
        // subject's average in the term before (any class), the way the Marks report averages it
        $now = self::subjectAverages($card['activity']['record'] ?? []);
        $prevTerm = self::previousTerm($term['start_date']);
        $before = $prevTerm ? self::subjectAveragesInTerm($studentId, $prevTerm) : [];
        $card['previous_term'] = $prevTerm ? $prevTerm['name'] : null;
        foreach ($card['subjects'] as &$s) {
            $sid = (int) $s['subject_id'];
            $s['avg_pct'] = $now[$sid] ?? null;
            $s['prev_avg_pct'] = $before[$sid] ?? null;
        }
        unset($s);

        // Every topic assessed this term in one table: the LOA, AOI and EOC work topic by topic, each
        // with its descriptor sentence (the rows of the LOA, AOI and EOC reports), by subject, then
        // LOA / AOI / EOC, then topic
        $topics = [];
        $service = new CompetencyReportService();
        foreach (['LOA', 'AOI', 'EOC'] as $order => $category) {
            try {
                foreach ($service->detailRowsWithDescriptors($studentId, $termId, $category, (string) $card['student']['first_name']) as $r) {
                    $topics[] = [
                        'subject_id' => $r['subject_id'],
                        'subject_name' => $r['subject_name'],
                        'category' => $category,
                        'topic_name' => $r['topic_name'],
                        'descriptor_text' => $r['descriptor_text'],
                        'percentage' => $r['percentage'],
                        'status' => $r['status'],
                        '_order' => $order,
                    ];
                }
            } catch (\Throwable $e) {
                // that kind of work just doesn't show
            }
        }
        usort($topics, fn($a, $b) => strcasecmp((string) $a['subject_name'], (string) $b['subject_name'])
            ?: $a['_order'] <=> $b['_order']
            ?: strcasecmp((string) $a['topic_name'], (string) $b['topic_name']));
        $card['topic_descriptors'] = array_map(function ($t) {
            unset($t['_order']);
            return $t;
        }, $topics);

        // Comments written from the results wherever the card has none of its own yet (a
        // provisional card, or a made one whose AI comment failed); a saved comment always wins
        $auto = ReportComments::forCard($card);
        $card['class_teacher_comment_auto'] = trim((string) ($card['class_teacher_comment'] ?? '')) === '';
        $card['head_teacher_comment_auto'] = trim((string) ($card['head_teacher_comment'] ?? '')) === '';
        if ($card['class_teacher_comment_auto']) {
            $card['class_teacher_comment'] = $auto['class_teacher'];
        }
        if ($card['head_teacher_comment_auto']) {
            $card['head_teacher_comment'] = $auto['head_teacher'];
        }

        return $card;
    }

    /**
     * Assessments the learner should have done by now and didn't, by subject: online work in the
     * term whose deadline has passed with nothing handed in (the same learners as the Assessments
     * page), and paper exams set to count where the class has marks but this learner has none.
     *
     * @return array<int, array<int, array{title: string, kind: string, date: string}>>
     */
    private static function missedBySubject(int $studentId, int $termId, string $from, string $to): array
    {
        $db = self::db();
        $out = [];
        $deadline = "COALESCE(a.deadline_at, IF(TIME(a.due_date) = '00:00:00', a.due_date + INTERVAL 1 DAY, a.due_date))";
        $stmt = $db->prepare(
            "SELECT a.subject_id, a.title, a.assessment_category, DATE(COALESCE(a.deadline_at, a.due_date)) AS day, " . self::TOPIC_COLUMNS . "
             FROM assignments a INNER JOIN subjects s ON s.id = a.subject_id
             WHERE a.deleted_at IS NULL AND a.status = 'published'
               AND " . self::termClause($termId, '?', '?') . "
               AND {$deadline} IS NOT NULL AND {$deadline} <= NOW()
               AND NOT EXISTS (SELECT 1 FROM assignment_submissions sb WHERE sb.assignment_id = a.id AND sb.student_id = ?
                               AND sb.deleted_at IS NULL AND sb.status <> 'in_progress')
               AND " . AssignmentAccess::clause() . "
             ORDER BY day"
        );
        $stmt->execute([$from, $to, $studentId, $studentId, $studentId]);
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['subject_id']][] = ['title' => $r['title'], 'kind' => $r['assessment_category'] ?: 'Online', 'date' => (string) $r['day'], 'topic' => $r['topic_names'] ?: ($r['enote_topic'] ?: null), 'theme' => $r['theme_names'] ?: null];
        }

        $stmt = $db->prepare(
            "SELECT pa.subject_id, pa.title, pa.exam_date, pct.topic AS topic_name, pct.theme_branch AS theme_name
             FROM physical_assessments pa
             INNER JOIN students st ON st.id = ? AND st.class_id = pa.class_id
             LEFT JOIN enote_curriculum_topics pct ON pct.id = pa.curriculum_topic_id AND pct.deleted_at IS NULL
             WHERE pa.term_id = ? AND pa.include_on_report = 1 AND pa.deleted_at IS NULL AND pa.exam_date <= CURDATE()
               AND EXISTS (SELECT 1 FROM physical_assessment_scores x WHERE x.physical_assessment_id = pa.id AND x.score IS NOT NULL)
               AND NOT EXISTS (SELECT 1 FROM physical_assessment_scores y WHERE y.physical_assessment_id = pa.id AND y.student_id = st.id AND y.score IS NOT NULL)"
        );
        try {
            $stmt->execute([$studentId, $termId]);
            foreach ($stmt->fetchAll() as $r) {
                $out[(int) $r['subject_id']][] = ['title' => $r['title'], 'kind' => 'Exam', 'date' => (string) $r['exam_date'], 'topic' => $r['topic_name'] ?: null, 'theme' => $r['theme_name'] ?: null];
            }
        } catch (\PDOException $e) {
            // no paper exams table here
        }
        return $out;
    }

    /**
     * SQL for "assessment a belongs to this term": the term the teacher chose for it (assignments.term_id),
     * and only for work with no term, its due date (else publish / create date) inside the term's dates.
     * Teachers often set term work after the term's end date or with a due date in the next year, so the
     * dates alone lost it (the LOA / AOI / EOC reports already go by term_id). $from / $to are the SQL
     * placeholders (or expressions) for the term's start and end.
     */
    public static function termClause(int $termId, string $from = '?', string $to = '?', string $a = 'a'): string
    {
        return "({$a}.term_id = {$termId} OR ({$a}.term_id IS NULL AND COALESCE({$a}.due_date, {$a}.published_at, {$a}.created_at) BETWEEN {$from} AND {$to}))";
    }

    /** The overall result from the graded subjects only (a subject with missed work doesn't count) */
    /** @param array<int, array<string, mixed>> $record @return array<int, float> subject id => average % of the marks done */
    private static function subjectAverages(array $record): array
    {
        $sum = [];
        foreach ($record as $r) {
            if (!empty($r['missed']) || $r['percentage'] === null) {
                continue;
            }
            $sum[(int) $r['subject_id']][] = (float) $r['percentage'];
        }
        return array_map(fn($v) => round(array_sum($v) / count($v), 1), $sum);
    }

    /** The term that started last before $startDate, or null. @return array{id: int, name: string, start_date: string, end_date: string}|null */
    private static function previousTerm(string $startDate): ?array
    {
        $stmt = self::db()->prepare('SELECT id, name, start_date, end_date FROM terms WHERE deleted_at IS NULL AND start_date < ? ORDER BY start_date DESC LIMIT 1');
        $stmt->execute([$startDate]);
        $t = $stmt->fetch();
        return $t ? ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'start_date' => (string) $t['start_date'], 'end_date' => (string) $t['end_date']] : null;
    }

    /**
     * The learner's average score for a term: the mean of their subject averages on the term's marked
     * work (the Progress figures of the card), or null with nothing marked. The dashboard's
     * congratulations is pitched by it.
     */
    public static function termAveragePct(int $studentId, int $termId): ?float
    {
        $stmt = self::db()->prepare('SELECT id, name, start_date, end_date FROM terms WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$termId]);
        $t = $stmt->fetch();
        if (!$t) {
            return null;
        }
        $avgs = self::subjectAveragesInTerm($studentId, ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'start_date' => (string) $t['start_date'], 'end_date' => (string) $t['end_date']]);
        return $avgs ? round(array_sum($avgs) / count($avgs), 1) : null;
    }

    /** A term's marked work by subject (online returned + exam marks), as in activity()'s record. @return array<int, float> */
    private static function subjectAveragesInTerm(int $studentId, array $term): array
    {
        $db = self::db();
        $stmt = $db->prepare(
            "SELECT a.subject_id, sb.percentage
             FROM assignment_submissions sb
             INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL AND a.status = 'published' AND a.subject_id IS NOT NULL
             WHERE sb.student_id = ? AND sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.percentage IS NOT NULL
               AND " . self::termClause((int) $term['id'], '?', '?') . ""
        );
        $stmt->execute([$studentId, $term['start_date'] . ' 00:00:00', $term['end_date'] . ' 23:59:59']);
        $rows = array_map(fn($r) => ['subject_id' => $r['subject_id'], 'percentage' => (int) round((float) $r['percentage'])], $stmt->fetchAll());
        try {
            $stmt = $db->prepare(
                "SELECT pa.subject_id, pa.max_score, pas.score
                 FROM physical_assessment_scores pas
                 INNER JOIN physical_assessments pa ON pa.id = pas.physical_assessment_id AND pa.deleted_at IS NULL
                 WHERE pas.student_id = ? AND pa.term_id = ? AND pas.score IS NOT NULL AND pa.subject_id IS NOT NULL"
            );
            $stmt->execute([$studentId, $term['id']]);
            foreach ($stmt->fetchAll() as $r) {
                $max = (float) $r['max_score'];
                $rows[] = ['subject_id' => $r['subject_id'], 'percentage' => (int) round($max > 0 ? ((float) $r['score'] / $max) * 100 : 0)];
            }
        } catch (\PDOException $e) {
            // no exams table here
        }
        return self::subjectAverages($rows);
    }

    private static function overall(array &$card): void
    {
        $maxWeight = (int) $card['max_weight'];
        $graded = array_values(array_filter($card['subjects'], fn($s) => !empty($s['graded']) && $s['grade'] !== null));
        if (!$graded) {
            $card['overall_avg_weight'] = 0.0;
            $card['performance_level'] = null;
            $card['total_points'] = 0;
            $card['result_category'] = null;
            $card['graded_subjects'] = 0;
            return;
        }
        $overall = round(array_sum(array_map(fn($s) => (float) $s['avg_weight'], $graded)) / count($graded), 1);
        $card['overall_avg_weight'] = $overall;
        $card['performance_level'] = ReportCardGradingService::weightToPerformanceLevel($overall, $maxWeight);
        $card['total_points'] = array_sum(array_map(fn($s) => ReportCardGradingService::gradeToPrinciplePoints((string) $s['grade'], $maxWeight), $graded));
        $card['result_category'] = ReportCardGradingService::resultCategory($overall, $maxWeight);
        $card['graded_subjects'] = count($graded);
    }

    /** The parts of a card that don't depend on marks - for a learner the school hasn't made one for */
    private static function skeleton(int $studentId, int $termId): array
    {
        $db = self::db();
        $stmt = $db->prepare(
            "SELECT s.id, s.first_name, s.last_name, s.admission_number, s.profile_photo, s.gender, s.lin,
                    c.name AS class_name, c.stream_name, c.level AS class_level
             FROM students s LEFT JOIN classes c ON c.id = s.class_id
             WHERE s.id = ? AND s.deleted_at IS NULL"
        );
        $stmt->execute([$studentId]);
        $st = $stmt->fetch();
        if (!$st) {
            throw new RuntimeException('Student not found.');
        }

        $stmt = $db->prepare(
            "SELECT t.id, t.name, t.start_date, t.end_date, ay.name AS academic_year
             FROM terms t LEFT JOIN academic_years ay ON ay.id = t.academic_year_id WHERE t.id = ?"
        );
        $stmt->execute([$termId]);
        $term = $stmt->fetch();

        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM student_logins WHERE student_id = ? AND logged_in_at >= ? AND logged_in_at < DATE_ADD(?, INTERVAL 1 DAY)'
        );
        $stmt->execute([$studentId, $term['start_date'], $term['end_date']]);
        $logins = (int) $stmt->fetchColumn();

        $school = $db->query('SELECT * FROM school_settings WHERE id = 1')->fetch() ?: null;
        $maxAwards = $school ? max(1, (int) $school['max_awards_on_report_card']) : 2;
        $service = new ReportCardService();
        $awards = $service->topAwardsForReport((new RewardService())->listAwardsForStudent($studentId, true, $termId), $maxAwards);

        return [
            'id' => 0,
            'student' => [
                'id' => (int) $st['id'],
                'first_name' => $st['first_name'],
                'last_name' => $st['last_name'],
                'admission_number' => $st['admission_number'],
                'profile_photo' => $st['profile_photo'],
                'gender' => $st['gender'],
                'lin' => $st['lin'],
            ],
            'term' => ['id' => (int) $term['id'], 'name' => $term['name'], 'academic_year' => $term['academic_year']],
            'class_name' => $st['class_name'],
            'stream_name' => $st['stream_name'],
            'class_level' => $st['class_level'],
            'max_weight' => ReportCardGradingService::maxWeightForClassLevel($st['class_level']),
            'total_points' => 0,
            'overall_avg_weight' => 0.0,
            'performance_level' => null,
            'result_category' => null,
            'class_teacher_comment' => null,
            'head_teacher_comment' => null,
            'generated_at' => null,
            'login_count' => $logins,
            'school' => $school,
            'subjects' => [],
            'awards' => $awards,
            'virtual_lab' => (new VirtualLabService())->listResultsForStudent($studentId, $termId),
        ];
    }

    /**
     * Grades worked out now from released marks only (returned online work due in the term, and
     * paper exams set to count) - the same weights and grade bands as a made card, without the AI
     * remarks. Nothing is saved.
     */
    private static function gradeLive(array &$card, int $studentId, int $termId, string $from, string $to, int $maxWeight): void
    {
        $db = self::db();
        $stmt = $db->prepare(
            "SELECT a.subject_id, a.title, a.total_marks, sb.total_score, sb.percentage
             FROM assignment_submissions sb
             INNER JOIN assignments a ON a.id = sb.assignment_id
             WHERE sb.student_id = ? AND sb.status = 'returned' AND sb.deleted_at IS NULL AND sb.percentage IS NOT NULL
               AND a.status = 'published' AND a.subject_id IS NOT NULL AND a.deleted_at IS NULL
               AND " . self::termClause($termId, '?', '?') . "
             ORDER BY a.subject_id, COALESCE(a.due_date, a.published_at)"
        );
        $stmt->execute([$studentId, $from, $to]);
        $items = [];
        foreach ($stmt->fetchAll() as $r) {
            $items[(int) $r['subject_id']][] = ['label' => $r['title'], 'got' => (float) $r['total_score'], 'out_of' => (float) $r['total_marks'], 'pct' => (float) $r['percentage'], 'source' => 'assignment'];
        }

        $stmt = $db->prepare(
            "SELECT pa.subject_id, pa.title, pa.max_score, pas.score
             FROM physical_assessment_scores pas
             INNER JOIN physical_assessments pa ON pa.id = pas.physical_assessment_id
             WHERE pas.student_id = ? AND pa.term_id = ? AND pa.include_on_report = 1 AND pa.deleted_at IS NULL AND pas.score IS NOT NULL
             ORDER BY pa.subject_id, pa.exam_date"
        );
        $stmt->execute([$studentId, $termId]);
        foreach ($stmt->fetchAll() as $r) {
            $max = (float) $r['max_score'];
            $items[(int) $r['subject_id']][] = ['label' => $r['title'], 'got' => (float) $r['score'], 'out_of' => $max, 'pct' => $max > 0 ? round(((float) $r['score'] / $max) * 100, 2) : 0.0, 'source' => 'physical'];
        }
        if (!$items) {
            return;
        }

        $names = [];
        $in = implode(',', array_fill(0, count($items), '?'));
        $stmt = $db->prepare("SELECT id, name, code FROM subjects WHERE id IN ({$in})");
        $stmt->execute(array_keys($items));
        foreach ($stmt->fetchAll() as $r) {
            $names[(int) $r['id']] = $r;
        }

        $subjects = [];
        foreach ($items as $subjectId => $list) {
            $weights = [];
            $constructs = [];
            foreach ($list as $it) {
                $w = ReportCardGradingService::percentageToWeight($it['pct'], $maxWeight);
                $weights[] = $w;
                $constructs[] = ['label' => $it['label'], 'score_obtained' => $it['got'], 'score_total' => $it['out_of'], 'weight' => $w, 'source_type' => $it['source']];
            }
            $avg = ReportCardGradingService::averageWeight($weights);
            $subjects[] = [
                'subject_id' => $subjectId,
                'subject_name' => $names[$subjectId]['name'] ?? 'Subject',
                'subject_code' => $names[$subjectId]['code'] ?? null,
                'avg_weight' => $avg,
                'grade' => ReportCardGradingService::weightToGrade($avg, $maxWeight),
                'descriptor_text' => null,
                'teacher_initials' => null,
                'assignments_included_count' => count($list),
                'assignments_total_count' => count($list),
                'constructs' => $constructs,
                'competencies' => [],
            ];
        }

        $avgs = array_map(fn($s) => (float) $s['avg_weight'], $subjects);
        $overall = round(array_sum($avgs) / count($avgs), 1);
        $card['subjects'] = $subjects;
        $card['overall_avg_weight'] = $overall;
        $card['performance_level'] = ReportCardGradingService::weightToPerformanceLevel($overall, $maxWeight);
        $card['total_points'] = array_sum(array_map(fn($s) => ReportCardGradingService::gradeToPrinciplePoints($s['grade'], $maxWeight), $subjects));
        $card['result_category'] = ReportCardGradingService::resultCategory($overall, $maxWeight);
    }

    /**
     * The teachers (and HODs) whose assessments the learner was marked on in each subject this term
     * - online work returned to them, paper exams with their mark - most assessments first, at most
     * two: ['initials' => 'N.R / A.B', 'name' => 'Namara Rauben, Akello Brenda']
     *
     * @return array<int, array{initials: string, name: string}>
     */
    private static function assessorsBySubject(int $studentId, int $termId, string $from, string $to): array
    {
        $db = self::db();
        $people = []; // subject => key => [first, last, count]
        $add = function (array $r) use (&$people) {
            $key = $r['who'];
            $sid = (int) $r['subject_id'];
            $people[$sid][$key] ??= ['first' => (string) $r['first_name'], 'last' => (string) $r['last_name'], 'n' => 0];
            $people[$sid][$key]['n'] += (int) $r['n'];
        };

        $stmt = $db->prepare(
            "SELECT a.subject_id, CONCAT('t', t.id) AS who, t.first_name, t.last_name, COUNT(*) AS n
             FROM assignment_submissions sb
             INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL AND a.status = 'published' AND a.subject_id IS NOT NULL
             INNER JOIN teachers t ON t.id = a.teacher_id
             WHERE sb.student_id = ? AND sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.percentage IS NOT NULL
               AND " . self::termClause($termId, '?', '?') . "
             GROUP BY a.subject_id, t.id, t.first_name, t.last_name"
        );
        $stmt->execute([$studentId, $from, $to]);
        foreach ($stmt->fetchAll() as $r) {
            $add($r);
        }

        try {
            $stmt = $db->prepare(
                "SELECT pa.subject_id, CONCAT(LEFT(pa.created_by_role, 1), pa.created_by) AS who,
                        COALESCE(t.first_name, h.first_name) AS first_name, COALESCE(t.last_name, h.last_name) AS last_name, COUNT(*) AS n
                 FROM physical_assessment_scores pas
                 INNER JOIN physical_assessments pa ON pa.id = pas.physical_assessment_id AND pa.deleted_at IS NULL
                 LEFT JOIN teachers t ON pa.created_by_role = 'teacher' AND t.id = pa.created_by
                 LEFT JOIN hods h ON pa.created_by_role = 'hod' AND h.id = pa.created_by
                 WHERE pas.student_id = ? AND pa.term_id = ? AND pas.score IS NOT NULL AND pa.subject_id IS NOT NULL
                   AND (t.id IS NOT NULL OR h.id IS NOT NULL)
                 GROUP BY pa.subject_id, who, first_name, last_name"
            );
            $stmt->execute([$studentId, $termId]);
            foreach ($stmt->fetchAll() as $r) {
                $add($r);
            }
        } catch (\PDOException $e) {
            // no paper exams table here
        }

        $out = [];
        foreach ($people as $sid => $list) {
            usort($list, fn($x, $y) => $y['n'] <=> $x['n']);
            $list = array_slice($list, 0, 2);
            $out[$sid] = [
                'initials' => implode(' / ', array_map(fn($p) => strtoupper(mb_substr(trim($p['first']), 0, 1) . '.' . mb_substr(trim($p['last']), 0, 1)), $list)),
                'name' => implode(', ', array_map(fn($p) => ucwords(strtolower(trim("{$p['first']} {$p['last']}"))), $list)),
            ];
        }
        return $out;
    }

    /** Subjects in the departments the learner was enrolled in at some point in the term */
    private static function subjectsTaken(int $studentId, string $start, string $end): array
    {
        $stmt = self::db()->prepare(
            "SELECT DISTINCT sub.id, sub.name, sub.code, sub.department_id
             FROM student_department_enrollments sde
             INNER JOIN subjects sub ON sub.department_id = sde.department_id AND sub.deleted_at IS NULL
             WHERE sde.student_id = ? AND sde.deleted_at IS NULL AND sde.status <> 'withdrawn'
               AND sde.start_date <= ? AND (sde.end_date IS NULL OR sde.end_date >= ?)"
        );
        $stmt->execute([$studentId, $end, $start]);
        return $stmt->fetchAll();
    }

    /** @return array<int, array{name: string, initials: string}> the learner's teacher, by department */
    private static function teachersByDepartment(int $studentId): array
    {
        $stmt = self::db()->prepare(
            "SELECT ste.department_id, t.first_name, t.last_name
             FROM student_teacher_enrollments ste INNER JOIN teachers t ON t.id = ste.teacher_id AND t.deleted_at IS NULL
             WHERE ste.student_id = ? AND ste.status = 'active'
             ORDER BY ste.enrolled_at DESC"
        );
        $stmt->execute([$studentId]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $dept = (int) $r['department_id'];
            if (isset($out[$dept])) {
                continue;
            }
            $first = trim((string) $r['first_name']);
            $last = trim((string) $r['last_name']);
            $out[$dept] = [
                'name' => ucwords(strtolower(trim("{$first} {$last}"))),
                'initials' => strtoupper(mb_substr($first, 0, 1) . '.' . mb_substr($last, 0, 1)),
            ];
        }
        return $out;
    }

    /** @return array<int, int> subject id => department id */
    private static function departmentsOf(array $subjectIds): array
    {
        if (!$subjectIds) {
            return [];
        }
        $in = implode(',', array_fill(0, count($subjectIds), '?'));
        $stmt = self::db()->prepare("SELECT id, department_id FROM subjects WHERE id IN ({$in})");
        $stmt->execute(array_values($subjectIds));
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['id']] = (int) $r['department_id'];
        }
        return $out;
    }

    /**
     * The term on Tusome: per subject, work set (already due, or handed in) and handed in, on time,
     * eNote topics read and finished, live classes attended; and overall days active, sign-ins,
     * revision days and, where the school records it, days present at school.
     */
    private static function activity(int $studentId, int $termId, string $from, string $to): array
    {
        $db = self::db();
        $bySubject = [];
        $row = function (int $id) use (&$bySubject) {
            $bySubject[$id] ??= ['subject_id' => $id, 'set' => 0, 'handed_in' => 0, 'on_time' => 0, 'returned' => 0, 'average' => null, 'topics_read' => 0, 'topics_finished' => 0, 'reading_minutes' => 0, 'live_attended' => 0,
            'passed' => 0, 'failed' => 0, 'loa' => null, 'aoi' => null, 'eoc' => null, 'notes_topics' => 0, 'notes_percent' => null,
            'books_read' => 0, 'labs_ict' => 0, 'labs_science' => 0, 'books_available' => 0, 'live_held' => 0, 'books_percent' => null,
            'set_loa' => 0, 'set_aoi' => 0, 'set_eoc' => 0, 'done_loa' => 0, 'done_aoi' => 0, 'done_eoc' => 0];
        };

        // Work set for the learner in the term, the same rule as their Assessments page
        $deadline = "COALESCE(a.deadline_at, IF(TIME(a.due_date) = '00:00:00', a.due_date + INTERVAL 1 DAY, a.due_date))";
        $stmt = $db->prepare(
            "SELECT a.subject_id,
                    COUNT(*) AS set_count,
                    SUM(sb.assignment_id IS NOT NULL) AS handed_in,
                    SUM(sb.assignment_id IS NOT NULL AND ({$deadline} IS NULL OR sb.first_at <= {$deadline})) AS on_time,
                    SUM(sb.returned = 1) AS returned,
                    AVG(CASE WHEN sb.returned = 1 THEN sb.pct END) AS average,
                    SUM(a.assessment_category = 'LOA') AS set_loa, SUM(a.assessment_category = 'LOA' AND sb.assignment_id IS NOT NULL) AS done_loa,
                    SUM(a.assessment_category = 'AOI') AS set_aoi, SUM(a.assessment_category = 'AOI' AND sb.assignment_id IS NOT NULL) AS done_aoi,
                    SUM(a.assessment_category = 'EOC') AS set_eoc, SUM(a.assessment_category = 'EOC' AND sb.assignment_id IS NOT NULL) AS done_eoc
             FROM assignments a
             INNER JOIN subjects s ON s.id = a.subject_id
             LEFT JOIN (
                 SELECT assignment_id, MIN(submitted_at) AS first_at, MAX(status = 'returned') AS returned,
                        MAX(CASE WHEN status = 'returned' THEN percentage END) AS pct
                 FROM assignment_submissions
                 WHERE student_id = ? AND deleted_at IS NULL AND status <> 'in_progress'
                 GROUP BY assignment_id
             ) sb ON sb.assignment_id = a.id
             WHERE a.deleted_at IS NULL AND a.status = 'published'
               AND " . self::termClause($termId, '?', '?') . "
               AND (sb.assignment_id IS NOT NULL OR {$deadline} IS NULL OR {$deadline} <= NOW())
               AND " . AssignmentAccess::clause() . "
             GROUP BY a.subject_id"
        );
        $stmt->execute([$studentId, $from, $to, $studentId, $studentId]);
        foreach ($stmt->fetchAll() as $r) {
            $id = (int) $r['subject_id'];
            $row($id);
            $bySubject[$id]['set'] = (int) $r['set_count'];
            $bySubject[$id]['handed_in'] = (int) $r['handed_in'];
            $bySubject[$id]['on_time'] = (int) $r['on_time'];
            $bySubject[$id]['returned'] = (int) $r['returned'];
            $bySubject[$id]['average'] = $r['average'] !== null ? (int) round((float) $r['average']) : null;
            // LOA / AOI / EOC set for the learner's class (due, or done) and done: the report card
            // shows a type only where teachers set it, and "Missed" where it was set but not done
            foreach (['loa', 'aoi', 'eoc'] as $k) {
                $bySubject[$id]["set_{$k}"] = (int) $r["set_{$k}"];
                $bySubject[$id]["done_{$k}"] = (int) $r["done_{$k}"];
            }
        }

        // eNote topics opened in the term; finished = reached the last page (eNotes measure reading
        // by the farthest page reached - enote_progress.pages_completed - not by being opened)
        $stmt = $db->prepare(
            "SELECT t.subject_id, COUNT(*) AS topics, SUM(ep.pages_completed >= GREATEST(1, (SELECT COUNT(*) FROM enote_pages pg WHERE pg.topic_id = t.id AND pg.is_active = 1 AND pg.deleted_at IS NULL))) AS finished,
                    COALESCE(SUM(ep.time_spent_minutes), 0) AS minutes
             FROM enote_progress ep INNER JOIN enote_topics t ON t.id = ep.topic_id
             WHERE ep.student_id = ? AND ep.last_read_at BETWEEN ? AND ? AND t.subject_id IS NOT NULL
             GROUP BY t.subject_id"
        );
        $stmt->execute([$studentId, $from, $to]);
        foreach ($stmt->fetchAll() as $r) {
            $id = (int) $r['subject_id'];
            $row($id);
            $bySubject[$id]['topics_read'] = (int) $r['topics'];
            $bySubject[$id]['topics_finished'] = (int) $r['finished'];
            $bySubject[$id]['reading_minutes'] = (int) $r['minutes'];
        }

        // Live classes joined in the term
        $stmt = $db->prepare(
            "SELECT lc.subject_id, COUNT(DISTINCT lc.id) AS attended
             FROM live_class_attendance lca INNER JOIN live_classes lc ON lc.id = lca.live_class_id
             WHERE lca.student_id = ? AND COALESCE(lca.join_time, lca.created_at) BETWEEN ? AND ? AND lc.subject_id IS NOT NULL
             GROUP BY lc.subject_id"
        );
        $stmt->execute([$studentId, $from, $to]);
        foreach ($stmt->fetchAll() as $r) {
            $id = (int) $r['subject_id'];
            $row($id);
            $bySubject[$id]['live_attended'] = (int) $r['attended'];
        }

        // Marked work (released) in the term: passed / failed, and the LOA / AOI / EOC averages
        $stmt = $db->prepare(
            "SELECT a.id, a.subject_id, a.title, a.assessment_category, sb.percentage, sb.total_score, a.total_marks,
                    COALESCE(a.due_date, a.published_at, a.created_at) AS on_date, " . self::TOPIC_COLUMNS . "
             FROM assignment_submissions sb
             INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL AND a.status = 'published' AND a.subject_id IS NOT NULL
             WHERE sb.student_id = ? AND sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.percentage IS NOT NULL
               AND " . self::termClause($termId, '?', '?') . "
             ORDER BY sb.percentage ASC"
        );
        $stmt->execute([$studentId, $from, $to]);
        $marked = $stmt->fetchAll();
        $cat = [];
        $aoiTasks = [];
        foreach ($marked as $m) {
            $id = (int) $m['subject_id'];
            $row($id);
            $pct = (float) $m['percentage'];
            $bySubject[$id][$pct >= self::PASS_FROM ? 'passed' : 'failed'] = ($bySubject[$id][$pct >= self::PASS_FROM ? 'passed' : 'failed'] ?? 0) + 1;
            if ($m['assessment_category']) {
                $cat[$id][$m['assessment_category']][] = $pct;
            }
            if ($m['assessment_category'] === 'AOI') {
                $aoiTasks[] = ['subject_id' => $id, 'title' => $m['title'], 'percentage' => (int) round($pct)];
            }
        }
        foreach ($bySubject as $id => &$b) {
            $b['passed'] ??= 0;
            $b['failed'] ??= 0;
            foreach (['LOA' => 'loa', 'AOI' => 'aoi', 'EOC' => 'eoc'] as $k => $key) {
                $v = $cat[$id][$k] ?? [];
                $b[$key] = $v ? (int) round(array_sum($v) / count($v)) : null;
            }
        }
        unset($b);

        // Every marked assessment of the term, online and paper, in date order - the full record
        $record = array_map(fn($m) => [
            'subject_id' => (int) $m['subject_id'],
            'title' => $m['title'],
            'kind' => $m['assessment_category'] ?: 'Online',
            'date' => substr((string) $m['on_date'], 0, 10),
            'score' => $m['total_score'] !== null ? (float) $m['total_score'] : null,
            'out_of' => $m['total_marks'] !== null ? (float) $m['total_marks'] : null,
            'percentage' => (int) round((float) $m['percentage']),
            'topic' => $m['topic_names'] ?: ($m['enote_topic'] ?: null),
            'theme' => $m['theme_names'] ?: null,
        ], $marked);
        $stmt = $db->prepare(
            "SELECT pa.subject_id, pa.title, pa.exam_date, pa.max_score, pas.score, pct.topic AS topic_name, pct.theme_branch AS theme_name
             FROM physical_assessment_scores pas
             INNER JOIN physical_assessments pa ON pa.id = pas.physical_assessment_id AND pa.deleted_at IS NULL
             LEFT JOIN enote_curriculum_topics pct ON pct.id = pa.curriculum_topic_id AND pct.deleted_at IS NULL
             WHERE pas.student_id = ? AND pa.term_id = ? AND pas.score IS NOT NULL AND pa.subject_id IS NOT NULL"
        );
        $stmt->execute([$studentId, $termId]);
        foreach ($stmt->fetchAll() as $r) {
            $max = (float) $r['max_score'];
            $pct = $max > 0 ? ((float) $r['score'] / $max) * 100 : 0;
            $id = (int) $r['subject_id'];
            $row($id);
            $bySubject[$id][$pct >= self::PASS_FROM ? 'passed' : 'failed']++;
            // a paper exam is work set and done too, so Done matches Achieved + Not yet
            $bySubject[$id]['set']++;
            $bySubject[$id]['handed_in']++;
            $bySubject[$id]['on_time']++;
            $bySubject[$id]['returned']++;
            $record[] = ['subject_id' => $id, 'title' => $r['title'], 'kind' => 'Exam', 'date' => (string) $r['exam_date'], 'score' => (float) $r['score'], 'out_of' => $max, 'percentage' => (int) round($pct), 'topic' => $r['topic_name'] ?: null, 'theme' => $r['theme_name'] ?: null];
        }
        usort($record, fn($x, $y) => strcmp($x['date'], $y['date']));

        // Learning outcomes the learner's marked work was set on: the average for each, weakest first
        $stmt = $db->prepare(
            "SELECT a.subject_id, elo.id, elo.learning_outcome, AVG(sb.percentage) AS pct, COUNT(DISTINCT a.id) AS tasks
             FROM assignment_learning_outcomes alo
             INNER JOIN enote_learning_outcomes elo ON elo.id = alo.learning_outcome_id
             INNER JOIN assignments a ON a.id = alo.assignment_id AND a.deleted_at IS NULL AND a.status = 'published' AND a.subject_id IS NOT NULL
             INNER JOIN assignment_submissions sb ON sb.assignment_id = a.id AND sb.student_id = ? AND sb.deleted_at IS NULL
                    AND sb.status = 'returned' AND sb.percentage IS NOT NULL
             WHERE " . self::termClause($termId, '?', '?') . "
             GROUP BY a.subject_id, elo.id, elo.learning_outcome
             ORDER BY pct ASC"
        );
        $stmt->execute([$studentId, $from, $to]);
        $outcomes = array_map(fn($r) => [
            'subject_id' => (int) $r['subject_id'],
            'outcome' => trim(strip_tags((string) $r['learning_outcome'])),
            'percentage' => (int) round((float) $r['pct']),
            'tasks' => (int) $r['tasks'],
            'achieved' => (float) $r['pct'] >= ClassHealthService::ACHIEVED_FROM,
        ], $stmt->fetchAll());

        // How far through the notes: every eNote topic open to the learner by the end of the term,
        // and how much of each they have read - the farthest page reached out of its pages, as the
        // learner's own eNotes page shows it (an unopened topic counts as 0%)
        $stmt = $db->prepare(
            "SELECT et.subject_id, COUNT(*) AS topics,
                    COALESCE(SUM(LEAST(100, 100 * COALESCE(ep.pages_completed, 0) / GREATEST(1, (SELECT COUNT(*) FROM enote_pages pg WHERE pg.topic_id = et.id AND pg.is_active = 1 AND pg.deleted_at IS NULL)))), 0) AS pct_sum
             FROM enote_topics et
             LEFT JOIN enote_progress ep ON ep.topic_id = et.id AND ep.student_id = :student_id_p
             WHERE et.subject_id IS NOT NULL AND et.published_at <= :term_end AND " . \eSpace\App\Controllers\Student\ENoteController::visibilityClause() . "
             GROUP BY et.subject_id"
        );
        $stmt->execute(['student_id_p' => $studentId, 'term_end' => $to, 'student_id' => $studentId, 'student_id_te' => $studentId]);
        $notesTopics = 0;
        $notesPctSum = 0.0;
        foreach ($stmt->fetchAll() as $r) {
            $id = (int) $r['subject_id'];
            $row($id);
            $bySubject[$id]['notes_topics'] = (int) $r['topics'];
            $bySubject[$id]['notes_percent'] = (int) round(((float) $r['pct_sum']) / max(1, (int) $r['topics']));
            $notesTopics += (int) $r['topics'];
            $notesPctSum += (float) $r['pct_sum'];
        }

        $booksPctSum = 0.0;
        $booksAvailable = 0;
        // What the teachers put on Tusome for the learner, by subject: library books they can read
        // (published by the end of the term) and live classes set for them in the term - with the
        // eNote topics above, a subject with none of these is left out of the On Tusome table
        try {
            $stmt = $db->prepare(
                "SELECT lb.subject_id, COUNT(*) AS n,
                        COALESCE(SUM(LEAST(100, COALESCE((SELECT MAX(lp.percentage_completed) FROM library_progress lp WHERE lp.book_id = lb.id AND lp.student_id = ?), 0))), 0) AS pct_sum
                 FROM library_books lb
                 WHERE lb.subject_id IS NOT NULL AND lb.status = 'published' AND lb.deleted_at IS NULL AND lb.published_at <= ?
                   AND EXISTS (SELECT 1 FROM student_department_enrollments sde
                               WHERE sde.student_id = ? AND sde.department_id = lb.department_id AND sde.deleted_at IS NULL
                                 AND sde.status = 'active' AND lb.published_at <= COALESCE(sde.end_date, NOW()))
                   AND NOT EXISTS (SELECT 1 FROM student_teacher_enrollments ste
                                   WHERE ste.student_id = ? AND ste.teacher_id = lb.uploaded_by AND ste.department_id = lb.department_id AND ste.status = 'withdrawn')
                 GROUP BY lb.subject_id"
            );
            $stmt->execute([$studentId, $to, $studentId, $studentId]);
            foreach ($stmt->fetchAll() as $r) {
                $row((int) $r['subject_id']);
                $bySubject[(int) $r['subject_id']]['books_available'] = (int) $r['n'];
                // how much of the subject's books has been read (an unopened book counts as 0%)
                $bySubject[(int) $r['subject_id']]['books_percent'] = (int) round(((float) $r['pct_sum']) / max(1, (int) $r['n']));
                $booksPctSum += (float) $r['pct_sum'];
                $booksAvailable += (int) $r['n'];
            }
            $stmt = $db->prepare(
                "SELECT lc.subject_id, COUNT(*) AS n FROM live_classes lc
                 WHERE lc.subject_id IS NOT NULL AND lc.deleted_at IS NULL AND COALESCE(lc.scheduled_start, lc.created_at) BETWEEN ? AND ?
                   AND EXISTS (SELECT 1 FROM student_department_enrollments sde LEFT JOIN classes sde_c ON sde_c.id = sde.class_id
                               WHERE sde.student_id = ? AND sde.department_id = lc.department_id AND sde.deleted_at IS NULL AND sde.status = 'active'
                                 AND ((lc.class_id IS NULL AND lc.class_group_name IS NULL) OR sde.class_id = lc.class_id
                                      OR (lc.class_group_name IS NOT NULL AND sde_c.name = lc.class_group_name)))
                   AND NOT EXISTS (SELECT 1 FROM student_teacher_enrollments ste
                                   WHERE ste.student_id = ? AND ste.teacher_id = lc.created_by AND ste.department_id = lc.department_id AND ste.status = 'withdrawn')
                 GROUP BY lc.subject_id"
            );
            $stmt->execute([$from, $to, $studentId, $studentId]);
            foreach ($stmt->fetchAll() as $r) {
                $row((int) $r['subject_id']);
                $bySubject[(int) $r['subject_id']]['live_held'] = (int) $r['n'];
            }
        } catch (\PDOException $e) {
            // leave them at 0
        }

        // Library books read in the term (opened in the reader), by the book's subject; the total
        // also counts books with no subject
        $booksTotal = 0;
        try {
            $stmt = $db->prepare(
                "SELECT b.subject_id, COUNT(DISTINCT lp.book_id) AS n
                 FROM library_progress lp INNER JOIN library_books b ON b.id = lp.book_id
                 WHERE lp.student_id = ? AND COALESCE(lp.last_read_at, lp.updated_at) BETWEEN ? AND ?
                 GROUP BY b.subject_id"
            );
            $stmt->execute([$studentId, $from, $to]);
            foreach ($stmt->fetchAll() as $r) {
                $booksTotal += (int) $r['n'];
                if ($r['subject_id'] !== null) {
                    $row((int) $r['subject_id']);
                    $bySubject[(int) $r['subject_id']]['books_read'] = (int) $r['n'];
                }
            }
        } catch (\PDOException $e) {
            $booksTotal = 0;
        }

        // Science labs: the Virtual Lab experiments attempted in the term, by subject
        $scienceLabs = 0;
        try {
            $stmt = $db->prepare(
                "SELECT COALESCE(vla.subject_id, e.subject_id) AS subject_id, COUNT(DISTINCT vla.experiment_id) AS n
                 FROM virtual_lab_attempts at
                 INNER JOIN virtual_lab_assignments vla ON vla.id = at.assignment_id
                 INNER JOIN virtual_lab_experiments e ON e.id = vla.experiment_id
                 WHERE at.student_id = ? AND COALESCE(at.started_at, at.created_at) BETWEEN ? AND ?
                 GROUP BY COALESCE(vla.subject_id, e.subject_id)"
            );
            $stmt->execute([$studentId, $from, $to]);
            foreach ($stmt->fetchAll() as $r) {
                $scienceLabs += (int) $r['n'];
                if ($r['subject_id'] !== null) {
                    $row((int) $r['subject_id']);
                    $bySubject[(int) $r['subject_id']]['labs_science'] = (int) $r['n'];
                }
            }
        } catch (\PDOException $e) {
            $scienceLabs = 0;
        }

        // ICT labs: the ICT Lab practicals attempted in the term (they carry no subject: they go
        // on the ICT row)
        $ictLabs = 0;
        try {
            $stmt = $db->prepare('SELECT COUNT(DISTINCT activity_key) FROM ict_lab_attempts WHERE student_id = ? AND completed_at BETWEEN ? AND ?');
            $stmt->execute([$studentId, $from, $to]);
            $ictLabs = (int) $stmt->fetchColumn();
            if ($ictLabs) {
                $ids = $db->query("SELECT id FROM subjects WHERE UPPER(TRIM(name)) = 'ICT' OR UPPER(TRIM(code)) = 'ICT' OR name LIKE '%computer%'")->fetchAll(\PDO::FETCH_COLUMN);
                foreach ($ids as $ictId) {
                    $row((int) $ictId);
                    $bySubject[(int) $ictId]['labs_ict'] = $ictLabs;
                }
            }
        } catch (\PDOException $e) {
            $ictLabs = 0;
        }

        $stmt = $db->prepare('SELECT COUNT(DISTINCT DATE(logged_in_at)) FROM student_logins WHERE student_id = ? AND logged_in_at BETWEEN ? AND ?');
        $stmt->execute([$studentId, $from, $to]);
        $daysActive = (int) $stmt->fetchColumn();

        $stmt = $db->prepare('SELECT COUNT(*) FROM revision_days WHERE student_id = ? AND day BETWEEN ? AND ?');
        $stmt->execute([$studentId, substr($from, 0, 10), substr($to, 0, 10)]);
        $revisionDays = (int) $stmt->fetchColumn();

        $attendance = null;
        try {
            $stmt = $db->prepare('SELECT days_present, days_absent FROM student_attendance WHERE student_id = ? AND term_id = ? LIMIT 1');
            $stmt->execute([$studentId, $termId]);
            if ($a = $stmt->fetch()) {
                $attendance = ['present' => (int) $a['days_present'], 'absent' => (int) $a['days_absent']];
            }
        } catch (\PDOException $e) {
            $attendance = null;
        }

        $sum = fn(string $k) => array_sum(array_column($bySubject, $k));
        return [
            'subjects' => array_values($bySubject),
            'totals' => [
                'set' => $sum('set'),
                'handed_in' => $sum('handed_in'),
                'on_time' => $sum('on_time'),
                'returned' => $sum('returned'),
                'topics_read' => $sum('topics_read'),
                'topics_finished' => $sum('topics_finished'),
                'reading_minutes' => $sum('reading_minutes'),
                'live_attended' => $sum('live_attended'),
                'passed' => $sum('passed'),
                'failed' => $sum('failed'),
                'notes_topics' => $notesTopics,
                'books_read' => $booksTotal,
                'labs_ict' => $ictLabs,
                'labs_science' => $scienceLabs,
            ],
            'notes_percent' => $notesTopics ? (int) round($notesPctSum / $notesTopics) : null,
            'books_percent' => $booksAvailable ? (int) round($booksPctSum / $booksAvailable) : null,
            'pass_from' => (int) self::PASS_FROM,
            'outcomes' => $outcomes,
            'aoi_tasks' => $aoiTasks,
            'record' => $record,
            'days_active' => $daysActive,
            'revision_days' => $revisionDays,
            'attendance' => $attendance,
        ];
    }
}
