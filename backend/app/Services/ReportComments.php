<?php

declare(strict_types=1);

namespace eSpace\App\Services;

/**
 * The Class Teacher's and Head Teacher's comments written from the learner's own results: the
 * overall performance level, the subjects they did best and least well in, and any assessment
 * they missed. Used wherever a card has no comment of its own yet (a provisional card, or a made
 * one whose AI comment could not be written); a comment someone wrote always comes first.
 */
class ReportComments
{
    /** @return array{class_teacher: string, head_teacher: string} */
    public static function forCard(array $card): array
    {
        $first = self::name((string) ($card['student']['first_name'] ?? ''));
        $g = strtolower((string) ($card['student']['gender'] ?? ''));
        [$he, $his] = $g === 'male' ? ['he', 'his'] : ($g === 'female' ? ['she', 'her'] : ['they', 'their']);
        $He = ucfirst($he);

        $graded = array_values(array_filter($card['subjects'] ?? [], fn($s) => !empty($s['graded']) && ($s['grade'] ?? null) !== null));
        $missed = [];
        foreach ($card['subjects'] ?? [] as $s) {
            foreach ($s['missed'] ?? [] as $m) {
                $missed[] = (string) $s['subject_name'];
            }
        }
        $missedSubjects = array_values(array_unique($missed));
        $missedNote = $missed
            ? sprintf(' %s missed %d assessment%s in %s; every assessment must be done to be graded.', $He, count($missed), count($missed) === 1 ? '' : 's', self::list($missedSubjects))
            : '';

        if (!$graded) {
            $none = $missed
                ? "{$first} has no graded subject yet this term because of missed assessments.{$missedNote}"
                : "No marks have been returned for {$first} yet this term.";
            return ['class_teacher' => trim($none), 'head_teacher' => $missed ? "{$first} must complete every assessment." : 'Results to follow.'];
        }

        usort($graded, fn($a, $b) => ((float) $b['avg_weight'] <=> (float) $a['avg_weight']) ?: strcasecmp((string) $a['subject_name'], (string) $b['subject_name']));
        $top = (float) $graded[0]['avg_weight'];
        $low = (float) $graded[count($graded) - 1]['avg_weight'];
        $best = array_slice(array_map(fn($s) => (string) $s['subject_name'], array_filter($graded, fn($s) => (float) $s['avg_weight'] === $top)), 0, 2);
        $weak = $low < $top
            ? array_slice(array_map(fn($s) => (string) $s['subject_name'], array_filter($graded, fn($s) => (float) $s['avg_weight'] === $low)), 0, 2)
            : [];
        $bestList = self::list($best);
        $weakList = self::list($weak);

        $level = strtolower((string) ($card['performance_level'] ?? ''));
        switch ($level) {
            case 'exceptional':
                $ct = "{$first} has had an excellent term, with top results across {$his} subjects, especially {$bestList}. Keep up this fine work.";
                $ht = "An outstanding performance. Well done, {$first}; keep it up.";
                break;
            case 'outstanding':
                $ct = "{$first} has worked very well this term, particularly in {$bestList}."
                    . ($weak ? " With more effort in {$weakList}, {$he} can reach the very top." : ' Keep aiming higher.');
                $ht = "A very good performance. Keep working hard, {$first}.";
                break;
            case 'satisfactory':
                $ct = "{$first} has made fair progress this term and does best in {$bestList}."
                    . ($weak ? " {$He} needs to put more effort into {$weakList}." : ' More effort will bring better results.');
                $ht = "A fair performance; {$first} can do better with more effort and regular revision.";
                break;
            case 'basic':
                $ct = "{$first} has found this term's work challenging" . ($weak ? ", especially in {$weakList}" : '') . ". {$He} needs to revise regularly and ask for help where {$he} is stuck.";
                $ht = "{$first} must work harder and revise more to improve next term.";
                break;
            default: // elementary
                $ct = "{$first} needs a lot of support. {$He} should attend every lesson, do every assessment and revise daily, with close follow-up at home.";
                $ht = "Performance is low. {$first} needs close support at school and at home to improve.";
        }

        return ['class_teacher' => $ct . $missedNote, 'head_teacher' => $ht];
    }

    /** "Nakato" from "NAKATO" (names are often saved in capitals) */
    private static function name(string $n): string
    {
        $n = trim($n);
        return $n === '' ? 'The learner' : ucwords(strtolower($n), " -'");
    }

    private static function list(array $items): string
    {
        $items = array_values($items);
        if (count($items) <= 1) {
            return (string) ($items[0] ?? '');
        }
        return implode(', ', array_slice($items, 0, -1)) . ' and ' . end($items);
    }
}
