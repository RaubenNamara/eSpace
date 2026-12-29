<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\AiMarking;
use eSpace\App\Services\GeminiMarkingService;
use eSpace\Config\Database;
use PDO;

/**
 * AI marking against the teacher's marking guides (Services\AiMarking). The teacher who set the
 * assessment allows it, and can stop it, per assessment. Once allowed, they - and a colleague they
 * share the marking with, on that colleague's questions only - can have a script marked.
 */
class AiMarkingController extends Controller
{
    private function teacherId(): int
    {
        return (int) (($_SESSION['role'] ?? null) === 'hod' ? ($_SESSION['teacher_id'] ?? 0) : ($_SESSION['user_id'] ?? 0));
    }

    /**
     * The assessment, when this teacher marks it: [assessment, null] for the teacher who set it,
     * [assessment, question ids] for a colleague, or [null, null] (already answered 404).
     */
    private function assessment(): array
    {
        $this->requireAuth();
        $this->requireRole('teacher');
        $db = Database::getInstance();
        $teacherId = $this->teacherId();
        $stmt = $db->prepare('SELECT * FROM assignments WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([(int) $this->routeParam('id')]);
        $a = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($a && $teacherId > 0) {
            if ((int) $a['teacher_id'] === $teacherId) {
                return [$a, null];
            }
            try {
                $stmt = $db->prepare('SELECT question_ids FROM assignment_markers WHERE assignment_id = ? AND teacher_id = ?');
                $stmt->execute([(int) $a['id'], $teacherId]);
                $ids = $stmt->fetchColumn();
            } catch (\PDOException $e) {
                $ids = false; // no shared marking on this database yet
            }
            if ($ids !== false) {
                return [$a, array_map('intval', json_decode((string) $ids, true) ?: [])];
            }
        }
        $this->notFound('Assessment not found');
        return [null, null];
    }

    /**
     * Whether the AI may mark this assessment, and which questions have a guide for it.
     * GET /teacher/assignments/{id}/ai-marking
     */
    public function status(): void
    {
        [$a, $mine] = $this->assessment();
        if (!$a) {
            return;
        }
        $db = Database::getInstance();
        if (!AiMarking::ready($db)) {
            $this->success(['available' => false, 'allowed' => false, 'owner' => $mine === null, 'questions' => []]);
            return;
        }
        $questions = [];
        foreach (AiMarking::questions($db, (int) $a['id']) as $qid => $q) {
            if (AiMarking::isObjective($q) || ($mine !== null && !in_array($qid, $mine, true))) {
                continue;
            }
            $questions[] = ['id' => $qid, 'number' => $q['number'], 'has_guide' => $q['has_guide'], 'markable' => AiMarking::markable($q)];
        }
        $this->success([
            'available' => (new GeminiMarkingService())->isConfigured(),
            'allowed' => (int) $a['ai_marking'] === 1,
            'owner' => $mine === null,
            'questions' => $questions,
        ]);
    }

    /**
     * Allow the AI to mark this assessment, or stop it. Only the teacher who set it.
     * PUT /teacher/assignments/{id}/ai-marking  { allowed: bool }
     */
    public function allow(): void
    {
        [$a, $mine] = $this->assessment();
        if (!$a) {
            return;
        }
        if ($mine !== null) {
            $this->forbidden('Only the teacher who set this assessment can allow the AI to mark it');
            return;
        }
        $db = Database::getInstance();
        if (!AiMarking::ready($db)) {
            $this->error('AI marking is not ready on this school yet', 503);
            return;
        }
        $allowed = filter_var($this->input('allowed'), FILTER_VALIDATE_BOOLEAN);
        if ($allowed && !array_filter(AiMarking::questions($db, (int) $a['id']), [AiMarking::class, 'markable'])) {
            $this->error('Write a marking guide on at least one written question first. The AI marks by comparing the work with it.', 422);
            return;
        }
        $db->prepare('UPDATE assignments SET ai_marking = ?, updated_at = NOW() WHERE id = ?')->execute([$allowed ? 1 : 0, (int) $a['id']]);
        $this->success(['allowed' => $allowed], $allowed ? 'The AI can now mark this assessment' : 'The AI can no longer mark this assessment');
    }

    /**
     * Mark one handed-in script (or one question of it) with the AI.
     * POST /teacher/assignments/{id}/submissions/{submissionId}/ai-mark  { question_id?: int, again?: bool }
     */
    public function mark(): void
    {
        [$a, $mine] = $this->assessment();
        if (!$a) {
            return;
        }
        $db = Database::getInstance();
        if (!AiMarking::ready($db) || (int) $a['ai_marking'] !== 1) {
            $this->forbidden('The teacher who set this assessment has not allowed the AI to mark it');
            return;
        }
        $stmt = $db->prepare('SELECT * FROM assignment_submissions WHERE id = ? AND assignment_id = ?');
        $stmt->execute([(int) $this->routeParam('submissionId'), (int) $a['id']]);
        $submission = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$submission) {
            $this->notFound('Script not found');
            return;
        }
        if (!in_array($submission['status'], ['submitted', 'marking'], true)) {
            $this->error('Only a script that is handed in and not finished can be marked by the AI', 409);
            return;
        }
        $only = $mine;
        $questionId = (int) $this->input('question_id', 0);
        if ($questionId > 0) {
            if ($mine !== null && !in_array($questionId, $mine, true)) {
                $this->forbidden('You do not mark this question');
                return;
            }
            $only = [$questionId];
        }

        // the AI takes some seconds: the teacher's other pages must not wait for it
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        @set_time_limit(150);
        try {
            $ai = new GeminiMarkingService();
            $result = AiMarking::markScript(
                $db,
                $submission,
                $only,
                filter_var($this->input('again', false), FILTER_VALIDATE_BOOLEAN),
                $this->teacherId(),
                static fn (array $context, array $items) => $ai->mark($context, $items)
            );
        } catch (\PDOException $e) {
            error_log('AI marking could not be saved: ' . $e->getMessage());
            $this->serverError('The marks could not be saved');
            return;
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 503);
            return;
        }
        $this->success($result);
    }
}
