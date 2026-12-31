<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ChallengeService;
use eSpace\App\Services\PracticeService;

/**
 * The weekly class challenge (rules in ChallengeService). One go a week; it can be left and
 * finished later the same week.
 *
 * GET  /student/challenge          this week's table, last week's, and my go
 * POST /student/challenge/start    my questions (the same ones when I come back)
 * POST /student/challenge/answer   { key, option_ids }
 */
class ChallengeController extends Controller
{
    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    private static function mine(?array $e): ?array
    {
        return $e ? [
            'answered' => count(json_decode($e['answers'], true) ?: []),
            'right' => (int) $e['right_count'],
            'total' => (int) $e['total'],
            'finished' => (bool) $e['finished_at'],
        ] : null;
    }

    public function index(): void
    {
        $db = $this->getDb();
        $studentId = (int) $this->getCurrentUserId();
        $class = PracticeService::classOf($db, $studentId);
        if (!$class) {
            $this->success(['class_id' => null, 'level' => null, 'table' => [], 'last' => [], 'mine' => null, 'can_play' => false, 'ends' => null]);
            return;
        }
        $this->success([
            'class_id' => (int) $class['id'],
            'level' => $class['name'],
            'table' => ChallengeService::standings($db, $class['name'], ChallengeService::week()),
            'last' => array_values(array_filter(ChallengeService::standings($db, $class['name'], ChallengeService::week(1)), fn ($r) => $r['played'] > 0)),
            'mine' => self::mine(ChallengeService::entry($db, $studentId, ChallengeService::week())),
            'can_play' => count(PracticeService::pool($db, $studentId)) >= ChallengeService::FEWEST,
            'days_left' => 8 - (int) PracticeService::day()->format('N'),
        ]);
    }

    public function start(): void
    {
        $db = $this->getDb();
        $studentId = (int) $this->getCurrentUserId();
        $week = ChallengeService::week();
        $entry = ChallengeService::entry($db, $studentId, $week);
        if (!$entry) {
            $class = PracticeService::classOf($db, $studentId);
            $keys = ChallengeService::pick(PracticeService::pool($db, $studentId));
            if (!$class || count($keys) < ChallengeService::FEWEST) {
                $this->error('There are not enough questions for your challenge yet.', 409);
                return;
            }
            // IGNORE: two taps at once still make one go
            $db->prepare("INSERT IGNORE INTO challenge_entries (week_start, student_id, class_id, cards, answers, total) VALUES (?, ?, ?, ?, '{}', ?)")
                ->execute([$week, $studentId, (int) $class['id'], json_encode($keys), count($keys)]);
            $entry = ChallengeService::entry($db, $studentId, $week);
        }
        $left = array_values(array_diff(json_decode($entry['cards'], true) ?: [], array_keys(json_decode($entry['answers'], true) ?: [])));
        $this->success(['cards' => PracticeService::cards($db, $left), 'mine' => self::mine($entry)]);
    }

    public function answer(): void
    {
        $db = $this->getDb();
        $studentId = (int) $this->getCurrentUserId();
        $key = (string) (is_scalar($k = $this->input('key', '')) ? $k : '');
        $db->beginTransaction();
        try {
            // locked, so the same question can't be answered twice at once
            $stmt = $db->prepare("SELECT * FROM challenge_entries WHERE student_id = ? AND week_start = ? FOR UPDATE");
            $stmt->execute([$studentId, ChallengeService::week()]);
            $entry = $stmt->fetch();
            $answers = $entry ? (json_decode($entry['answers'], true) ?: []) : [];
            if (!$entry || !in_array($key, json_decode($entry['cards'], true) ?: [], true) || isset($answers[$key])) {
                $db->rollBack();
                $this->error($entry ? 'You have already answered that one.' : 'Start this week\'s challenge first.', 409);
                return;
            }
            $marked = PracticeService::check($db, $key, $this->input('option_ids', []));
            if (!$marked) {
                $db->rollBack();
                $this->error('Pick an answer', 422);
                return;
            }
            $answers[$key] = $marked['right'] ? 1 : 0;
            $done = count($answers) >= (int) $entry['total'];
            $db->prepare("UPDATE challenge_entries SET answers = ?, right_count = ?, finished_at = " . ($done ? 'NOW()' : 'NULL') . " WHERE id = ?")
                ->execute([json_encode($answers), array_sum($answers), (int) $entry['id']]);
            // what was missed goes to the mistakes book and comes back in the Daily 5
            PracticeService::record($db, $studentId, $key, $marked['right']);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        if ($done) {
            \eSpace\App\Services\RewardService::recordLearningDay($studentId);
        }
        $this->success([
            'right' => $marked['right'],
            'correct_option_ids' => $marked['correct'],
            'why' => $marked['why'],
            'mine' => ['answered' => count($answers), 'right' => array_sum($answers), 'total' => (int) $entry['total'], 'finished' => $done],
        ]);
    }
}
