<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\AiEngine;
use eSpace\App\Services\AiSimpleEnglishService;

/**
 * Help with one eNote page: "I'm lost" (the teacher sees how many learners, never who), and the
 * page in simple English for listening - rewritten by AI once and shared by everyone who reads it.
 *
 * GET  /student/enotes/topics/{id}/lost     the pages I am lost on
 * PUT  /student/enotes/pages/{id}/lost      { lost }
 * POST /student/enotes/pages/{id}/simple    the page in simple English
 */
class PageHelpController extends Controller
{
    /** new pages one student may have rewritten in a day (ones already rewritten don't count) */
    private const DAILY = 20;

    private function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** The page, when this student may read it */
    private function page(int $pageId): ?array
    {
        $sid = (int) $this->getCurrentUserId();
        $stmt = $this->db()->prepare(
            "SELECT ep.id, ep.topic_id, ep.content, et.title AS topic FROM enote_pages ep
             INNER JOIN enote_topics et ON et.id = ep.topic_id
             WHERE ep.id = :page_id AND ep.is_active = 1 AND ep.deleted_at IS NULL AND " . ENoteController::visibilityClause()
        );
        $stmt->execute(['page_id' => $pageId, 'student_id' => $sid, 'student_id_te' => $sid]);
        return $stmt->fetch() ?: null;
    }

    public function lostPages($id): void
    {
        $stmt = $this->db()->prepare("SELECT page_id FROM enote_page_lost WHERE topic_id = ? AND student_id = ? AND cleared_at IS NULL");
        $stmt->execute([(int) $id, (int) $this->getCurrentUserId()]);
        $this->success(['pages' => array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN))]);
    }

    public function setLost($id): void
    {
        $page = $this->page((int) $id);
        if (!$page) {
            $this->notFound('Page not found');
            return;
        }
        $sid = (int) $this->getCurrentUserId();
        $lost = (bool) $this->input('lost', true);
        if ($lost) {
            $this->db()->prepare(
                "INSERT INTO enote_page_lost (page_id, student_id, topic_id) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE created_at = IF(cleared_at IS NULL, created_at, NOW()), cleared_at = NULL"
            )->execute([(int) $page['id'], $sid, (int) $page['topic_id']]);
        } else {
            $this->db()->prepare("DELETE FROM enote_page_lost WHERE page_id = ? AND student_id = ?")->execute([(int) $page['id'], $sid]);
        }
        $this->success(['lost' => $lost]);
    }

    public function simple($id): void
    {
        $page = $this->page((int) $id);
        if (!$page) {
            $this->notFound('Page not found');
            return;
        }
        $text = AiSimpleEnglishService::plain((string) $page['content']);
        if (mb_strlen($text) < 40) {
            $this->success(['text' => $text]);
            return;
        }
        $db = $this->db();
        $hash = hash('sha256', $text);
        $stmt = $db->prepare("SELECT body FROM enote_page_simple WHERE page_id = ? AND content_hash = ?");
        $stmt->execute([(int) $page['id'], $hash]);
        $body = $stmt->fetchColumn();
        if ($body !== false) {
            $this->success(['text' => $body]);
            return;
        }
        $sid = (int) $this->getCurrentUserId();
        $ai = new AiSimpleEnglishService();
        // 422, not 503: the app shows its own "Tusome is busy" for a 503
        if (!empty($_SESSION['demo']) || !$ai->isConfigured()) {
            $this->error('Simple English is not available now. You can still listen to the page as it is written.', 422);
            return;
        }
        // The page asked before and is looking again: {ticket} from the first answer
        $purpose = "simple:{$sid}:{$page['id']}:{$hash}";
        $job = AiEngine::opened($this->input('ticket'), $purpose);
        if ($job !== null) {
            session_write_close();
            try {
                $r = AiEngine::result($job, 15);
                if (in_array($r['state'], ['waiting', 'working'], true)) {
                    $this->success(['ticket' => $this->input('ticket'), 'ahead' => $r['ahead']]);
                    return;
                }
                if ($r['state'] === 'done') {
                    $this->keep((int) $page['id'], $hash, AiSimpleEnglishService::tidy((string) $r['text']), $sid);
                    return;
                }
            } catch (\RuntimeException $e) {
                error_log('Simple English: ' . $e->getMessage());
            }
            $this->error('Simple English is not available now. You can still listen to the page as it is written.', 422);
            return;
        }
        $stmt = $db->prepare("SELECT COUNT(*) FROM enote_page_simple WHERE made_by = ? AND created_at >= CURDATE()");
        $stmt->execute([$sid]);
        if ((int) $stmt->fetchColumn() >= self::DAILY) {
            $this->error('That is enough new pages for today. Listen to this one as it is written, or come back tomorrow.', 429);
            return;
        }
        session_write_close(); // the AI takes a few seconds: the student's other requests don't wait
        try {
            if (AiEngine::own()) {
                try {
                    $this->success(['ticket' => AiEngine::ticket($ai->start((string) $page['topic'], $text), $purpose), 'ahead' => 0]);
                    return;
                } catch (\RuntimeException $e) {
                    error_log('Simple English: ' . $e->getMessage()); // the spare is tried below
                }
            }
            $body = $ai->rewrite((string) $page['topic'], $text);
        } catch (\RuntimeException $e) {
            error_log('Simple English: ' . $e->getMessage());
            $this->error('Simple English is not available now. You can still listen to the page as it is written.', 422);
            return;
        }
        $this->keep((int) $page['id'], $hash, $body, $sid);
    }

    /** One copy for every student who reads the page */
    private function keep(int $pageId, string $hash, string $body, int $sid): void
    {
        $this->db()->prepare(
            "INSERT INTO enote_page_simple (page_id, content_hash, body, made_by) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE content_hash = VALUES(content_hash), body = VALUES(body), made_by = VALUES(made_by), created_at = NOW()"
        )->execute([$pageId, $hash, $body, $sid]);
        $this->success(['text' => $body]);
    }
}
