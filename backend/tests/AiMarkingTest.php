<?php

declare(strict_types=1);

use eSpace\App\Services\AiMarking;
use PHPUnit\Framework\TestCase;

/** What the AI sends back is never trusted as it is: AiMarking::clean keeps marks within the question's */
final class AiMarkingTest extends TestCase
{
    private const ITEMS = ['p1' => ['max_marks' => 4.0], 'p2' => ['max_marks' => 3.0]];

    public function testMarksStayWithinTheQuestion(): void
    {
        $r = AiMarking::clean([
            ['id' => 'p1', 'marks' => 99, 'comment' => 'x', 'unsure' => false],
            ['id' => 'p2', 'marks' => -2, 'comment' => 'x', 'unsure' => false],
        ], self::ITEMS);
        $this->assertSame(4.0, $r['p1']['marks']);
        $this->assertTrue($r['p1']['unsure']);
        $this->assertSame(0.0, $r['p2']['marks']);
        $this->assertTrue($r['p2']['unsure']);
    }

    public function testMarksAreInHalves(): void
    {
        $r = AiMarking::clean([['id' => 'p1', 'marks' => 2.3, 'comment' => 'x', 'unsure' => false]], self::ITEMS);
        $this->assertSame(2.5, $r['p1']['marks']);
        $this->assertFalse($r['p1']['unsure']);
    }

    public function testUnusableResultsAreDropped(): void
    {
        $r = AiMarking::clean([
            'text',
            ['id' => 'p9', 'marks' => 1, 'comment' => 'not asked about'],
            ['id' => 'p1', 'marks' => 'full marks', 'comment' => 'x'],
            ['id' => 'p2', 'marks' => 1, 'comment' => '<b>Good</b>'],
            ['id' => 'p2', 'marks' => 3, 'comment' => 'a second time'],
        ], self::ITEMS);
        $this->assertSame(['p2'], array_keys($r));
        $this->assertSame(1.0, $r['p2']['marks']);
        $this->assertSame('Good', $r['p2']['comment']);
    }

    public function testGuideAndAnswerText(): void
    {
        $this->assertNull(AiMarking::guideText("  \n "));
        $this->assertNull(AiMarking::guideText(['x']));
        $this->assertSame('One point', AiMarking::guideText(' One point '));
        $this->assertSame("Rain & wind\nfarming", AiMarking::plain('<p>Rain &amp; wind</p><p>farming</p>'));
        $this->assertSame('', AiMarking::plain('<p>&nbsp;</p>'));
    }
}
