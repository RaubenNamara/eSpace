<?php

declare(strict_types=1);

namespace eSpace\Tests;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\VirtualLabService;
use PHPUnit\Framework\TestCase;

/** What every answer goes through (Controllers\Controller), and who may mark a Virtual Lab practical */
final class ControllerSafetyTest extends TestCase
{
    public function testMessagesThatNameTheDatabaseOrOurFilesAreHidden(): void
    {
        $this->assertTrue(Controller::namesInternals("Failed to save: SQLSTATE[42S22]: Unknown column 'name'"));
        $this->assertTrue(Controller::namesInternals('Error in C:\\xampp\\app\\Thing.php on line 4'));
        $this->assertFalse(Controller::namesInternals('Choose the learners who should redo it'));
    }

    public function testDownloadedListsCannotCarryFormulas(): void
    {
        $this->assertSame("'=HYPERLINK(\"http://x\")", Controller::csvCell('=HYPERLINK("http://x")'));
        $this->assertSame("'@SUM(A1)", Controller::csvCell('@SUM(A1)'));
        $this->assertSame("'-cmd|x", Controller::csvCell('-cmd|x'));
        foreach (['Nakato Mary', '-5', '+256 700 123456', '-2.5%', '', 12, null] as $plain) {
            $this->assertSame($plain, Controller::csvCell($plain));
        }
    }

    public function testOnlyTheTeacherWhoSetAPracticalMarksIt(): void
    {
        $this->assertTrue(VirtualLabService::mayMark(['teacher_id' => 7, 'department_id' => 5], 7, 1));
        $this->assertFalse(VirtualLabService::mayMark(['teacher_id' => 7, 'department_id' => 5], 8, 5));
    }

    public function testAPracticalTheAdminPublishedIsMarkedByItsDepartment(): void
    {
        $this->assertTrue(VirtualLabService::mayMark(['teacher_id' => null, 'department_id' => 5], 8, 5));
        $this->assertFalse(VirtualLabService::mayMark(['teacher_id' => null, 'department_id' => 5], 8, 6));
        $this->assertFalse(VirtualLabService::mayMark(['teacher_id' => null, 'department_id' => 5], 8, null));
    }
}
