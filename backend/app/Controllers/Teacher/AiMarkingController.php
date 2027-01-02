<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\AiEngine;
use eSpace\App\Services\AiMarking;
use eSpace\App\Services\AiMarkingService;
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
            'available' => (new AiMarkingService())->isConfigured(),
            'allowed' => (int) $a['ai_marking'] === 1,
            'owner' => $mine === null,
            'questions' => $questions,
            'can_read' => AiEngine::isConfigured(),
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
        // marked a moment ago in the same run (a long script takes several requests)
        $skip = array_map('intval', array_filter((array) $this->input('skip', []), 'is_numeric'));
        if ($skip) {
            $only = array_values(array_diff($only ?? array_keys(AiMarking::questions($db, (int) $a['id'])), $skip));
        }

        // the AI takes some seconds: the teacher's other pages must not wait for it
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        @set_time_limit(150);
        try {
            $ai = new AiMarkingService();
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
        // more is still being marked: the page asks again, and finds it
        $this->success($result + ['working' => $ai->unfinished]);
    }

    // ---- Photos and scans: the school's own AI writes out what the learner wrote, the teacher checks it ----

    private const MAX_FILE = 12_000_000;

    /** The script and its photo answers this teacher may have read: [submission, question id => answer], or null (already answered) */
    private function photoAnswers(): ?array
    {
        [$a, $mine] = $this->assessment();
        if (!$a) {
            return null;
        }
        $db = Database::getInstance();
        if (!AiMarking::ready($db) || (int) $a['ai_marking'] !== 1) {
            $this->forbidden('The teacher who set this assessment has not allowed the AI to mark it');
            return null;
        }
        $stmt = $db->prepare('SELECT * FROM assignment_submissions WHERE id = ? AND assignment_id = ? AND deleted_at IS NULL');
        $stmt->execute([(int) $this->routeParam('submissionId'), (int) $a['id']]);
        $submission = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$submission) {
            $this->notFound('Script not found');
            return null;
        }
        $answers = AiMarking::answers($db, (int) $submission['id']);
        $out = [];
        foreach (AiMarking::questions($db, (int) $a['id']) as $qid => $q) {
            if (!AiMarking::markable($q) || ($mine !== null && !in_array($qid, $mine, true))) {
                continue;
            }
            foreach ($q['parts'] as $p) {
                if (!empty($answers[$p['id']]['files'])) {
                    $out[$p['id']] = $answers[$p['id']] + ['label' => "Q{$q['number']}{$p['label']}", 'root' => $qid];
                }
            }
        }
        return [$submission, $out];
    }

    private function purpose(int $submissionId, int $questionId, string $hash): string
    {
        return "read:{$submissionId}:{$questionId}:{$hash}";
    }

    /** GET .../readings  what was read on each photo answer, to check beside the photo */
    public function readings(): void
    {
        $got = $this->photoAnswers();
        if (!$got) {
            return;
        }
        $stmt = Database::getInstance()->prepare('SELECT question_id, files, body, checked_by FROM answer_readings WHERE submission_id = ?');
        $stmt->execute([(int) $got[0]['id']]);
        $rows = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'question_id');
        $this->success(['answers' => array_map(fn ($qid, $a) => [
            'question_id' => $qid, 'root_id' => $a['root'], 'label' => $a['label'], 'files' => $a['files'],
            'body' => !empty($a['read']) ? $rows[$qid]['body'] : null, 'checked' => !empty($a['read']) && $rows[$qid]['checked_by'] !== null,
        ], array_keys($got[1]), $got[1])]);
    }

    /** POST .../read  { question_id? }  hands the photos not read yet to the AI; tickets to look with */
    public function read(): void
    {
        $got = $this->photoAnswers();
        if (!$got) {
            return;
        }
        if (!AiEngine::isConfigured()) {
            $this->error('Photos can only be read by the school\'s own AI, and it is not set up on this server', 422);
            return;
        }
        $only = (int) $this->input('question_id', 0);
        session_write_close();
        $work = [];
        $left = [];
        $group = 'read:' . bin2hex(random_bytes(8));
        foreach ($got[1] as $qid => $a) {
            if (!empty($a['read']) || ($only && $a['root'] !== $only)) {
                continue;
            }
            $tickets = [];
            foreach (array_values($a['files']) as $n => $f) {
                $path = self::file($f);
                if ($path === null) {
                    $left[] = ['label' => $a['label'], 'reason' => 'file'];
                    continue 2;
                }
                try {
                    $r = AiEngine::read((string) file_get_contents($path), $group);
                } catch (\RuntimeException $e) {
                    error_log('Reading a photo answer: ' . $e->getMessage());
                    if (!str_contains($e->getMessage(), '422')) {
                        $this->error('The AI is busy just now. Please try again in a few minutes.', 422);
                        return;
                    }
                    $left[] = ['label' => $a['label'], 'reason' => 'file'];
                    continue 2;
                }
                if ($r['of'] > $r['pages']) {
                    $left[] = ['label' => $a['label'], 'reason' => 'long'];
                    continue 2;
                }
                $tickets[] = AiEngine::ticket($r['id'], $this->purpose((int) $got[0]['id'], $qid, $a['hash'] . $n));
            }
            $work[] = ['question_id' => $qid, 'label' => $a['label'], 'tickets' => $tickets];
        }
        $this->success(['work' => $work, 'left' => $left]);
    }

    /** POST .../read/{questionId}  { tickets }  waits a little; keeps the words when every page is read */
    public function readResult(): void
    {
        $got = $this->photoAnswers();
        if (!$got) {
            return;
        }
        $qid = (int) $this->routeParam('questionId');
        $a = $got[1][$qid] ?? null;
        $tickets = $this->input('tickets');
        $jobs = $a && is_array($tickets) ? array_map(fn ($t, $n) => AiEngine::opened($t, $this->purpose((int) $got[0]['id'], $qid, $a['hash'] . $n)), $tickets, array_keys($tickets)) : [];
        if (!$a || count($jobs) !== count($a['files']) || in_array(null, $jobs, true)) {
            $this->notFound('Not found');
            return;
        }
        session_write_close();
        $text = [];
        $until = microtime(true) + 15;
        foreach (array_unique($jobs) as $job) { // the same photo twice is read once
            try {
                $r = AiEngine::result($job, (int) max(0, $until - microtime(true)));
            } catch (\RuntimeException $e) {
                error_log('Reading a photo answer: ' . $e->getMessage());
                $r = ['state' => 'failed', 'ahead' => 0];
            }
            if ($r['state'] !== 'done') {
                $this->success(['state' => $r['state'], 'ahead' => (int) $r['ahead']]);
                return;
            }
            $text[] = AiMarking::read((string) $r['text']);
        }
        $body = trim(implode("\n", array_filter($text)));
        if ($body === '') {
            $this->success(['state' => 'blank']);
            return;
        }
        $this->keepReading((int) $got[0]['id'], $qid, $a['hash'], $body, null);
        $this->success(['state' => 'done', 'body' => $body]);
    }

    /** PUT .../readings/{questionId}  { body }  the teacher's correction */
    public function correctReading(): void
    {
        $got = $this->photoAnswers();
        if (!$got) {
            return;
        }
        $qid = (int) $this->routeParam('questionId');
        $body = mb_substr(trim(is_scalar($b = $this->input('body', '')) ? (string) $b : ''), 0, 20000);
        if (!isset($got[1][$qid]) || $body === '') {
            $this->error('Write what the learner wrote', 422);
            return;
        }
        $this->keepReading((int) $got[0]['id'], $qid, $got[1][$qid]['hash'], $body, $this->teacherId());
        $this->success(['body' => $body]);
    }

    private function keepReading(int $submissionId, int $questionId, string $hash, string $body, ?int $by): void
    {
        Database::getInstance()->prepare(
            'INSERT INTO answer_readings (submission_id, question_id, files, body, checked_by) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE files = VALUES(files), body = VALUES(body), checked_by = VALUES(checked_by), created_at = NOW()'
        )->execute([$submissionId, $questionId, $hash, $body, $by]);
    }

    /** An uploaded file's place on the disk, or null when it is missing or too big to read */
    private static function file(string $path): ?string
    {
        if (!str_starts_with($path, '/uploads/') || str_contains($path, '..')) {
            return null;
        }
        $full = __DIR__ . '/../../../public' . $path;
        return is_file($full) && filesize($full) <= self::MAX_FILE ? $full : null;
    }
}
