<?php

declare(strict_types=1);

namespace eSpace\App\Services;

/**
 * Past papers against the clock. Choice and short answers are marked here; the student marks their
 * written answers with the paper's own guide. What they missed goes into the mistakes book.
 */
final class PaperSitting
{
    /** An answer on its way when the clock stops still counts */
    private const GRACE = 20;
    private const TYPES = ['single', 'multiple', 'true_false', 'short', 'written'];

    public static function pages($db, int $itemId): array
    {
        $stmt = $db->prepare("SELECT id, page_number, content, answer_type, options, correct, model_answer, marks FROM item_bank_pages WHERE item_id = ? AND deleted_at IS NULL ORDER BY page_number");
        $stmt->execute([$itemId]);
        return array_map(fn ($p) => [
            'id' => (int) $p['id'],
            'page_number' => (int) $p['page_number'],
            'content' => $p['content'],
            'answer_type' => in_array($p['answer_type'], self::TYPES, true) ? $p['answer_type'] : 'none',
            'options' => json_decode((string) $p['options'], true) ?: [],
            'correct' => $p['correct'] !== null ? json_decode((string) $p['correct'], true) : null,
            'model_answer' => $p['model_answer'],
            'marks' => $p['marks'] !== null ? (float) $p['marks'] : null,
        ], $stmt->fetchAll());
    }

    public static function worth(array $page): float
    {
        return $page['answer_type'] === 'none' ? 0.0 : (float) ($page['marks'] ?: 1);
    }

    /** A fair time: a minute and a half for each mark, in steps of five minutes */
    public static function minutes(array $pages): int
    {
        return max(5, min(180, (int) (ceil(array_sum(array_map([self::class, 'worth'], $pages)) * 1.5 / 5) * 5)));
    }

    public static function secondsLeft(array $s): int
    {
        return max(0, strtotime($s['started_at']) + (int) $s['minutes'] * 60 - self::now());
    }

    /** The database's clock wrote started_at, and the school's servers keep both in one time zone */
    private static function now(): int
    {
        return strtotime((string) \eSpace\Config\Database::getInstance()->query('SELECT NOW()')->fetchColumn());
    }

    /** The sitting that is running; one whose time ran out is finished here with what was kept */
    public static function open($db, int $studentId, int $itemId): ?array
    {
        $stmt = $db->prepare("SELECT * FROM paper_sittings WHERE student_id = ? AND item_id = ? AND finished_at IS NULL ORDER BY id DESC LIMIT 1");
        $stmt->execute([$studentId, $itemId]);
        $s = $stmt->fetch();
        if ($s && self::secondsLeft($s) <= 0) {
            self::finish($db, $s);
            return null;
        }
        return $s ?: null;
    }

    public static function answered(mixed $a): bool
    {
        return is_bool($a) || is_int($a) || (is_array($a) && $a !== []) || (is_string($a) && trim($a) !== '');
    }

    /** Keeps the answers sent, unless the time is up */
    public static function keep($db, array $s, mixed $answers): bool
    {
        if (!is_array($answers) || strtotime($s['started_at']) + (int) $s['minutes'] * 60 + self::GRACE < self::now()) {
            return false;
        }
        $clean = [];
        foreach (self::pages($db, (int) $s['item_id']) as $p) {
            $a = $answers[$p['id']] ?? null;
            $a = match ($p['answer_type']) {
                'single' => is_numeric($a) ? (int) $a : null,
                'multiple' => is_array($a) ? array_values(array_unique(array_map('intval', array_filter($a, 'is_numeric')))) : null,
                'true_false' => is_bool($a) ? $a : null,
                'short', 'written' => is_string($a) ? mb_substr(trim($a), 0, 6000) : null,
                default => null,
            };
            if (self::answered($a)) {
                $clean[$p['id']] = $a;
            }
        }
        $db->prepare("UPDATE paper_sittings SET answers = ? WHERE id = ? AND finished_at IS NULL")->execute([json_encode((object) $clean, JSON_UNESCAPED_UNICODE), (int) $s['id']]);
        return true;
    }

    /** True or false for an answer that can be checked; null when the student marks it with the guide */
    public static function right(array $p, mixed $a): ?bool
    {
        if (!self::answered($a)) {
            return $p['answer_type'] === 'none' ? null : false;
        }
        $c = $p['correct'];
        $norm = fn ($s) => rtrim(mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $s))), '.');
        $sorted = function (array $v): array {
            $v = array_map('intval', $v);
            sort($v);
            return $v;
        };
        return match ($p['answer_type']) {
            'single' => is_numeric($c) ? (int) $a === (int) $c : null,
            'multiple' => is_array($c) ? $sorted((array) $a) === $sorted($c) : null,
            'true_false' => $c !== null ? (bool) $a === (bool) $c : null,
            // not one of the accepted answers may still be right: the student compares it
            'short' => is_array($c) && in_array($norm($a), array_map($norm, $c), true) ? true : null,
            default => null,
        };
    }

    public static function finish($db, array $s): void
    {
        $answers = json_decode((string) $s['answers'], true) ?: [];
        $marks = [];
        foreach (self::pages($db, (int) $s['item_id']) as $p) {
            $right = self::right($p, $answers[$p['id']] ?? null);
            if ($right !== null) {
                $marks[$p['id']] = $right ? self::worth($p) : 0.0;
            }
        }
        $db->prepare("UPDATE paper_sittings SET finished_at = LEAST(NOW(), DATE_ADD(started_at, INTERVAL minutes MINUTE)) WHERE id = ? AND finished_at IS NULL")->execute([(int) $s['id']]);
        self::put($db, $s, $marks);
    }

    /** The student's marks for the answers the system could not check */
    public static function ownMarks($db, array $s, mixed $given): void
    {
        $answers = json_decode((string) $s['answers'], true) ?: [];
        $marks = json_decode((string) $s['marks'], true) ?: [];
        foreach (self::pages($db, (int) $s['item_id']) as $p) {
            $m = is_array($given) ? ($given[$p['id']] ?? null) : null;
            if (is_numeric($m) && self::right($p, $answers[$p['id']] ?? null) === null && $p['answer_type'] !== 'none') {
                $marks[$p['id']] = max(0.0, min(self::worth($p), round((float) $m * 2) / 2));
            }
        }
        self::put($db, $s, $marks);
    }

    private static function put($db, array $s, array $marks): void
    {
        $pages = array_filter(self::pages($db, (int) $s['item_id']), fn ($p) => $p['answer_type'] !== 'none');
        $all = !array_diff(array_column($pages, 'id'), array_keys($marks));
        $db->prepare("UPDATE paper_sittings SET marks = ?, got = ? WHERE id = ?")->execute([json_encode((object) $marks), $all ? array_sum($marks) : null, (int) $s['id']]);
    }

    /** Questions marked below half, in the last sitting of each paper, for the mistakes book */
    public static function missed($db, int $studentId): array
    {
        $stmt = $db->prepare(
            "SELECT s.id, s.item_id, s.answers, s.marks, s.finished_at, q.question_text AS title, sub.name AS subject
             FROM paper_sittings s
             INNER JOIN (SELECT item_id, MAX(id) AS id FROM paper_sittings WHERE student_id = ? AND finished_at IS NOT NULL GROUP BY item_id) last ON last.id = s.id
             INNER JOIN item_bank_questions q ON q.id = s.item_id AND q.deleted_at IS NULL
             LEFT JOIN subjects sub ON sub.id = q.subject_id ORDER BY s.id DESC LIMIT 40"
        );
        $stmt->execute([$studentId]);
        $out = [];
        foreach ($stmt->fetchAll() as $s) {
            $answers = json_decode((string) $s['answers'], true) ?: [];
            $marks = json_decode((string) $s['marks'], true) ?: [];
            foreach (self::pages($db, (int) $s['item_id']) as $p) {
                if (!isset($marks[$p['id']]) || $marks[$p['id']] >= self::worth($p) / 2) {
                    continue;
                }
                $out[] = [
                    'page_id' => $p['id'], 'text' => (string) $p['content'], 'subject' => (string) $s['subject'],
                    'from' => 'Past paper · ' . html_entity_decode((string) $s['title'], ENT_QUOTES, 'UTF-8'),
                    'mark' => (float) $marks[$p['id']], 'marks' => self::worth($p), 'answer' => self::say($p, $answers[$p['id']] ?? null) ?: null,
                    'model' => trim(self::say($p, $p['correct']) . "\n" . self::plain($p['model_answer'])) ?: null,
                    'when' => $s['finished_at'], 'result' => "/student/itembank/{$s['item_id']}/timed?sitting={$s['id']}",
                ];
            }
        }
        return $out;
    }

    /** An answer in words */
    private static function say(array $p, mixed $a): string
    {
        if ($a === null) {
            return '';
        }
        return match ($p['answer_type']) {
            'single', 'multiple' => implode(', ', array_filter(array_map(fn ($i) => (string) ($p['options'][(int) $i] ?? ''), (array) $a), fn ($t) => $t !== '')),
            'true_false' => $a ? 'True' : 'False',
            default => is_array($a) ? (string) ($a[0] ?? '') : (is_string($a) ? $a : ''),
        };
    }

    private static function plain(?string $html): string
    {
        return trim(html_entity_decode(strip_tags((string) preg_replace('#<br\s*/?>|</(p|li|div)>#i', "\n", (string) $html)), ENT_QUOTES, 'UTF-8'));
    }
}
