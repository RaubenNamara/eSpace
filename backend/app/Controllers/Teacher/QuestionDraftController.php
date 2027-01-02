<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\AiEngine;
use eSpace\App\Services\AiQuestionDraftService;
use eSpace\App\Services\PracticeService;

/**
 * Questions drafted from an eNote by the school's own AI. The teacher reads each one, corrects or
 * drops it, and publishes the good ones through POST /teacher/made-by-us like any of their own.
 *
 * GET  /teacher/question-drafts/topics
 * POST /teacher/question-drafts          { topic_id }      hands the work over; tickets to look with
 * GET  /teacher/question-drafts/result   ?topic_id&ticket  waits a little for one ticket's questions
 */
class QuestionDraftController extends Controller
{
    private function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** eNotes of the teacher's departments that have pages to ask about */
    private function find(?int $id = null): array
    {
        $ids = array_map('intval', $this->teacherDepartmentIds()) ?: [0];
        $tid = (int) $this->getCurrentUserId();
        $stmt = $this->db()->prepare(
            "SELECT et.id, et.title, et.subject_id, s.name AS subject, COALESCE(c.name, et.class_group_name) AS class_name, et.teacher_id,
                    (SELECT COUNT(*) FROM enote_pages p WHERE p.topic_id = et.id AND p.is_active = 1 AND p.deleted_at IS NULL) AS pages,
                    (SELECT COUNT(*) FROM practice_items i WHERE i.subject_id = et.subject_id AND i.class_name = COALESCE(c.name, et.class_group_name) AND i.status = 'approved' AND i.deleted_at IS NULL) AS have
             FROM enote_topics et
             INNER JOIN subjects s ON s.id = et.subject_id
             LEFT JOIN classes c ON c.id = et.class_id
             WHERE et.deleted_at IS NULL AND (et.teacher_id = ? OR (et.status = 'published' AND s.department_id IN (" . PracticeService::in($ids) . ")))
               AND COALESCE(c.name, et.class_group_name) IS NOT NULL" . ($id ? ' AND et.id = ?' : '') . "
             HAVING pages > 0 ORDER BY et.teacher_id = ? DESC, et.updated_at DESC LIMIT 300"
        );
        $stmt->execute(array_merge([$tid], $ids, $id ? [$id] : [], [$tid]));
        return $stmt->fetchAll();
    }

    private function ready(): bool
    {
        return empty($_SESSION['demo']) && AiEngine::isConfigured();
    }

    public function topics(): void
    {
        $this->success([
            'available' => $this->ready(),
            'topics' => array_map(fn ($t) => ['id' => (int) $t['id'], 'title' => $t['title'], 'subject_id' => (int) $t['subject_id'], 'subject' => $t['subject'],
                'class_name' => $t['class_name'], 'pages' => (int) $t['pages'], 'have' => (int) $t['have'], 'mine' => (int) $t['teacher_id'] === (int) $this->getCurrentUserId()], $this->ready() ? $this->find() : []),
        ]);
    }

    public function start(): void
    {
        if (!$this->ready()) {
            $this->error('The AI is not available now. You can still write questions yourself.', 422);
            return;
        }
        $topic = $this->find(max(1, (int) $this->input('topic_id', 0)))[0] ?? null;
        if (!$topic) {
            $this->notFound('eNote not found');
            return;
        }
        $db = $this->db();
        $stmt = $db->prepare('SELECT content FROM enote_pages WHERE topic_id = ? AND is_active = 1 AND deleted_at IS NULL ORDER BY order_number, id');
        $stmt->execute([(int) $topic['id']]);
        $pieces = AiQuestionDraftService::pieces($stmt->fetchAll(\PDO::FETCH_COLUMN));
        if (!$pieces) {
            $this->error('This eNote has too few words to write questions from. Pictures and videos cannot be read.', 422);
            return;
        }
        $stmt = $db->prepare("SELECT title FROM practice_items WHERE subject_id = ? AND class_name = ? AND kind = 'question' AND deleted_at IS NULL ORDER BY id DESC LIMIT 12");
        $stmt->execute([(int) $topic['subject_id'], $topic['class_name']]);
        $avoid = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        session_write_close();
        try {
            $ai = new AiQuestionDraftService();
            $group = 'drafts:' . bin2hex(random_bytes(8));
            $tickets = array_map(fn ($p) => AiEngine::ticket($ai->start($topic['subject'], $topic['class_name'], $topic['title'], $p, $avoid, $group), $this->purpose((int) $topic['id'])), $pieces);
        } catch (\RuntimeException $e) {
            error_log('Question drafts: ' . $e->getMessage());
            $this->error('The AI is not available now. Try again in a few minutes.', 422);
            return;
        }
        $this->success(['tickets' => $tickets]);
    }

    public function result(): void
    {
        $job = AiEngine::opened($this->query('ticket'), $this->purpose((int) $this->query('topic_id', 0)));
        if ($job === null) {
            $this->notFound('Not found');
            return;
        }
        session_write_close();
        try {
            $r = AiEngine::result($job, 15);
        } catch (\RuntimeException $e) {
            error_log('Question drafts: ' . $e->getMessage());
            $r = ['state' => 'failed', 'ahead' => 0, 'text' => null];
        }
        $questions = $r['state'] === 'done' ? AiQuestionDraftService::clean((string) $r['text']) : [];
        $this->success(['state' => $r['state'] === 'done' && !$questions ? 'failed' : $r['state'], 'ahead' => (int) $r['ahead'], 'questions' => $questions]);
    }

    private function purpose(int $topicId): string
    {
        return 'drafts:' . $this->getCurrentUserId() . ":{$topicId}";
    }
}
