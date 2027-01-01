<?php

declare(strict_types=1);

use eSpace\App\Services\AiEngine;
use eSpace\App\Services\AiMarking;
use eSpace\App\Services\AiMarkingService;
use eSpace\App\Services\AiQuestionDraftService;
use eSpace\App\Services\ExamPlan;
use eSpace\App\Services\PaperSitting;
use eSpace\App\Services\PracticeService;
use PHPUnit\Framework\TestCase;

/** My exam plan, papers against the clock, photo answers and drafted questions: the parts that need no database */
final class PlanPapersPhotosTest extends TestCase
{
    private static function topic(int $id, ?float $pct, ?array $enote = null, int $term = 1, ?string $from = null): array
    {
        return ['id' => $id, 'term_id' => $term, 'from' => $from, 'topic' => "T$id", 'aoi' => $pct === null ? null : ['percentage' => $pct], 'eoc' => null, 'outcomes' => [], 'enote' => $enote];
    }

    private static function note(bool $opened, int $read = 0): array
    {
        return ['id' => 9, 'title' => 'n', 'opened' => $opened, 'pages_read' => $read, 'total_pages' => 4];
    }

    public function testThePlanStartsWithTheWeakestAndLeavesOutWhatCannotBeStudied(): void
    {
        $map = ['subjects' => [['name' => 'PHY', 'topics' => [
            self::topic(1, 90.0, self::note(true, 4)), self::topic(2, 20.0), self::topic(3, null, self::note(false)),
            self::topic(4, null), self::topic(5, 10.0, null, 3), self::topic(6, 10.0, null, 1, 'S.5'),
        ]]]];
        $q = ExamPlan::queue($map, [1 => '2026-02-01', 3 => '2026-09-01'], '2026-05-01');
        $this->assertSame([2, 3, 1], array_column($q, 'id'));
        $this->assertSame(['weak', 'new', 'again'], array_column($q, 'why'));
        // studied this week: it waits behind the others
        $this->assertSame([3, 1, 2], array_column(ExamPlan::queue($map, [3 => '2026-09-01'], '2026-05-01', [2 => true]), 'id'));
    }

    public function testSubjectsTakeTurns(): void
    {
        $s = fn ($n, $ids, $p) => ['name' => $n, 'topics' => array_map(fn ($i) => self::topic($i, $p), $ids)];
        $q = ExamPlan::queue(['subjects' => [$s('PHY', [1, 2, 3], 30.0), $s('MAT', [4, 5, 6], 35.0)]], [], '2026-05-01');
        $this->assertSame(['PHY', 'MAT', 'PHY', 'MAT', 'PHY', 'MAT'], array_column($q, 'subject'));
        $this->assertSame([1, 2, 3, 3], [ExamPlan::aDay(5, 20), ExamPlan::aDay(20, 10), ExamPlan::aDay(90, 5), ExamPlan::aDay(9, 0)]);
    }

    public function testAPaperIsMarkedWhereItCanBe(): void
    {
        $p = fn ($t, $c, $o = []) => ['id' => 1, 'answer_type' => $t, 'correct' => $c, 'options' => $o, 'marks' => null];
        $this->assertTrue(PaperSitting::right($p('single', 0), 0));
        $this->assertFalse(PaperSitting::right($p('single', 0), 1));
        $this->assertFalse(PaperSitting::right($p('single', 0), null), 'no answer is wrong');
        $this->assertTrue(PaperSitting::right($p('multiple', [2, 0]), [0, 2]));
        $this->assertFalse(PaperSitting::right($p('multiple', [2, 0]), [0]));
        $this->assertFalse(PaperSitting::right($p('true_false', true), false));
        $this->assertTrue(PaperSitting::right($p('short', ['Newton']), ' newton. '));
        $this->assertNull(PaperSitting::right($p('short', ['Newton']), 'the newton'), 'the student compares it');
        $this->assertNull(PaperSitting::right($p('written', null), 'F < ma'));
        $this->assertFalse(PaperSitting::right($p('written', null), '  '));
        $this->assertNull(PaperSitting::right($p('none', null), null));
        $this->assertSame(1.0, PaperSitting::worth($p('single', 0)));
        $this->assertSame(0.0, PaperSitting::worth($p('none', null)));
        $this->assertSame(30, PaperSitting::minutes([['answer_type' => 'written', 'marks' => 20.0]]));
        $this->assertSame(5, PaperSitting::minutes([]));
        $this->assertSame(['paper', 7], PracticeService::parse('q7'));
        $this->assertSame('q7', PracticeService::key('paper', 7));
        $this->assertNull(PracticeService::parse('x7'));
    }

    public function testWhatWasReadIsTidied(): void
    {
        $this->assertSame("Force = ma\nx < 3 and y > 2", AiMarking::read(json_encode(["Force = ma\n\n", '[blank]', 'x < 3 and y > 2'])));
        $this->assertSame('', AiMarking::read(json_encode(['[blank]'])));
        $this->assertSame('', AiMarking::read('not json'));
        $this->assertSame("a\na", AiMarking::read(json_encode([str_repeat("a\n", 200)])), 'a model that repeats itself is cut short');
    }

    public function testAMarkRestsOnlyOnWhatTheLearnerWrote(): void
    {
        $answer = 'Wide tyres have a BIG area, so the pressure is small (x < 3).';
        $p = fn ($point, $marks, $learner, $same = true) => ['point' => $point, 'marks' => $marks, 'learner' => $learner, 'same' => $same];
        $t = fn (array $points, $advice = '', $max = 3.0) => AiMarkingService::total(['points' => $points, 'advice' => $advice, 'unsure' => false], $answer, $max);

        $r = $t([$p('large area', 1, 'Wide tyres have a big area (Note: area)'), $p('less pressure', 1, 'the pressure is small'), $p('does not sink', 1, '')], 'Say why it does not sink');
        $this->assertSame(['marks' => 2.0, 'comment' => 'You got marks for: Large area; Less pressure. To improve: Say why it does not sink.', 'unsure' => false], $r);

        // words the learner never wrote earn nothing, and the teacher is asked to look
        $r = $t([$p('large area', 1, 'big area'), $p('does not sink', 2, 'the tractor will not sink in mud')]);
        $this->assertSame([1.0, true], [$r['marks'], $r['unsure']]);

        // words that are only near the point earn nothing by themselves, and are for the teacher to judge
        $r = $t([$p('large area', 1, 'big area', false)]);
        $this->assertSame([0.0, true], [$r['marks'], $r['unsure']]);

        // never above the question's marks; a point made but worth nothing is one to check
        $this->assertSame(3.0, $t([$p('a', 2, 'big area'), $p('b', 2, 'pressure')])['marks']);
        $this->assertSame('You got marks for: Area; Pressure.', $t([$p('area', 2, 'big area'), $p('pressure', 1, 'pressure')], 'none')['comment']);
        $this->assertFalse($t([$p('a', 1, 'big area'), $p('b', 0, '')])['unsure']);
        $this->assertTrue($t([$p('a', 0, 'big area')])['unsure']);
        $r = $t([$p('a', 3, ''), 'junk', $p('b', -5, 'big area')]);
        $this->assertSame([0.0, 'This does not answer the question.'], [$r['marks'], $r['comment']]);
    }

    public function testDraftsAreOnlyWhatCouldBePublished(): void
    {
        $q = fn ($t, $r, $w) => ['question' => $t, 'right_answer' => $r, 'wrong_answers' => $w, 'why' => 'Because it is.'];
        $d = AiQuestionDraftService::clean(json_encode([
            $q('What is the unit of force?', 'Newton', ['Joule', 'Watt', 'Metre']), $q('What is the unit of force?', 'Newton', ['Joule', 'Watt', 'Metre']),
            $q('Which one is the same?', 'Newton', ['newton', 'Watt', 'Metre']), $q('Nothing is right here?', '', ['Joule', 'Watt', 'Metre']), 'junk',
        ]));
        $this->assertCount(1, $d);
        $this->assertSame('Newton', $d[0]['options'][$d[0]['correct_option'] - 1]);
        $this->assertSame([], AiQuestionDraftService::pieces(['<p>Forces</p>', '<img src="x.png">']), 'too few words to ask about');
        $this->assertCount(2, AiQuestionDraftService::pieces(array_fill(0, 9, '<p>' . str_repeat('Force is a push or a pull. ', 60) . '</p>')));
    }

    public function testATicketOpensOnlyForItsPurpose(): void
    {
        $job = str_repeat('ab', 16);
        $t = AiEngine::ticket($job, 'drafts:1:2');
        $this->assertSame($job, AiEngine::opened($t, 'drafts:1:2'));
        $this->assertNull(AiEngine::opened($t, 'drafts:1:3'));
        $this->assertNull(AiEngine::opened($job, 'drafts:1:2'));
        $this->assertNull(AiEngine::opened(['x'], 'drafts:1:2'));
    }
}
