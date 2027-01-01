<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ChallengeService;
use eSpace\App\Services\ExamPlan;
use eSpace\App\Services\PracticeService;

/**
 * Daily Revision ("Daily 5") and the mistakes book. The cards and when they come back are
 * PracticeService's: closed or returned choice questions, and approved questions by classmates and
 * teachers. Finishing the five keeps a daily streak.
 *
 * GET  /student/today              the dashboard's Today card: the five, the streak, mistakes, the challenge
 * GET  /student/revision           today's cards, streak   (?more=1 five more, ?from=mistakes the ones got wrong)
 * POST /student/revision/answer    { key, option_ids: [] }
 * POST /student/revision/finish    { right, total }
 * GET  /student/mistakes
 * POST /student/mistakes/fixed     { key, fixed }
 */
class RevisionController extends Controller
{
    private const PER_DAY = 5;
    private const PER_MISTAKES = 10;

    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** Keys in a class challenge that is started and not finished: answered there, not here first */
    private function inChallenge($db, int $studentId): array
    {
        $entry = ChallengeService::entry($db, $studentId, ChallengeService::week());
        return $entry && !$entry['finished_at'] ? (json_decode($entry['cards'], true) ?: []) : [];
    }

    /** Today's five: cards that are due, lowest box first, then new ones - weakest assessments first */
    private function five($db, int $studentId, array $pool): array
    {
        $pool = array_diff_key($pool, array_flip($this->inChallenge($db, $studentId)));
        $stmt = $db->prepare("SELECT source, question_id, due_on <= ? AS due FROM revision_cards WHERE student_id = ? ORDER BY box, due_on, RAND()");
        $stmt->execute([PracticeService::day()->format('Y-m-d'), $studentId]);
        $keys = [];
        $seen = [];
        foreach ($stmt->fetchAll() as $r) {
            $k = PracticeService::key($r['source'], (int) $r['question_id']);
            $seen[$k] = true;
            if ((int) $r['due'] && isset($pool[$k]) && count($keys) < self::PER_DAY) {
                $keys[] = $k;
            }
        }
        $fresh = array_keys(array_diff_key($pool, $seen));
        shuffle($fresh);
        usort($fresh, fn ($a, $b) => ($pool[$a]['pct'] ?? 100) <=> ($pool[$b]['pct'] ?? 100));
        return array_merge($keys, array_slice($fresh, 0, self::PER_DAY - count($keys)));
    }

    public function today(): void
    {
        $db = $this->getDb();
        $studentId = (int) $this->getCurrentUserId();
        $pool = PracticeService::pool($db, $studentId);
        $class = PracticeService::classOf($db, $studentId);
        $challenge = null;
        if ($class) {
            $entry = ChallengeService::entry($db, $studentId, ChallengeService::week());
            $table = ChallengeService::standings($db, $class['name'], ChallengeService::week());
            $mine = array_values(array_filter($table, fn ($r) => $r['class_id'] === (int) $class['id']))[0] ?? null;
            $challenge = [
                'can_play' => count($pool) >= ChallengeService::FEWEST,
                'played' => (bool) ($entry['finished_at'] ?? null),
                'label' => $mine['label'] ?? $class['name'],
                'place' => $mine && $mine['played'] ? $mine['place'] : null,
                'of' => count($table),
            ];
        }
        $mistakes = PracticeService::mistakes($db, $studentId);
        $this->success(PracticeService::streak($db, $studentId) + [
            'ready' => count($this->five($db, $studentId, $pool)),
            'mistakes' => count(array_filter($mistakes, fn ($m) => !$m['fixed'])),
            'challenge' => $challenge,
            'exam' => ExamPlan::exam($db, $studentId),
            'plan' => ExamPlan::today($db, $studentId),
        ]);
    }

    public function index(): void
    {
        $db = $this->getDb();
        $studentId = (int) $this->getCurrentUserId();
        $pool = PracticeService::pool($db, $studentId);
        $streak = PracticeService::streak($db, $studentId);
        $fromMistakes = $this->query('from') === 'mistakes';

        $keys = [];
        if ($fromMistakes) {
            $open = array_filter(PracticeService::mistakes($db, $studentId), fn ($m) => $m['practise'] && !$m['fixed']);
            $keys = array_slice(array_values(array_diff(array_column($open, 'key'), $this->inChallenge($db, $studentId))), 0, self::PER_MISTAKES);
        } elseif (!$streak['done_today'] || $this->query('more')) {
            $keys = $this->five($db, $studentId, $pool);
        }

        $stmt = $db->prepare("SELECT source, question_id, box, due_on = DATE_ADD(?, INTERVAL 1 DAY) AS tomorrow FROM revision_cards WHERE student_id = ?");
        $stmt->execute([PracticeService::day()->format('Y-m-d'), $studentId]);
        $tomorrow = $known = 0;
        foreach ($stmt->fetchAll() as $r) {
            if (isset($pool[PracticeService::key($r['source'], (int) $r['question_id'])])) {
                $tomorrow += (int) $r['tomorrow'];
                $known += (int) $r['box'] >= 4 ? 1 : 0;
            }
        }
        $this->success($streak + [
            'cards' => PracticeService::cards($db, $keys),
            'due_tomorrow' => $tomorrow,
            'known' => $known,
            'pool' => count($pool),
        ]);
    }

    public function answer(): void
    {
        $db = $this->getDb();
        $studentId = (int) $this->getCurrentUserId();
        $key = (string) (is_scalar($k = $this->input('key', '')) ? $k : '');
        if (!PracticeService::pool($db, $studentId, $key)) {
            $this->notFound('That question is not available now');
            return;
        }
        if (in_array($key, $this->inChallenge($db, $studentId), true)) {
            $this->error('This question is in your class challenge. Finish the challenge first.', 409);
            return;
        }
        $marked = PracticeService::check($db, $key, $this->input('option_ids', []));
        if (!$marked) {
            $this->error('Pick an answer', 422);
            return;
        }
        $this->success([
            'right' => $marked['right'],
            'correct_option_ids' => $marked['correct'],
            'why' => $marked['why'],
            'next_in_days' => PracticeService::record($db, $studentId, $key, $marked['right']),
        ]);
    }

    public function finish(): void
    {
        $db = $this->getDb();
        $studentId = (int) $this->getCurrentUserId();
        // The streak is for real work: something was answered in the last hours
        $stmt = $db->prepare("SELECT COUNT(*) FROM revision_cards WHERE student_id = ? AND last_seen_at >= DATE_SUB(NOW(), INTERVAL 6 HOUR)");
        $stmt->execute([$studentId]);
        if (!(int) $stmt->fetchColumn()) {
            $this->error('Answer the questions first', 422);
            return;
        }
        $total = max(0, min(10, (int) $this->input('total', 0)));
        $right = max(0, min($total, (int) $this->input('right', 0)));
        $db->prepare(
            "INSERT INTO revision_days (student_id, day, right_count, card_count) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE right_count = LEAST(255, right_count + VALUES(right_count)), card_count = LEAST(255, card_count + VALUES(card_count))"
        )->execute([$studentId, PracticeService::day()->format('Y-m-d'), $right, $total]);
        // A revision session is a learning day for the main streak too
        \eSpace\App\Services\RewardService::recordLearningDay($studentId);
        $this->success(PracticeService::streak($db, $studentId));
    }

    public function mistakes(): void
    {
        $this->success(['mistakes' => PracticeService::mistakes($this->getDb(), (int) $this->getCurrentUserId())]);
    }

    /** "I understand it now" on a written question (a choice question is fixed by getting it right) */
    public function fixed(): void
    {
        $db = $this->getDb();
        $studentId = (int) $this->getCurrentUserId();
        $key = (string) (is_scalar($k = $this->input('key', '')) ? $k : '');
        $mine = array_filter(PracticeService::mistakes($db, $studentId), fn ($m) => $m['key'] === $key && !$m['practise']);
        if (!$mine) {
            $this->notFound('That question is not in your mistakes book');
            return;
        }
        $fixed = (bool) $this->input('fixed', true);
        [$source, $id] = PracticeService::parse($key);
        PracticeService::put($db, $studentId, $source, $id, $fixed ? 5 : 1, null);
        $this->success(['fixed' => $fixed]);
    }
}
