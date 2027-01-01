<?php

declare(strict_types=1);

namespace eSpace\App\Services;

/**
 * What a student may be asked again outside an assessment, shared by the Daily 5, the mistakes book
 * and the class challenge so they never disagree. Two kinds of card, each known by a key:
 *   a12 - a choice question of one of their own assessments, once its answers may be shown: it was
 *         returned with no try left, or its deadline has passed - and never while they have a redo
 *   p7  - a practice question written by a student or teacher of their class level and approved
 * Cards follow Leitner boxes: a right answer comes back later and later, a wrong one tomorrow.
 */
class PracticeService
{
    /** box => days until it comes back */
    public const INTERVALS = [1 => 1, 2 => 2, 3 => 4, 4 => 7, 5 => 14];
    /** from this box a mistake counts as fixed (right twice in a row since) */
    public const FIXED_FROM = 3;

    public static function in(array $v): string
    {
        return implode(',', array_fill(0, count($v), '?'));
    }

    /** Days are the school's, so nothing rolls over at 3 a.m. */
    public static function day(string $when = 'today'): \DateTime
    {
        return new \DateTime($when, new \DateTimeZone('Africa/Kampala'));
    }

    /** @return array{0: string, 1: int}|null source and id of a card key */
    public static function parse(string $key): ?array
    {
        return preg_match('/^([apq])([1-9]\d{0,9})$/', $key, $m) ? [['a' => 'assessment', 'p' => 'practice', 'q' => 'paper'][$m[1]], (int) $m[2]] : null;
    }

    public static function key(string $source, int $id): string
    {
        return ['assessment' => 'a', 'practice' => 'p', 'paper' => 'q'][$source] . $id;
    }

    /**
     * @return array<string, array{subject_id: int, pct: ?float}> key => its subject, and how the
     *         student did on the assessment it came from
     */
    public static function pool($db, int $studentId, ?string $only = null): array
    {
        $one = null;
        if ($only !== null && !($one = self::parse($only))) {
            return [];
        }
        $out = [];
        if (!$one || $one[0] === 'assessment') {
            $types = "'" . implode("','", LiveQuizService::CHOICE_TYPES) . "'";
            $stmt = $db->prepare(
                "SELECT q.id, a.subject_id, MAX(sb.percentage) AS percentage
                 FROM assignment_questions q
                 INNER JOIN assignments a ON a.id = q.assignment_id AND a.deleted_at IS NULL AND a.status = 'published'
                 INNER JOIN subjects s ON s.id = a.subject_id
                 LEFT JOIN assignment_submissions sb ON sb.assignment_id = a.id AND sb.student_id = ? AND sb.deleted_at IS NULL AND sb.status = 'returned'
                 WHERE q.deleted_at IS NULL AND q.question_type IN ($types)
                   " . ($one ? 'AND q.id = ?' : '') . "
                   AND (
                     COALESCE(a.deadline_at, a.due_date) < NOW()
                     OR (sb.id IS NOT NULL AND COALESCE(a.attempts_allowed, 1) <= (
                        SELECT MAX(s2.attempt_number) FROM assignment_submissions s2 WHERE s2.assignment_id = a.id AND s2.student_id = sb.student_id AND s2.deleted_at IS NULL))
                   )
                   AND NOT EXISTS (SELECT 1 FROM assignment_submissions op WHERE op.assignment_id = a.id AND op.student_id = ? AND op.deleted_at IS NULL AND op.status = 'in_progress')
                   AND NOT EXISTS (SELECT 1 FROM assignment_redo_grants r WHERE r.assignment_id = a.id AND r.student_id = ? AND r.redo_until > NOW())
                   AND EXISTS (SELECT 1 FROM assignment_question_options o WHERE o.question_id = q.id AND o.is_correct = 1)
                   AND " . AssignmentAccess::clause() . "
                 GROUP BY q.id, a.subject_id"
            );
            $stmt->execute(array_merge([$studentId], $one ? [$one[1]] : [], [$studentId, $studentId, $studentId, $studentId]));
            foreach ($stmt->fetchAll() as $r) {
                $out['a' . $r['id']] = ['subject_id' => (int) $r['subject_id'], 'pct' => $r['percentage'] !== null ? (float) $r['percentage'] : null];
            }
        }
        if (!$one || $one[0] === 'practice') {
            $stmt = $db->prepare(
                "SELECT p.id, p.subject_id FROM practice_items p INNER JOIN subjects s ON s.id = p.subject_id
                 WHERE p.kind = 'question' AND p.status = 'approved' AND p.deleted_at IS NULL " . ($one ? 'AND p.id = ?' : '') . "
                   AND NOT (p.author_role = 'student' AND p.author_id = ?)
                   AND " . self::itemClause()
            );
            $stmt->execute(array_merge($one ? [$one[1]] : [], [$studentId, $studentId]));
            foreach ($stmt->fetchAll() as $r) {
                $out['p' . $r['id']] = ['subject_id' => (int) $r['subject_id'], 'pct' => null];
            }
        }
        return $out;
    }

    /** SQL: practice item `p` (subject `s`) is for this student's class level and subject. Binds the student id. */
    public static function itemClause(): string
    {
        return "EXISTS (SELECT 1 FROM student_department_enrollments sde INNER JOIN classes c ON c.id = sde.class_id
                        WHERE sde.student_id = ? AND sde.department_id = s.department_id AND c.name = p.class_name
                          AND sde.status = 'active' AND sde.deleted_at IS NULL)";
    }

    /** The cards as the screen shows them - never which option is right */
    public static function cards($db, array $keys): array
    {
        $ids = ['assessment' => [], 'practice' => []];
        foreach ($keys as $k) {
            if ($p = self::parse((string) $k)) {
                $ids[$p[0]][] = $p[1];
            }
        }
        $found = [];
        if ($ids['assessment']) {
            $stmt = $db->prepare(
                "SELECT q.id, q.question_type, q.question_text, q.attachment_type, q.attachment_path, pq.question_text AS parent_text,
                        a.title, a.assessment_category, s.name AS subject_name
                 FROM assignment_questions q
                 INNER JOIN assignments a ON a.id = q.assignment_id
                 INNER JOIN subjects s ON s.id = a.subject_id
                 LEFT JOIN assignment_questions pq ON pq.id = q.parent_question_id
                 WHERE q.id IN (" . self::in($ids['assessment']) . ")"
            );
            $stmt->execute($ids['assessment']);
            foreach ($stmt->fetchAll() as $r) {
                $found['a' . $r['id']] = [
                    'key' => 'a' . $r['id'],
                    'multiple' => $r['question_type'] === 'multiple_choice_multiple',
                    'text' => ($r['parent_text'] ? $r['parent_text'] . '<br>' : '') . $r['question_text'],
                    'image' => $r['attachment_type'] === 'image' ? $r['attachment_path'] : null,
                    'options' => [],
                    'subject' => $r['subject_name'],
                    'from' => trim(($r['assessment_category'] ? $r['assessment_category'] . ' · ' : '') . $r['title']),
                ];
            }
            $stmt = $db->prepare("SELECT id, question_id, option_text FROM assignment_question_options WHERE question_id IN (" . self::in($ids['assessment']) . ") ORDER BY display_order, id");
            $stmt->execute($ids['assessment']);
            foreach ($stmt->fetchAll() as $o) {
                if (isset($found['a' . $o['question_id']])) {
                    $found['a' . $o['question_id']]['options'][] = ['id' => (int) $o['id'], 'text' => $o['option_text']];
                }
            }
        }
        if ($ids['practice']) {
            $stmt = $db->prepare(
                "SELECT p.id, p.title, p.options, s.name AS subject_name, " . self::authorSql() . " AS author
                 FROM practice_items p INNER JOIN subjects s ON s.id = p.subject_id
                 WHERE p.id IN (" . self::in($ids['practice']) . ")"
            );
            $stmt->execute($ids['practice']);
            foreach ($stmt->fetchAll() as $r) {
                $texts = json_decode((string) $r['options'], true) ?: [];
                $options = array_map(fn ($t, $i) => ['id' => $i + 1, 'text' => $t], $texts, array_keys($texts));
                shuffle($options); // people often write the right answer first
                $found['p' . $r['id']] = [
                    'key' => 'p' . $r['id'],
                    'multiple' => false,
                    // typed as plain words, shown as HTML like the assessment questions
                    'text' => nl2br(htmlspecialchars((string) $r['title'], ENT_QUOTES, 'UTF-8')),
                    'image' => null,
                    'options' => $options,
                    'subject' => $r['subject_name'],
                    'from' => 'By ' . $r['author'],
                ];
            }
        }
        return array_values(array_filter(array_map(fn ($k) => $found[$k] ?? null, $keys)));
    }

    /** SQL: who wrote practice item `p` ("Amina K.", or the teacher's name) */
    public static function authorSql(): string
    {
        return "CASE WHEN p.author_role = 'student'
                     THEN (SELECT CONCAT(st.first_name, ' ', LEFT(st.last_name, 1), '.') FROM students st WHERE st.id = p.author_id)
                     ELSE (SELECT CONCAT(t.first_name, ' ', t.last_name) FROM teachers t WHERE t.id = p.author_id) END";
    }

    /**
     * Mark an answer. Null when no real option was picked.
     * @return array{right: bool, correct: int[], why: ?string}|null
     */
    public static function check($db, string $key, mixed $chosen): ?array
    {
        [$source, $id] = self::parse($key) ?? [null, 0];
        $why = null;
        if ($source === 'assessment') {
            $stmt = $db->prepare("SELECT id, is_correct FROM assignment_question_options WHERE question_id = ?");
            $stmt->execute([$id]);
            $rows = $stmt->fetchAll();
            $valid = array_map(fn ($r) => (int) $r['id'], $rows);
            $correct = array_values(array_map(fn ($r) => (int) $r['id'], array_filter($rows, fn ($r) => (int) $r['is_correct'] === 1)));
        } elseif ($source === 'practice') {
            $stmt = $db->prepare("SELECT options, correct_option, body FROM practice_items WHERE id = ?");
            $stmt->execute([$id]);
            $r = $stmt->fetch();
            if (!$r) {
                return null;
            }
            $valid = range(1, max(1, count(json_decode((string) $r['options'], true) ?: [])));
            $correct = [(int) $r['correct_option']];
            $why = trim((string) $r['body']) ?: null;
        } else {
            return null;
        }
        $chosen = array_values(array_unique(array_filter(array_map('intval', is_array($chosen) ? array_filter($chosen, 'is_scalar') : []), fn ($o) => in_array($o, $valid, true))));
        if (!$chosen) {
            return null;
        }
        sort($chosen);
        sort($correct);
        return ['right' => $chosen === $correct, 'correct' => $correct, 'why' => $why];
    }

    /** The next box after an answer: a new card answered right skips to 2, any wrong answer goes back to 1 */
    public static function nextBox(int $box, bool $right): int
    {
        return $right ? min(5, max(2, $box + 1)) : 1;
    }

    /** Remember an answer; returns how many days until the card comes back */
    public static function record($db, int $studentId, string $key, bool $right): int
    {
        [$source, $id] = self::parse($key);
        $stmt = $db->prepare("SELECT box FROM revision_cards WHERE student_id = ? AND source = ? AND question_id = ?");
        $stmt->execute([$studentId, $source, $id]);
        $box = self::nextBox((int) ($stmt->fetchColumn() ?: 0), $right);
        self::put($db, $studentId, $source, $id, $box, $right);
        return self::INTERVALS[$box];
    }

    /** Put a card in a box */
    public static function put($db, int $studentId, string $source, int $id, int $box, ?bool $right): void
    {
        $due = self::day()->modify('+' . self::INTERVALS[$box] . ' day')->format('Y-m-d');
        $db->prepare(
            "INSERT INTO revision_cards (student_id, source, question_id, box, due_on, times_right, times_wrong, last_seen_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE box = VALUES(box), due_on = VALUES(due_on),
               times_right = times_right + VALUES(times_right), times_wrong = times_wrong + VALUES(times_wrong), last_seen_at = NOW()"
        )->execute([$studentId, $source, $id, $box, $due, $right === true ? 1 : 0, $right === false ? 1 : 0]);
    }

    /** @return array{streak: int, done_today: bool, days_total: int, week: array<int, array{day: string, done: bool, today: bool}>} */
    public static function streak($db, int $studentId): array
    {
        $stmt = $db->prepare("SELECT day FROM revision_days WHERE student_id = ? ORDER BY day DESC LIMIT 400");
        $stmt->execute([$studentId]);
        $days = array_column($stmt->fetchAll(), 'day');
        $set = array_flip($days);
        $today = self::day()->format('Y-m-d');
        // Count back from today (or yesterday, if today isn't done yet)
        $d = self::day(isset($set[$today]) ? 'today' : 'yesterday');
        $streak = 0;
        while (isset($set[$d->format('Y-m-d')])) {
            $streak++;
            $d->modify('-1 day');
        }
        $week = [];
        $m = self::day('monday this week');
        foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $letter) {
            $on = $m->format('Y-m-d');
            $week[] = ['day' => $letter, 'done' => isset($set[$on]), 'today' => $on === $today];
            $m->modify('+1 day');
        }
        return ['streak' => $streak, 'done_today' => isset($set[$today]), 'days_total' => count($days), 'week' => $week];
    }

    /**
     * Everything the student got wrong, newest first: questions of returned work and past papers
     * marked below half, and revision or challenge cards answered wrong.
     */
    public static function mistakes($db, int $studentId): array
    {
        $pool = self::pool($db, $studentId);
        $out = [];
        $stmt = $db->prepare("SELECT source, question_id, box, times_wrong, last_seen_at FROM revision_cards WHERE student_id = ?");
        $stmt->execute([$studentId]);
        $cards = [];
        foreach ($stmt->fetchAll() as $r) {
            $cards[self::key($r['source'], (int) $r['question_id'])] = $r;
        }

        $stmt = $db->prepare(
            "SELECT q.id, q.question_type, q.question_text, q.marks, pq.question_text AS parent_text, pq.scenario_text,
                    an.answer_text, an.answer_mode, COALESCE(NULLIF(qm.feedback, ''), an.teacher_feedback) AS teacher_feedback,
                    COALESCE(qm.marks_awarded, an.manual_mark, an.auto_mark) AS mark, q.scenario_text AS own_scenario,
                    a.id AS assignment_id, a.title, a.assessment_category, s.name AS subject_name,
                    sb.id AS submission_id, COALESCE(sb.released_at, sb.marked_at, sb.submitted_at) AS marked_on
             FROM assignment_submissions sb
             INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL
             INNER JOIN subjects s ON s.id = a.subject_id
             INNER JOIN assignment_questions q ON q.assignment_id = a.id AND q.deleted_at IS NULL AND q.marks > 0
             LEFT JOIN assignment_answers an ON an.submission_id = sb.id AND an.question_id = q.id
             -- the teacher's mark for a question is kept here; a scenario is marked as a whole, on its first row
             LEFT JOIN question_marks qm ON qm.submission_id = sb.id AND qm.question_id = q.id
             LEFT JOIN assignment_questions pq ON pq.id = q.parent_question_id
             WHERE sb.student_id = ? AND sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.released_at IS NOT NULL
               AND COALESCE(qm.marks_awarded, an.manual_mark, an.auto_mark) IS NOT NULL
             ORDER BY sb.attempt_number DESC, sb.id DESC, q.display_order, q.id
             LIMIT 1500"
        );
        $stmt->execute([$studentId]);
        $seen = [];
        foreach ($stmt->fetchAll() as $r) {
            $key = 'a' . $r['id'];
            if (isset($seen[$key])) {
                continue; // an earlier try: the last one counts
            }
            $seen[$key] = true;
            if ((float) $r['mark'] >= (float) $r['marks'] / 2) {
                continue;
            }
            $choice = in_array($r['question_type'], LiveQuizService::CHOICE_TYPES, true);
            $out[$key] = [
                'key' => $key,
                'practise' => $choice && isset($pool[$key]),
                'text' => ($r['parent_text'] ? $r['parent_text'] . '<br>' : ($r['scenario_text'] ? $r['scenario_text'] . '<br>' : ($r['own_scenario'] ? $r['own_scenario'] . '<br>' : ''))) . $r['question_text'],
                'subject' => $r['subject_name'],
                'from' => trim(($r['assessment_category'] ? $r['assessment_category'] . ' · ' : '') . $r['title']),
                'mark' => (float) $r['mark'],
                'marks' => (float) $r['marks'],
                'answer' => !$choice && $r['answer_mode'] === 'typed' ? mb_substr(trim(html_entity_decode(strip_tags((string) $r['answer_text']), ENT_QUOTES, 'UTF-8')), 0, 600) : null,
                'feedback' => trim((string) $r['teacher_feedback']) ?: null,
                'result' => "/student/assignments/{$r['assignment_id']}/result/{$r['submission_id']}",
                'when' => $r['marked_on'],
                'fixed' => (int) ($cards[$key]['box'] ?? 0) >= self::FIXED_FROM,
            ];
        }

        // Questions missed in past papers against the clock
        foreach (PaperSitting::missed($db, $studentId) as $m) {
            $key = self::key('paper', $m['page_id']);
            // missed again after it was fixed: it comes back
            $fixed = (int) ($cards[$key]['box'] ?? 0) >= self::FIXED_FROM && $cards[$key]['last_seen_at'] >= $m['when'];
            $out[$key] = ['key' => $key, 'practise' => false, 'feedback' => null, 'fixed' => $fixed] + array_diff_key($m, ['page_id' => 1]);
        }

        // Cards missed in the Daily 5 or the class challenge
        $more = array_filter($cards, fn ($c, $k) => (int) $c['times_wrong'] > 0 && !isset($out[$k]) && isset($pool[$k]), ARRAY_FILTER_USE_BOTH);
        foreach (self::cards($db, array_keys($more)) as $c) {
            $r = $more[$c['key']];
            $out[$c['key']] = [
                'key' => $c['key'], 'practise' => true, 'text' => $c['text'], 'subject' => $c['subject'], 'from' => $c['from'],
                'mark' => null, 'marks' => null, 'answer' => null, 'feedback' => null, 'result' => null,
                'when' => $r['last_seen_at'], 'fixed' => (int) $r['box'] >= self::FIXED_FROM,
            ];
        }
        usort($out, fn ($a, $b) => $a['fixed'] <=> $b['fixed'] ?: strcmp((string) $b['when'], (string) $a['when']));
        return $out;
    }

    /** The class (stream) the student sits in: their own, else the one most of their subjects are in */
    public static function classOf($db, int $studentId): ?array
    {
        $stmt = $db->prepare(
            "SELECT c.id, c.name, c.stream_name FROM student_department_enrollments sde
             INNER JOIN classes c ON c.id = sde.class_id AND c.deleted_at IS NULL
             INNER JOIN students st ON st.id = sde.student_id
             WHERE sde.student_id = ? AND sde.status = 'active' AND sde.deleted_at IS NULL
             GROUP BY c.id, c.name, c.stream_name, st.class_id
             ORDER BY (c.id = st.class_id) DESC, COUNT(*) DESC, c.id LIMIT 1"
        );
        $stmt->execute([$studentId]);
        return $stmt->fetch() ?: null;
    }
}
