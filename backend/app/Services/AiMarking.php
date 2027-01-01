<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\App\Support\Schema;

/**
 * Marking a handed-in script against the teacher's marking guide with the AI, once the teacher who
 * set the assessment has allowed it (assignments.ai_marking).
 *
 * The rules:
 *   - only a question with a marking guide is marked, and only a typed answer: work that is drawn,
 *     photographed, uploaded or done in Word/Excel... is left to the teacher, whole
 *   - a mark a teacher gave is never touched, nor is a script already totalled or returned
 *   - the marks are the same draft marks a teacher types (question_marks), flagged ai_marked until a
 *     teacher saves that question; the learner sees nothing until the teacher returns the script
 */
final class AiMarking
{
    private const OBJECTIVE = ['multiple_choice_single', 'multiple_choice_multiple', 'true_false'];
    /** Longer answers are left to the teacher, not cut short and marked on half of what was written */
    private const MAX_ANSWER = 30000;
    public const MAX_GUIDE = 10000;

    /** Has this school's database got the columns (migration 192)? */
    public static function ready(\PDO $db): bool
    {
        return Schema::hasColumn($db, 'assignments', 'ai_marking')
            && Schema::hasColumn($db, 'assignment_questions', 'marking_guide')
            && Schema::hasColumn($db, 'question_marks', 'ai_marked');
    }

    /** A guide as typed by a teacher, ready to store: null when there is none */
    public static function guideText(mixed $guide): ?string
    {
        $text = is_scalar($guide) ? trim((string) $guide) : '';
        return $text === '' ? null : mb_substr($text, 0, self::MAX_GUIDE);
    }

    /** Rich text as plain text, its lines kept */
    public static function plain(?string $html): string
    {
        $text = preg_replace('#<br\s*/?>|</(p|div|li|tr|h[1-6])>#i', "\n", (string) $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Every question a script is scored on, in order, with its parts and the guide for each.
     *
     * @return array<int, array{id: int, number: int, type: string, max: float, practical: bool, context: string, has_guide: bool,
     *     parts: array<int, array{id: int, label: string, text: string, max: float, guide: ?string}>}> question id => question
     */
    public static function questions(\PDO $db, int $assignmentId): array
    {
        $stmt = $db->prepare('SELECT * FROM assignment_questions WHERE assignment_id = ? AND deleted_at IS NULL ORDER BY display_order, id');
        $stmt->execute([$assignmentId]);
        $top = [];
        $children = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $q) {
            if ($q['parent_question_id'] === null) {
                $top[] = $q;
            } else {
                $children[(int) $q['parent_question_id']][] = $q;
            }
        }

        // an AOI made from a suggested scenario keeps its guide on the assessment: it is that scenario's
        $scenarios = array_filter($top, static fn ($q) => $q['question_type'] === 'scenario');
        $aoiGuide = count($scenarios) === 1 ? self::aoiGuide($db, $assignmentId) : null;

        $out = [];
        foreach ($top as $i => $q) {
            $own = self::guideText($q['marking_guide'] ?? null);
            if ($own === null && $q['question_type'] === 'scenario') {
                $own = $aoiGuide;
            }
            $kids = $q['question_type'] === 'scenario' ? ($children[(int) $q['id']] ?? []) : [];
            $parts = [];
            foreach ($kids ?: [$q] as $j => $p) {
                $guide = $kids ? self::guideText($p['marking_guide'] ?? null) : null;
                $parts[] = [
                    'id' => (int) $p['id'],
                    'label' => $kids ? '(' . chr(97 + $j) . ')' : '',
                    'text' => self::plain($p['question_text'] ?: ($kids ? '' : $p['scenario_text'])),
                    'max' => (float) $p['marks'],
                    // a part's own guide, with the whole question's where there is one
                    'guide' => $guide !== null && $own !== null ? "{$guide}\n\nFor the whole question:\n{$own}" : ($guide ?? $own),
                ];
            }
            $out[(int) $q['id']] = [
                'id' => (int) $q['id'],
                'number' => $i + 1,
                'type' => $q['question_type'],
                'practical' => !empty($q['practical_app']),
                'max' => array_sum(array_column($parts, 'max')),
                'context' => $kids ? self::plain($q['scenario_text']) : '',
                // every part must have a guide to go by, or the question can't be marked as a whole
                'has_guide' => !in_array(null, array_column($parts, 'guide'), true),
                'parts' => $parts,
            ];
        }
        return $out;
    }

    /** Can the AI mark this question at all (written, and with a guide)? */
    public static function markable(array $question): bool
    {
        return $question['has_guide'] && !$question['practical'] && !in_array($question['type'], self::OBJECTIVE, true);
    }

    public static function isObjective(array $question): bool
    {
        return in_array($question['type'], self::OBJECTIVE, true);
    }

    /** The marking guide saved with a suggested AOI scenario (AssignmentBuilder's useAoiScenario), as text */
    private static function aoiGuide(\PDO $db, int $assignmentId): ?string
    {
        $stmt = $db->prepare('SELECT rubric FROM assignments WHERE id = ?');
        $stmt->execute([$assignmentId]);
        $guide = json_decode((string) $stmt->fetchColumn(), true);
        if (!is_array($guide) || ($guide['kind'] ?? null) !== 'aoi_marking_guide') {
            return null;
        }
        $lines = [];
        if (trim((string) ($guide['expected_answer'] ?? '')) !== '') {
            $lines[] = 'Expected answer: ' . trim((string) $guide['expected_answer']);
        }
        foreach ((array) ($guide['criteria'] ?? []) as $c) {
            if (is_array($c) && trim((string) ($c['look_for'] ?? '')) !== '') {
                $lines[] = trim((string) ($c['criterion'] ?? '')) . ': ' . trim((string) $c['look_for']);
            }
        }
        return self::guideText(implode("\n", $lines));
    }

    /**
     * Marks a script. $ask sends items to the AI (AiMarkingService::mark).
     *
     * @param array<int, int>|null $only the questions to mark (null: all)
     * @param bool $again also mark again what the AI marked and no teacher has touched
     * @return array{marked: array<int, array>, left: array<int, array{question_id: int, number: int, reason: string}>}
     */
    public static function markScript(\PDO $db, array $submission, ?array $only, bool $again, int $teacherId, callable $ask): array
    {
        $submissionId = (int) $submission['id'];
        $existing = self::existingMarks($db, $submissionId);
        $answers = self::answers($db, $submissionId);

        $left = [];
        $work = [];
        $items = [];
        foreach (self::questions($db, (int) $submission['assignment_id']) as $qid => $q) {
            if (self::isObjective($q) || ($only !== null && !in_array($qid, $only, true))) {
                continue;
            }
            if (!self::mayReplace($existing[$qid] ?? null, $again)) {
                continue;
            }
            $reason = null;
            $blank = [];
            if ($q['practical']) {
                $reason = 'practical';
            } elseif (!$q['has_guide']) {
                $reason = 'no_guide';
            } else {
                foreach ($q['parts'] as $p) {
                    $a = $answers[$p['id']] ?? ['text' => '', 'other' => false];
                    if ($a['other'] || ($q['parts'][0]['id'] !== $qid && !empty($answers[$qid]['other']))) {
                        $reason = empty($a['files']) ? 'not_typed' : 'not_read';
                    } elseif (mb_strlen($a['text']) > self::MAX_ANSWER) {
                        $reason = 'too_long';
                    } elseif ($a['text'] === '') {
                        $blank[$p['id']] = true;
                    }
                }
            }
            if ($reason !== null) {
                $left[] = ['question_id' => $qid, 'number' => $q['number'], 'reason' => $reason];
                continue;
            }
            $work[$qid] = ['q' => $q, 'blank' => $blank];
            foreach ($q['parts'] as $p) {
                if (!isset($blank[$p['id']])) {
                    $items['p' . $p['id']] = array_filter([
                        'id' => 'p' . $p['id'],
                        'question' => $p['text'] !== '' ? $p['text'] : '(in a document the teacher attached)',
                        'context' => $q['context'],
                    ], static fn ($v) => $v !== '') + [
                        'max_marks' => $p['max'],
                        'marking_guide' => $p['guide'],
                        'student_answer' => $answers[$p['id']]['text'],
                    ];
                }
            }
        }

        $results = $items ? self::clean($ask(self::context($db, (int) $submission['assignment_id']), array_values($items)), $items) : [];

        $marks = [];
        foreach ($work as $qid => $w) {
            $total = 0.0;
            $unsure = (bool) array_filter($w['q']['parts'], static fn ($p) => !empty($answers[$p['id']]['read']));
            $lines = [];
            foreach ($w['q']['parts'] as $p) {
                $r = isset($w['blank'][$p['id']])
                    ? ['marks' => 0.0, 'comment' => 'No answer given.', 'unsure' => false]
                    : ($results['p' . $p['id']] ?? null);
                if ($r === null) {
                    // no usable mark for one part: the whole question is left, not half marked
                    $left[] = ['question_id' => $qid, 'number' => $w['q']['number'], 'reason' => 'no_result'];
                    continue 2;
                }
                $total += $r['marks'];
                $unsure = $unsure || $r['unsure'];
                $lines[] = $p['label'] === '' ? $r['comment'] : "{$p['label']} " . self::number($r['marks']) . '/' . self::number($p['max']) . ': ' . $r['comment'];
            }
            $marks[$qid] = ['number' => $w['q']['number'], 'marks' => $total, 'feedback' => trim(implode("\n", $lines)), 'ai_marked' => $unsure ? 2 : 1];
        }

        return ['marked' => self::save($db, $submissionId, $marks, $again, $teacherId), 'left' => $left];
    }

    /**
     * The AI's reply made safe: only the items asked about, each mark a number from 0 to what the
     * part is worth in steps of a half, a comment of sensible length.
     *
     * @return array<string, array{marks: float, comment: string, unsure: bool}>
     */
    public static function clean(array $results, array $items): array
    {
        $out = [];
        foreach ($results as $r) {
            $id = is_array($r) && is_scalar($r['id'] ?? null) ? (string) $r['id'] : '';
            if (!isset($items[$id]) || isset($out[$id]) || !is_numeric($r['marks'] ?? null) || !is_finite((float) $r['marks'])) {
                continue;
            }
            $max = (float) $items[$id]['max_marks'];
            $given = (float) $r['marks'];
            $out[$id] = [
                'marks' => max(0.0, min($max, round($given * 2) / 2)),
                'comment' => mb_substr(trim(strip_tags(is_scalar($r['comment'] ?? null) ? (string) $r['comment'] : '')), 0, 500),
                // a mark outside the range is kept in it, and shown to the teacher as one to check
                'unsure' => !empty($r['unsure']) || $given < 0 || $given > $max,
            ];
        }
        return $out;
    }

    /** May the AI's mark go here? Never over a teacher's; over its own only when asked to mark again */
    private static function mayReplace(?array $mark, bool $again): bool
    {
        return $mark === null || $mark['marks_awarded'] === null || ($again && (int) $mark['ai_marked'] > 0);
    }

    private static function existingMarks(\PDO $db, int $submissionId, bool $lock = false): array
    {
        $stmt = $db->prepare('SELECT id, question_id, marks_awarded, feedback, ai_marked FROM question_marks WHERE submission_id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$submissionId]);
        return array_column($stmt->fetchAll(\PDO::FETCH_ASSOC), null, 'question_id');
    }

    /**
     * Saves the marks, checking again what may have changed while the AI was reading: the script
     * finished, or the teacher marked a question themselves.
     */
    private static function save(\PDO $db, int $submissionId, array $marks, bool $again, int $teacherId): array
    {
        if (!$marks) {
            return [];
        }
        $saved = [];
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT status FROM assignment_submissions WHERE id = ? FOR UPDATE');
            $stmt->execute([$submissionId]);
            if (in_array($stmt->fetchColumn(), ['submitted', 'marking'], true)) {
                $existing = self::existingMarks($db, $submissionId, true);
                $update = $db->prepare('UPDATE question_marks SET marks_awarded = ?, feedback = ?, ai_marked = ?, marked_by = ?, marked_at = NOW(), updated_at = NOW() WHERE id = ?');
                $insert = $db->prepare(
                    'INSERT INTO question_marks (submission_id, question_id, marks_awarded, feedback, ai_marked, marked_by, marked_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())'
                );
                foreach ($marks as $qid => $m) {
                    $old = $existing[$qid] ?? null;
                    if (!self::mayReplace($old, $again)) {
                        continue;
                    }
                    if ($old) {
                        // a comment the teacher already wrote stays
                        if ((int) $old['ai_marked'] === 0 && trim((string) $old['feedback']) !== '') {
                            $m['feedback'] = $old['feedback'];
                        }
                        $update->execute([$m['marks'], $m['feedback'], $m['ai_marked'], $teacherId, $old['id']]);
                    } else {
                        $insert->execute([$submissionId, $qid, $m['marks'], $m['feedback'], $m['ai_marked'], $teacherId]);
                    }
                    $saved[] = ['question_id' => $qid] + $m;
                }
                if ($saved) {
                    $db->prepare("UPDATE assignment_submissions SET status = 'marking', updated_at = NOW() WHERE id = ? AND status = 'submitted'")->execute([$submissionId]);
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return $saved;
    }

    /**
     * What the learner typed for each question, and whether there is work that isn't typed (a file,
     * a photo, a drawing, writing on the page, a picture in the text). Photos and scans the AI has
     * read (answer_readings) count as typed; `files` are those it could still read.
     *
     * @return array<int, array{text: string, other: bool, files?: string[], hash?: string, read?: bool}>
     */
    public static function answers(\PDO $db, int $submissionId): array
    {
        $out = [];
        $stmt = $db->prepare('SELECT * FROM assignment_answers WHERE submission_id = ?');
        $stmt->execute([$submissionId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $a) {
            $html = (string) ($a['answer_text'] ?? '');
            $drawn = !empty($a['drawing_path']) || ($a['answer_mode'] ?? '') === 'practical' || preg_match('/<(img|svg|canvas|video|audio|iframe)\b/i', $html) === 1;
            $out[(int) $a['question_id']] = [
                'text' => self::plain($html),
                'other' => !empty($a['student_attachment_path']) || $drawn,
                'drawn' => $drawn,
                'files' => array_values(array_filter([(string) ($a['student_attachment_path'] ?? '')])),
            ];
        }
        $stmt = $db->prepare(
            "SELECT question_id, file_path FROM assignment_answer_attachments WHERE submission_id = ?
             UNION SELECT question_id, NULL FROM student_answer_annotations
                    WHERE submission_id = ? AND annotation_data IS NOT NULL AND TRIM(annotation_data) NOT IN ('', '[]', '{}', 'null')"
        );
        $stmt->execute([$submissionId, $submissionId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $f) {
            $a = $out[(int) $f['question_id']] ?? ['text' => '', 'drawn' => false, 'files' => []];
            $a['other'] = true;
            if ($f['file_path'] === null) {
                $a['drawn'] = true;
            } elseif (!in_array($f['file_path'], $a['files'], true)) {
                $a['files'][] = (string) $f['file_path'];
            }
            $out[(int) $f['question_id']] = $a;
        }

        $readings = [];
        if (Schema::hasTable($db, 'answer_readings')) {
            $stmt = $db->prepare('SELECT question_id, files, body FROM answer_readings WHERE submission_id = ?');
            $stmt->execute([$submissionId]);
            $readings = array_column($stmt->fetchAll(\PDO::FETCH_ASSOC), null, 'question_id');
        }
        foreach ($out as $qid => &$a) {
            // only photos and PDFs can be read: a drawing or writing on the page is the teacher's to mark
            $readable = !$a['drawn'] && $a['files'] && !array_filter($a['files'], static fn ($f) => !preg_match('/\.(pdf|jpe?g|png|webp)$/i', $f));
            unset($a['drawn']);
            if (!$readable) {
                unset($a['files']);
                continue;
            }
            $a['hash'] = hash('sha256', implode("\n", $a['files']));
            if (($readings[$qid]['files'] ?? '') === $a['hash']) {
                $a = ['text' => trim($a['text'] . "\n" . $readings[$qid]['body']), 'other' => false, 'read' => true] + $a;
            }
        }
        unset($a);
        return $out;
    }

    private static function context(\PDO $db, int $assignmentId): array
    {
        $stmt = $db->prepare('SELECT s.name AS subject, c.name AS class_name FROM assignments a LEFT JOIN subjects s ON s.id = a.subject_id LEFT JOIN classes c ON c.id = a.class_id WHERE a.id = ?');
        $stmt->execute([$assignmentId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        return ['subject' => (string) ($row['subject'] ?? ''), 'class_name' => (string) ($row['class_name'] ?? '')];
    }

    private static function number(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    /** What the AI read on the pages (a JSON list), tidied: no empty pages, no line said over and over */
    public static function read(string $json): string
    {
        $lines = [];
        foreach ((array) json_decode($json, true) as $page) {
            foreach (explode("\n", is_string($page) ? $page : '') as $line) {
                $line = trim($line, " \t\r*#`");
                // a small model that loses its place repeats itself
                if ($line === '' || strcasecmp($line, '[blank]') === 0 || count(array_keys(array_slice($lines, -4), $line, true)) >= 2) {
                    continue;
                }
                $lines[] = $line;
            }
        }
        return mb_substr(implode("\n", $lines), 0, 20000);
    }
}
