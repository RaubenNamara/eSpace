<?php

declare(strict_types=1);

namespace eSpace\Tests;

use eSpace\App\Utils\AnswerIntegrity;
use PHPUnit\Framework\TestCase;

/** Copied-answer signs (Utils\AnswerIntegrity): multiple-choice choices and typed answers */
final class AnswerIntegrityCopyTest extends TestCase
{
    public function testChoiceKeysReadEveryStoredForm(): void
    {
        $this->assertSame('4', AnswerIntegrity::choiceKey('4'));
        $this->assertSame('3,5', AnswerIntegrity::choiceKey('5,3'));
        $this->assertSame('3,5', AnswerIntegrity::choiceKey('[5, 3]'));
        $this->assertSame('', AnswerIntegrity::choiceKey(''));
        $this->assertSame('', AnswerIntegrity::choiceKey(null));
    }

    /** 10 questions, right answer "1" each; 12 learners. */
    private function quiz(array $override): array
    {
        $choices = [];
        $correct = [];
        for ($q = 1; $q <= 10; $q++) {
            $correct[$q] = '1';
            for ($s = 1; $s <= 12; $s++) {
                $choices[$q][$s] = $override[$s][$q] ?? '1';
            }
        }
        return [$choices, $correct];
    }

    public function testTheSameUnusualWrongAnswersAreFlagged(): void
    {
        // learners 1 and 2 share four wrong answers nobody else chose
        $wrong = [2 => '3', 4 => '2', 6 => '4', 9 => '3'];
        [$choices, $correct] = $this->quiz([1 => $wrong, 2 => $wrong, 3 => [5 => '2']]);
        $pairs = AnswerIntegrity::sameWrongPairs($choices, $correct);
        $this->assertCount(1, $pairs);
        $this->assertSame([1, 2], [$pairs[0]['a'], $pairs[0]['b']]);
        $this->assertSame([2, 4, 6, 9], $pairs[0]['questions']);
    }

    public function testACommonMistakeIsNotASign(): void
    {
        // half the class chose the same wrong option on the same questions: a misconception
        $wrong = [2 => '3', 4 => '2', 6 => '4'];
        [$choices, $correct] = $this->quiz(array_fill(1, 6, $wrong));
        $this->assertSame([], AnswerIntegrity::sameWrongPairs($choices, $correct));
    }

    public function testAFewSharedSlipsAmongManyMistakesAreNotASign(): void
    {
        // they share 3 wrong answers, but each got 9 wrong, mostly different ones
        $a = [1 => '2', 2 => '3', 3 => '4', 4 => '2', 5 => '3', 6 => '4', 7 => '2', 8 => '3', 9 => '4'];
        $b = [1 => '2', 2 => '3', 3 => '4', 4 => '3', 5 => '4', 6 => '2', 7 => '3', 8 => '4', 9 => '2'];
        [$choices, $correct] = $this->quiz([1 => $a, 2 => $b]);
        $this->assertSame([], AnswerIntegrity::sameWrongPairs($choices, $correct));
    }

    public function testLuckAloneInABigClassIsNotFlagged(): void
    {
        // 45 learners guessing at random on 5 four-option questions: many pairs share wrong answers by chance
        mt_srand(7);
        $choices = [];
        $correct = [];
        for ($q = 1; $q <= 5; $q++) {
            $correct[$q] = '1';
            for ($s = 1; $s <= 45; $s++) {
                $choices[$q][$s] = (string) mt_rand(1, 4);
            }
        }
        $this->assertSame([], AnswerIntegrity::sameWrongPairs($choices, $correct));
    }

    public function testCopiedMistakesStandOutInARealClass(): void
    {
        // 40 learners, 10 questions, most right and mistakes spread out; learner 2 copied the whole
        // script of learner 1, who got 6 wrong
        mt_srand(11);
        $choices = [];
        $correct = [];
        for ($q = 1; $q <= 10; $q++) {
            $correct[$q] = '1';
            for ($s = 1; $s <= 40; $s++) {
                $choices[$q][$s] = mt_rand(1, 100) <= 70 ? '1' : (string) mt_rand(2, 4);
            }
        }
        foreach ([1 => '3', 2 => '4', 4 => '2', 5 => '3', 7 => '4', 9 => '2'] as $q => $k) {
            $choices[$q][1] = $k;
        }
        for ($q = 1; $q <= 10; $q++) {
            $choices[$q][2] = $choices[$q][1];
        }
        $pairs = array_values(array_filter(AnswerIntegrity::sameWrongPairs($choices, $correct), static fn ($p) => $p['a'] === 1 && $p['b'] === 2));
        $this->assertCount(1, $pairs);
    }

    public function testShortQuizzesAreNotJudged(): void
    {
        $choices = [1 => [1 => '2', 2 => '2'], 2 => [1 => '3', 2 => '3'], 3 => [1 => '2', 2 => '2']];
        $this->assertSame([], AnswerIntegrity::sameWrongPairs($choices, [1 => '1', 2 => '1', 3 => '1']));
    }

    public function testTypedAnswersAlikeLeavesTheQuestionOut(): void
    {
        $q = 'Explain how the heart pumps blood around the body';
        $copied = '<p>The heart pumps blood around the body because the muscles of the ventricles contract strongly and push blood into the arteries while valves stop it flowing back.</p>';
        $same = 'The heart pumps blood around the body because the muscles of the ventricles contract strongly and push blood into the arteries, while valves stop it flowing back!';
        $own = 'Blood moves since cardiac muscle squeezes rhythmically; one-way valves keep it going forward through vessels to every organ.';
        $this->assertGreaterThanOrEqual(90, AnswerIntegrity::percentAlike($copied, $same, $q));
        $this->assertLessThan(10, AnswerIntegrity::percentAlike($copied, $own, $q));
    }
}
