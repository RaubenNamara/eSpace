<?php

declare(strict_types=1);

namespace Tests;

use eSpace\App\Support\MarkChangeLog;
use eSpace\App\Utils\ExamFairness;
use PHPUnit\Framework\TestCase;

final class ExamFairnessTest extends TestCase
{
    private function scripts(array $minutes, array $percents): array
    {
        $out = [];
        foreach ($minutes as $i => $m) {
            $out[$i + 1] = ['minutes' => $m, 'percent' => $percents[$i]];
        }
        return $out;
    }

    public function testAVeryQuickHighMarkIsFlagged(): void
    {
        $flags = ExamFairness::tooFast($this->scripts([40, 38, 42, 35, 45, 6], [60, 55, 70, 50, 65, 90]));
        $this->assertSame([6], array_keys($flags));
        $this->assertSame(90, $flags[6]['percent']);
        $this->assertEqualsWithDelta(39.0, $flags[6]['median'], 0.01);
    }

    public function testAQuickLowMarkIsNotFlagged(): void
    {
        $this->assertSame([], ExamFairness::tooFast($this->scripts([40, 38, 42, 35, 45, 6], [60, 55, 70, 50, 65, 30])));
    }

    public function testAShortQuizOrFewScriptsSayNothing(): void
    {
        // usual time 3 minutes: a quick quiz
        $this->assertSame([], ExamFairness::tooFast($this->scripts([3, 3, 4, 2, 3, 0.5], [80, 80, 80, 80, 80, 100])));
        // only four scripts
        $this->assertSame([], ExamFairness::tooFast($this->scripts([40, 38, 42, 3], [60, 55, 70, 95])));
    }

    public function testOneDeviceForSeveralLearners(): void
    {
        $t = 1_700_000_000;
        $flags = ExamFairness::sharedDevices([
            10 => ['student_id' => 1, 'name' => 'Amina', 'device' => 'aaa', 'at' => $t],
            11 => ['student_id' => 2, 'name' => 'Brian', 'device' => 'aaa', 'at' => $t + 120],
            12 => ['student_id' => 3, 'name' => 'Carol', 'device' => 'bbb', 'at' => $t],
            13 => ['student_id' => 4, 'name' => 'Dan', 'device' => null, 'at' => $t],
            14 => ['student_id' => 4, 'name' => 'Dan', 'device' => 'ccc', 'at' => $t],
            15 => ['student_id' => 4, 'name' => 'Dan', 'device' => 'ccc', 'at' => $t + 60],
        ]);
        $this->assertSame([10, 11], array_keys($flags));
        $this->assertSame('Brian', $flags[10][0]['student_name']);
        $this->assertSame(2, $flags[10][0]['minutes_apart']);
    }

    public function testSignedInElsewhereDuringTheAttempt(): void
    {
        $script = ['start' => 1000, 'end' => 5000, 'device' => 'mine', 'ip' => '1.1.1.1'];
        $this->assertNull(ExamFairness::otherPlaces($script, [
            ['at' => 1500, 'device' => 'mine', 'ip' => '2.2.2.2'],   // same device, new address: fine
            ['at' => 6000, 'device' => 'other', 'ip' => '3.3.3.3'],  // after handing in
            ['at' => 500, 'device' => 'other', 'ip' => '3.3.3.3'],   // before starting
        ]));
        $sign = ExamFairness::otherPlaces($script, [
            ['at' => 3000, 'device' => 'other', 'ip' => '1.1.1.1'],
            ['at' => 2000, 'device' => null, 'ip' => '9.9.9.9'],      // older row: the address decides
        ]);
        $this->assertSame(['count' => 2, 'first_at' => 2000], $sign);
        $this->assertNull(ExamFairness::otherPlaces(['start' => null, 'end' => 5000, 'device' => 'x', 'ip' => null], [['at' => 3000, 'device' => 'y', 'ip' => null]]));
    }

    public function testMedian(): void
    {
        $this->assertSame(2.5, ExamFairness::median([4, 1, 3, 2]));
        $this->assertSame(3.0, ExamFairness::median([5, 1, 3]));
    }

    public function testAMarkChangeIsToTheHundredth(): void
    {
        $this->assertFalse(MarkChangeLog::changed('12.00', '12'));
        $this->assertTrue(MarkChangeLog::changed('12.00', '13.50'));
        $this->assertTrue(MarkChangeLog::changed(null, '4'));
        $this->assertFalse(MarkChangeLog::changed(null, null));
    }
}
