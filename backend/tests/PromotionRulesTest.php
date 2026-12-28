<?php

declare(strict_types=1);

namespace Tests;

use eSpace\App\Middleware\StandingGuard;
use eSpace\App\Services\PromotionService;
use eSpace\App\Support\StudentAccess;
use PHPUnit\Framework\TestCase;

/**
 * The year-end rules: S.1-S.3 and S.5 move up, S.4 and S.6 finish (grayed), leavers are grayed
 * by their last class, and grayed learners are read-only. The database side (moving enrolments,
 * the SMIS sync following SMIS) was checked against a copy of a school's database.
 */
final class PromotionRulesTest extends TestCase
{
    public function testClassNumbersAreReadFromTheUsualSpellings(): void
    {
        $this->assertSame(1, PromotionService::classNumber('S.1'));
        $this->assertSame(4, PromotionService::classNumber('S4'));
        $this->assertSame(6, PromotionService::classNumber(' s 6 '));
        $this->assertSame(3, PromotionService::classNumber('Senior 3'));
        $this->assertNull(PromotionService::classNumber('S.7'));
        $this->assertNull(PromotionService::classNumber('Form 2'));
        $this->assertNull(PromotionService::classNumber(null));
    }

    public function testEachClassGetsItsYearEndStep(): void
    {
        foreach (['S.1', 'S.2', 'S.3', 'S.5'] as $c) {
            $this->assertSame('up', PromotionService::stepFor($c), $c);
        }
        $this->assertSame('complete_o', PromotionService::stepFor('S.4'));
        $this->assertSame('complete_a', PromotionService::stepFor('S.6'));
        $this->assertSame('none', PromotionService::stepFor('Staff'));
    }

    public function testLeaversAreGrayedByTheirLastClass(): void
    {
        $this->assertSame('completed_a', PromotionService::standingWhenGone('S.6'));
        $this->assertSame('completed_o', PromotionService::standingWhenGone('S.4'));
        $this->assertSame('left', PromotionService::standingWhenGone('S.2'));
        $this->assertSame('left', PromotionService::standingWhenGone(null));
    }

    public function testLevels(): void
    {
        $this->assertSame('O Level', PromotionService::levelFor(4));
        $this->assertSame('A Level', PromotionService::levelFor(5));
    }

    public function testFinishedClassesStayOpenToTheLearner(): void
    {
        $sql = StudentAccess::keptEnrollmentSql('sde');
        foreach (['active', 'promoted', 'completed', 'transferred'] as $s) {
            $this->assertStringContainsString("'{$s}'", $sql);
        }
        $this->assertStringNotContainsString('withdrawn', $sql);
        $this->assertStringStartsWith('sde.status IN (', $sql);
    }

    public function testOnlyGrayedLearnersAreReadOnly(): void
    {
        $this->assertNull(StandingGuard::messageFor('active'));
        foreach (PromotionService::GRAYED as $standing) {
            $this->assertNotNull(StandingGuard::messageFor($standing), $standing);
        }
    }

    public function testTheGuardLeavesReadsAndOtherRolesAlone(): void
    {
        $session = $_SESSION ?? [];
        $server = $_SERVER;
        try {
            $_SESSION = ['role' => 'teacher', 'user_id' => 5];
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/api/teacher/assignments';
            $this->assertNull(StandingGuard::check());

            $_SESSION = ['role' => 'student', 'user_id' => 5];
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/api/student/enotes';
            $this->assertNull(StandingGuard::check());

            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/api/auth/logout';
            $this->assertNull(StandingGuard::check());
        } finally {
            $_SESSION = $session;
            $_SERVER = $server;
        }
    }
}
