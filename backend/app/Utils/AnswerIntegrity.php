<?php

declare(strict_types=1);

namespace eSpace\App\Utils;

/**
 * Signs that a typed answer is not the learner's own work, for the teacher to judge (nothing here
 * decides anything by itself):
 *  - assignment_answers.typing_stats: how the answer got into the box - characters typed, characters
 *    pasted (and the largest single paste), minutes spent writing, times the learner left the page.
 *    The answer page counts these (TypedAnswerEditor.vue) and sends running totals with each save.
 *  - assignments.no_paste: the teacher's "No pasting" switch - the answer box refuses pastes.
 *  - similarPairs(): typed answers to the same question that are nearly the same between classmates.
 * Columns come from migration 174; ensureSchema() adds them if it hasn't run.
 */
final class AnswerIntegrity
{
    private const FIELDS = ['typed', 'pasted', 'largest', 'pastes', 'seconds', 'away'];

    private static ?bool $ready = null;

    /** Adds the two columns if migration 174 hasn't run. Never inside a transaction (ALTER commits it). */
    public static function ensureSchema(\PDO $db): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }
        try {
            if (!\eSpace\App\Support\Schema::hasColumn($db, 'assignments', 'no_paste')) {
                $db->exec("ALTER TABLE assignments ADD COLUMN IF NOT EXISTS no_paste TINYINT(1) NOT NULL DEFAULT 0");
            }
            if (!\eSpace\App\Support\Schema::hasColumn($db, 'assignment_answers', 'typing_stats')) {
                $db->exec("ALTER TABLE assignment_answers ADD COLUMN IF NOT EXISTS typing_stats TEXT NULL DEFAULT NULL");
            }
            self::$ready = true;
        } catch (\Throwable $e) {
            error_log('AnswerIntegrity schema check failed: ' . $e->getMessage());
            self::$ready = false;
        }
        return self::$ready;
    }

    /**
     * The saved record merged with what the page sent: each count only ever goes up (a stale tab or
     * a second phone sending smaller totals can't wipe it). JSON, or null when there is nothing.
     */
    public static function merge(?string $saved, mixed $sent): ?string
    {
        $old = is_string($saved) && $saved !== '' ? (json_decode($saved, true) ?: []) : [];
        $new = is_array($sent) ? $sent : [];
        $out = [];
        foreach (self::FIELDS as $f) {
            $v = max((int) ($old[$f] ?? 0), max(0, min(10_000_000, (int) ($new[$f] ?? 0))));
            if ($v > 0) {
                $out[$f] = $v;
            }
        }
        return $out ? json_encode($out) : null;
    }

    /** Whether the record says the answer came in mostly by pasting (at least 150 characters, over half) */
    public static function mostlyPasted(?string $stats): bool
    {
        $s = is_string($stats) && $stats !== '' ? (json_decode($stats, true) ?: []) : [];
        $pasted = (int) ($s['pasted'] ?? 0);
        $typed = (int) ($s['typed'] ?? 0);
        return $pasted >= 150 && $pasted > $typed;
    }

    /** The answer's words, lower case, with markup, punctuation and numbers' formatting gone */
    public static function words(string $html): array
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>', '</div>'], [' <br', ' </p>', ' </li>', ' </div>'], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';
        return array_values(array_filter(explode(' ', $text), static fn ($w) => $w !== ''));
    }

    /** The set of four-word runs in the answer, less any run that is in the question itself */
    public static function shingles(array $words, array $exclude = []): array
    {
        $set = [];
        for ($i = 0, $n = count($words) - 3; $i < $n; $i++) {
            $k = $words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2] . ' ' . $words[$i + 3];
            if (!isset($exclude[$k])) {
                $set[$k] = true;
            }
        }
        return $set;
    }

    /**
     * Pairs of learners whose typed answers to the same question are nearly the same.
     * $answers: [question_id => [submission_id => answer html]]; $questionTexts: [question_id => text].
     * Answers under 25 words aren't compared (short answers are alike by nature). Returns
     * [['question_id', 'a', 'b', 'percent']] for pairs sharing at least half their four-word runs.
     */
    public static function similarPairs(array $answers, array $questionTexts, int $minPercent = 50): array
    {
        $pairs = [];
        foreach ($answers as $qid => $bySubmission) {
            $exclude = self::shingles(self::words((string) ($questionTexts[$qid] ?? '')));
            $sets = [];
            foreach ($bySubmission as $sid => $html) {
                $words = self::words((string) $html);
                if (count($words) < 25) {
                    continue;
                }
                $set = self::shingles($words, $exclude);
                if (count($set) >= 10) {
                    $sets[$sid] = $set;
                }
            }
            $ids = array_keys($sets);
            for ($i = 0, $n = count($ids); $i < $n; $i++) {
                $a = $sets[$ids[$i]];
                for ($j = $i + 1; $j < $n; $j++) {
                    $b = $sets[$ids[$j]];
                    $small = count($a) <= count($b) ? $a : $b;
                    $big = $small === $a ? $b : $a;
                    $common = 0;
                    foreach ($small as $k => $_) {
                        if (isset($big[$k])) {
                            $common++;
                        }
                    }
                    $percent = (int) round(100 * $common / (count($a) + count($b) - $common));
                    if ($percent >= $minPercent) {
                        $pairs[] = ['question_id' => (int) $qid, 'a' => (int) $ids[$i], 'b' => (int) $ids[$j], 'percent' => $percent];
                    }
                }
            }
        }
        return $pairs;
    }
}
