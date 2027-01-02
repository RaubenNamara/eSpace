<?php

declare(strict_types=1);

use eSpace\App\Services\ModuleUse;
use PHPUnit\Framework\TestCase;

/** What people use: only sane counts, for the person's own menu, are kept */
final class ModuleUseTest extends TestCase
{
    public function testOnlyTheRolesOwnModulesAreCounted(): void
    {
        $line = fn (string $m) => ['module' => $m, 'visits' => 1];
        $this->assertCount(1, ModuleUse::clean([$line('/student/enotes')], 'student'));
        $this->assertSame([], ModuleUse::clean([$line('/admin/students')], 'student'));
        $this->assertCount(2, ModuleUse::clean([$line('/hod/teachers'), $line('/teacher/enotes')], 'hod'));
        $this->assertCount(1, ModuleUse::clean([$line('/admin/cases/new')], 'super_admin'));
        foreach (['/student/enotes/12', "/student/enotes\n", '/student/<b>', '', '/student/' . str_repeat('a', 80)] as $bad) {
            $this->assertSame([], ModuleUse::clean([$line($bad)], 'student'), $bad);
        }
        $this->assertSame([], ModuleUse::clean([$line('/student/enotes')], ''));
    }

    public function testADayAWeekOrAMonth(): void
    {
        $p = fn (string $span, string $date) => array_values(ModuleUse::period($span, $date, '2027-03-10')); // a Wednesday
        $this->assertSame(['2027-03-10', '2027-03-10', '2027-03-09', '2027-03-09'], $p('day', '2027-03-10'));
        $this->assertSame(['2027-03-08', '2027-03-10', '2027-03-01', '2027-03-03'], $p('week', '2027-03-10'));
        $this->assertSame(['2027-03-01', '2027-03-07', '2027-02-22', '2027-02-28'], $p('week', '2027-03-07'));
        $this->assertSame(['2027-03-01', '2027-03-10', '2027-02-01', '2027-02-10'], $p('month', '2027-03-02'));
        $this->assertSame(['2027-02-01', '2027-02-28', '2027-01-01', '2027-01-31'], $p('month', '2027-02-28'));
        // the month before can be shorter than the days gone by
        $this->assertSame(['2027-03-01', '2027-03-30', '2027-02-01', '2027-02-28'], array_values(ModuleUse::period('month', '2027-03-30', '2027-03-30')));
        foreach (['', 'x', '2027-02-31', '2030-01-01'] as $bad) {
            $this->assertSame('2027-03-10', $p('day', $bad)[0], $bad);
        }
    }

    public function testNumbersAreKeptSane(): void
    {
        $got = ModuleUse::clean([['module' => '/student/enotes', 'visits' => 9999, 'seconds' => '90', 'quick' => -4, 'errors' => ['x'], 'trouble' => 70]], 'student')[0];
        $this->assertSame([50, 90, 0, 0, 50], [$got['visits'], $got['seconds'], $got['quick'], $got['errors'], $got['trouble']]);
        $this->assertSame([], ModuleUse::clean('x', 'student'));
        $this->assertSame([], ModuleUse::clean([['module' => '/student/enotes'], 'x', null], 'student'));
        $this->assertCount(20, ModuleUse::clean(array_fill(0, 500, ['module' => '/student/enotes', 'visits' => 1]), 'student'));
    }
}
