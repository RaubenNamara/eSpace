<?php

declare(strict_types=1);

use eSpace\App\Controllers\PracticeItemController;
use eSpace\App\Services\ChallengeService;
use eSpace\App\Services\PracticeService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Revise: when a question comes back, the class challenge's points, and what students write */
final class ReviseTest extends TestCase
{
    public function testAMissedQuestionStartsAgainAndAKnownOneMovesOn(): void
    {
        self::assertSame(1, PracticeService::nextBox(4, false));
        self::assertSame(2, PracticeService::nextBox(1, true));
        self::assertSame(3, PracticeService::nextBox(2, true));
        self::assertSame(5, PracticeService::nextBox(5, true));
    }

    public function testCardKeys(): void
    {
        self::assertSame(['assessment', 12], PracticeService::parse('a12'));
        self::assertSame(['practice', 7], PracticeService::parse(PracticeService::key('practice', 7)));
        foreach (['', 'a', 'a0', 'x5', '12', 'a1 OR 1=1', "a1\n2"] as $bad) {
            self::assertNull(PracticeService::parse($bad), $bad);
        }
    }

    public function testTheChallengeGoesRoundTheSubjects(): void
    {
        $pool = [];
        foreach (range(1, 40) as $i) {
            $pool["a$i"] = ['subject_id' => $i <= 36 ? 1 : 2, 'pct' => null];
        }
        $picked = ChallengeService::pick($pool);
        self::assertCount(ChallengeService::CARDS, $picked);
        self::assertSame($picked, array_values(array_unique($picked)));
        self::assertCount(4, array_filter($picked, fn ($k) => $pool[$k]['subject_id'] === 2));
        self::assertCount(2, ChallengeService::pick(array_slice($pool, 0, 2)));
        self::assertSame([], ChallengeService::pick([]));
    }

    public function testPointsAreSharedOverTheWholeClass(): void
    {
        // one learner with full marks in a class of 40 does not beat a class where many played
        self::assertSame(2.5, ChallengeService::points(100, 40));
        self::assertSame(30.0, ChallengeService::points(20 * 60, 40));
        self::assertSame(0.0, ChallengeService::points(0, 0));
        self::assertSame(100.0, ChallengeService::points(500, 4));
    }

    public function testEqualPointsShareAPlace(): void
    {
        $r = ChallengeService::rank([['label' => 'S.1 B', 'points' => 10.0], ['label' => 'S.1 C', 'points' => 5.0], ['label' => 'S.1 A', 'points' => 10.0]]);
        self::assertSame([['S.1 A', 1], ['S.1 B', 1], ['S.1 C', 3]], array_map(fn ($x) => [$x['label'], $x['place']], $r));
    }

    public static function bad(): array
    {
        $q = ['kind' => 'question', 'title' => 'What is the unit of force?', 'options' => ['Newton', 'Joule'], 'correct_option' => 1];
        return [
            'no question' => [['title' => ''] + $q],
            'one answer' => [['options' => ['Newton', ' ']] + $q],
            'same answers' => [['options' => ['Newton', 'newton ']] + $q],
            'none right' => [['correct_option' => 0] + $q],
            'an empty one is right' => [['options' => ['Newton', 'Joule', ''], 'correct_option' => 3] + $q],
            'answers are not a list' => [['options' => 'Newton'] + $q],
            'too long' => [['title' => str_repeat('a', 401)] + $q],
            'short explanation' => [['kind' => 'explanation', 'title' => 'Forces', 'body' => 'Push.']],
        ];
    }

    #[DataProvider('bad')]
    public function testWhatCannotBeSent(array $in): void
    {
        self::assertNotNull(PracticeItemController::clean($in)[1]);
    }

    public function testAnEmptyAnswerInTheMiddleDoesNotMoveTheRightOne(): void
    {
        [$f, $wrong] = PracticeItemController::clean(['kind' => 'question', 'title' => 'What is the unit of force?', 'options' => ['Joule', '', 'Newton'], 'correct_option' => 3]);
        self::assertNull($wrong);
        self::assertSame(['Joule', 'Newton'], json_decode($f['options'], true));
        self::assertSame(2, $f['correct_option']);
    }
}
