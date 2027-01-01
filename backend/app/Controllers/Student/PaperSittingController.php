<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\PaperSitting;

/**
 * A written Item Bank paper against the clock (Services\PaperSitting). The clock is the server's:
 * answers that arrive after it runs out are not taken.
 *
 * GET  /student/itembank/{id}/sitting          the paper in numbers, a sitting still running, past results
 * POST /student/itembank/{id}/sitting          { minutes }   start (or carry on with the one running)
 * PUT  /student/paper-sittings/{id}            { answers }   keep the answers so far
 * POST /student/paper-sittings/{id}/finish     { answers }   stop the clock; the right answers and guides
 * PUT  /student/paper-sittings/{id}/marks      { marks }     the student's own marks for written answers
 * GET  /student/paper-sittings/{id}            a finished sitting, to look at again
 */
class PaperSittingController extends Controller
{
    private function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    private function paper(int $id): ?array
    {
        $sid = (int) $this->getCurrentUserId();
        $stmt = $this->db()->prepare(
            "SELECT q.id, q.question_text AS title, s.name AS subject FROM item_bank_questions q LEFT JOIN subjects s ON s.id = q.subject_id
             WHERE q.id = :id AND q.question_type = 'paper' AND " . ItemBankController::visibilityClause()
        );
        $stmt->execute(['id' => $id, 'student_id' => $sid, 'student_id_te' => $sid]);
        $p = $stmt->fetch();
        return $p ? ['id' => (int) $p['id'], 'title' => html_entity_decode((string) $p['title'], ENT_QUOTES, 'UTF-8'), 'subject' => $p['subject']] : null;
    }

    private function sitting(int $id): ?array
    {
        $stmt = $this->db()->prepare("SELECT * FROM paper_sittings WHERE id = ? AND student_id = ?");
        $stmt->execute([$id, (int) $this->getCurrentUserId()]);
        return $stmt->fetch() ?: null;
    }

    public function show($id): void
    {
        $paper = $this->paper((int) $id);
        if (!$paper) {
            $this->notFound('Paper not found');
            return;
        }
        $pages = PaperSitting::pages($this->db(), $paper['id']);
        $sid = (int) $this->getCurrentUserId();
        $open = PaperSitting::open($this->db(), $sid, $paper['id']);
        $stmt = $this->db()->prepare("SELECT id, finished_at, minutes, got, total FROM paper_sittings WHERE student_id = ? AND item_id = ? AND finished_at IS NOT NULL ORDER BY id DESC LIMIT 5");
        $stmt->execute([$sid, $paper['id']]);
        $this->success([
            'paper' => $paper,
            'questions' => count(array_filter($pages, fn ($p) => $p['answer_type'] !== 'none')),
            'total' => array_sum(array_map([PaperSitting::class, 'worth'], $pages)),
            'minutes' => PaperSitting::minutes($pages),
            'running' => $open ? $this->running($open, $pages) : null,
            'past' => array_map(fn ($r) => ['id' => (int) $r['id'], 'on' => $r['finished_at'], 'got' => $r['got'] !== null ? (float) $r['got'] : null, 'total' => (float) $r['total']], $stmt->fetchAll()),
        ]);
    }

    private function running(array $s, array $pages): array
    {
        return [
            'id' => (int) $s['id'],
            'seconds_left' => PaperSitting::secondsLeft($s),
            'answers' => (object) (json_decode((string) $s['answers'], true) ?: []),
            'pages' => array_map(fn ($p) => array_diff_key($p, ['correct' => 1, 'model_answer' => 1]), $pages),
        ];
    }

    public function start($id): void
    {
        $paper = $this->paper((int) $id);
        $pages = $paper ? PaperSitting::pages($this->db(), $paper['id']) : [];
        if (!array_filter($pages, fn ($p) => $p['answer_type'] !== 'none')) {
            $this->notFound('There are no questions to answer in this paper');
            return;
        }
        $sid = (int) $this->getCurrentUserId();
        $s = PaperSitting::open($this->db(), $sid, $paper['id']);
        if (!$s) {
            $minutes = max(5, min(240, (int) $this->input('minutes', 0) ?: PaperSitting::minutes($pages)));
            $this->db()->prepare("INSERT INTO paper_sittings (student_id, item_id, minutes, started_at, total) VALUES (?, ?, ?, NOW(), ?)")
                ->execute([$sid, $paper['id'], $minutes, array_sum(array_map([PaperSitting::class, 'worth'], $pages))]);
            $s = $this->sitting((int) $this->db()->lastInsertId());
        }
        $this->success($this->running($s, $pages));
    }

    public function save($id): void
    {
        $s = $this->sitting((int) $id);
        if (!$s || $s['finished_at']) {
            $this->notFound('That paper is finished');
            return;
        }
        $this->success(['saved' => PaperSitting::keep($this->db(), $s, $this->input('answers')), 'seconds_left' => PaperSitting::secondsLeft($s)]);
    }

    public function finish($id): void
    {
        $s = $this->sitting((int) $id);
        if (!$s) {
            $this->notFound('Not found');
            return;
        }
        if (!$s['finished_at']) {
            PaperSitting::keep($this->db(), $s, $this->input('answers'));
            PaperSitting::finish($this->db(), $this->sitting((int) $id));
            \eSpace\App\Services\RewardService::recordLearningDay((int) $this->getCurrentUserId());
        }
        $this->review($id);
    }

    public function marks($id): void
    {
        $s = $this->sitting((int) $id);
        if (!$s || !$s['finished_at']) {
            $this->notFound('Not found');
            return;
        }
        PaperSitting::ownMarks($this->db(), $s, $this->input('marks'));
        $this->review($id);
    }

    public function review($id): void
    {
        $s = $this->sitting((int) $id);
        if (!$s || !$s['finished_at']) {
            $this->notFound('Not found');
            return;
        }
        $stmt = $this->db()->prepare("SELECT q.question_text AS title, s.name AS subject FROM item_bank_questions q LEFT JOIN subjects s ON s.id = q.subject_id WHERE q.id = ?");
        $stmt->execute([(int) $s['item_id']]);
        $p = $stmt->fetch() ?: ['title' => '', 'subject' => null];
        $answers = json_decode((string) $s['answers'], true) ?: [];
        $marks = json_decode((string) $s['marks'], true) ?: [];
        $this->success([
            'id' => (int) $s['id'],
            'paper' => ['id' => (int) $s['item_id'], 'title' => html_entity_decode((string) $p['title'], ENT_QUOTES, 'UTF-8'), 'subject' => $p['subject']],
            'got' => $s['got'] !== null ? (float) $s['got'] : null,
            'total' => (float) $s['total'],
            'pages' => array_map(fn ($q) => $q + ['worth' => PaperSitting::worth($q), 'answer' => $answers[$q['id']] ?? null, 'mark' => $marks[$q['id']] ?? null,
                'own' => PaperSitting::right($q, $answers[$q['id']] ?? null) === null && PaperSitting::answered($answers[$q['id']] ?? null)], PaperSitting::pages($this->db(), (int) $s['item_id'])),
        ]);
    }
}
