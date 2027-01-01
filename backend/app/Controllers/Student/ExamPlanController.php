<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ExamPlan;
use eSpace\App\Services\PracticeService;

/**
 * GET  /student/exam-plan
 * POST /student/exam-plan/done   { topic_id, done }   "I studied it" on one of today's topics
 */
class ExamPlanController extends Controller
{
    public function index(): void
    {
        $this->success(ExamPlan::plan(\eSpace\Config\Database::getInstance(), (int) $this->getCurrentUserId()));
    }

    public function done(): void
    {
        $sid = (int) $this->getCurrentUserId();
        $done = filter_var($this->input('done', true), FILTER_VALIDATE_BOOLEAN);
        $key = [$sid, PracticeService::day()->format('Y-m-d'), (int) $this->input('topic_id', 0)];
        $db = \eSpace\Config\Database::getInstance();
        $stmt = $db->prepare("SELECT 1 FROM exam_plan_days WHERE student_id = ? AND day = ? AND curriculum_topic_id = ?");
        $stmt->execute($key);
        if (!$stmt->fetchColumn()) {
            $this->notFound('That topic is not in your plan for today');
            return;
        }
        $db->prepare("UPDATE exam_plan_days SET done_at = " . ($done ? 'COALESCE(done_at, NOW())' : 'NULL') . " WHERE student_id = ? AND day = ? AND curriculum_topic_id = ?")->execute($key);
        if ($done) {
            \eSpace\App\Services\RewardService::recordLearningDay($sid);
        }
        $this->success(['done' => $done]);
    }
}
