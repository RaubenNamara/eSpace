<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ChallengeService;
use eSpace\App\Services\ClassHealthService;
use eSpace\App\Services\PracticeService;

/**
 * "Teach next": what a teacher should do this week, from what learners did. The learners falling
 * behind come from the early-warning list, which the page asks for itself.
 *
 * GET  /teacher/teach-next
 * POST /teacher/lost-pages/{pageId}/taught   the page was taught again: clear its "I'm lost" marks
 */
class TeachNextController extends Controller
{
    private function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    public function index(): void
    {
        $db = $this->db();
        $tid = (int) $this->getCurrentUserId();

        // Pages learners said they are lost on - a number, never names
        $stmt = $db->prepare(
            "SELECT l.page_id, l.topic_id, et.title AS topic, s.name AS subject, COUNT(*) AS lost,
                    (SELECT COUNT(*) FROM enote_page_views v WHERE v.page_id = l.page_id) AS readers,
                    (SELECT COUNT(*) FROM enote_pages p2 WHERE p2.topic_id = l.topic_id AND p2.is_active = 1 AND p2.deleted_at IS NULL
                        AND (p2.order_number < ep.order_number OR (p2.order_number = ep.order_number AND p2.id <= ep.id))) AS page_number,
                    COALESCE(c.name, et.class_group_name) AS class_name, c.stream_name
             FROM enote_page_lost l
             INNER JOIN enote_pages ep ON ep.id = l.page_id AND ep.is_active = 1 AND ep.deleted_at IS NULL
             INNER JOIN enote_topics et ON et.id = l.topic_id AND et.deleted_at IS NULL AND et.teacher_id = ?
             LEFT JOIN subjects s ON s.id = et.subject_id
             LEFT JOIN classes c ON c.id = et.class_id
             WHERE l.cleared_at IS NULL AND l.created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
             GROUP BY l.page_id, l.topic_id, et.title, s.name, ep.order_number, ep.id, c.name, c.stream_name, et.class_group_name
             ORDER BY lost DESC, MAX(l.created_at) DESC LIMIT 12"
        );
        $stmt->execute([$tid]);
        $lost = array_map(fn ($r) => [
            'page_id' => (int) $r['page_id'],
            'topic_id' => (int) $r['topic_id'],
            'topic' => $r['topic'],
            'subject' => $r['subject'],
            'page' => (int) $r['page_number'],
            'lost' => (int) $r['lost'],
            'readers' => max((int) $r['readers'], (int) $r['lost']),
            'class_label' => trim($r['class_name'] . ($r['stream_name'] ? ' ' . $r['stream_name'] : '')),
        ], $stmt->fetchAll());

        // Questions most of the class got wrong, in work marked in the last 45 days
        $stmt = $db->prepare(
            "SELECT q.id, q.question_text, a.id AS assignment_id, a.title, s.name AS subject, COUNT(*) AS answers,
                    AVG(LEAST(100, COALESCE(qm.marks_awarded, an.manual_mark, an.auto_mark) / q.marks * 100)) AS average
             FROM assignments a
             INNER JOIN subjects s ON s.id = a.subject_id
             INNER JOIN assignment_submissions sb ON sb.assignment_id = a.id AND sb.deleted_at IS NULL AND sb.status IN ('graded', 'returned')
                    AND sb.marked_at >= DATE_SUB(NOW(), INTERVAL 45 DAY)
             INNER JOIN assignment_questions q ON q.assignment_id = a.id AND q.deleted_at IS NULL AND q.marks > 0
             LEFT JOIN assignment_answers an ON an.submission_id = sb.id AND an.question_id = q.id
             LEFT JOIN question_marks qm ON qm.submission_id = sb.id AND qm.question_id = q.id
             WHERE a.teacher_id = ? AND a.deleted_at IS NULL AND COALESCE(qm.marks_awarded, an.manual_mark, an.auto_mark) IS NOT NULL
             GROUP BY q.id, q.question_text, a.id, a.title, s.name
             HAVING answers >= 3 AND average < 50
             ORDER BY average, answers DESC LIMIT 6"
        );
        $stmt->execute([$tid]);
        $hard = array_map(fn ($r) => [
            'question_id' => (int) $r['id'],
            'text' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $r['question_text']), ENT_QUOTES, 'UTF-8'))), 0, 180),
            'assignment_id' => (int) $r['assignment_id'],
            'title' => $r['title'],
            'subject' => $r['subject'],
            'answers' => (int) $r['answers'],
            'average' => (int) round((float) $r['average']),
        ], $stmt->fetchAll());

        // Work waiting to be marked, oldest first
        $stmt = $db->prepare(
            "SELECT a.id, a.title, s.name AS subject, COUNT(*) AS waiting, DATEDIFF(NOW(), MIN(sb.submitted_at)) AS days
             FROM assignment_submissions sb
             INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL AND a.teacher_id = ?
             INNER JOIN subjects s ON s.id = a.subject_id
             WHERE sb.deleted_at IS NULL AND sb.status IN ('submitted', 'marking')
             GROUP BY a.id, a.title, s.name ORDER BY MIN(sb.submitted_at) IS NULL, MIN(sb.submitted_at)"
        );
        $stmt->execute([$tid]);
        $marking = array_map(fn ($r) => ['assignment_id' => (int) $r['id'], 'title' => $r['title'], 'subject' => $r['subject'], 'waiting' => (int) $r['waiting'], 'days' => (int) $r['days']], $stmt->fetchAll());

        // Questions students wrote, waiting for this teacher's department
        $departments = array_map('intval', $this->teacherDepartmentIds());
        $toCheck = 0;
        if ($departments) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM practice_items p INNER JOIN subjects s ON s.id = p.subject_id WHERE p.status = 'pending' AND p.deleted_at IS NULL AND s.department_id IN (" . PracticeService::in($departments) . ")");
            $stmt->execute($departments);
            $toCheck = (int) $stmt->fetchColumn();
        }

        // The class challenge, for the levels they teach where somebody has played
        $challenge = [];
        $classIds = ClassHealthService::teacherClassIds($db, $tid);
        if ($classIds) {
            $stmt = $db->prepare("SELECT DISTINCT name FROM classes WHERE id IN (" . PracticeService::in($classIds) . ") ORDER BY name");
            $stmt->execute($classIds);
            foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $level) {
                $table = ChallengeService::standings($db, $level, ChallengeService::week());
                if (array_sum(array_column($table, 'played'))) {
                    $challenge[] = ['level' => $level, 'table' => array_slice($table, 0, 3)];
                }
            }
        }

        // Learners helping each other in this teacher's subjects and classes
        $helping = [];
        if ($departments && $classIds) {
            $stmt = $db->prepare(
                "SELECT r.id, r.topic, s.name AS subject, r.status, CONCAT(a.first_name, ' ', a.last_name) AS asker, CONCAT(h.first_name, ' ', h.last_name) AS helper, DATEDIFF(NOW(), r.created_at) AS days
                 FROM peer_help_requests r INNER JOIN subjects s ON s.id = r.subject_id
                 INNER JOIN students a ON a.id = r.student_id LEFT JOIN students h ON h.id = r.helper_id
                 WHERE s.department_id IN (" . PracticeService::in($departments) . ") AND r.class_id IN (" . PracticeService::in($classIds) . ")
                   AND r.status <> 'closed' AND r.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
                 ORDER BY r.status = 'open' DESC, r.id DESC LIMIT 8"
            );
            $stmt->execute(array_merge($departments, array_map('intval', $classIds)));
            $helping = array_map(fn ($r) => ['id' => (int) $r['id'], 'topic' => $r['topic'], 'subject' => $r['subject'], 'status' => $r['status'], 'asker' => $r['asker'], 'helper' => $r['helper'], 'days' => (int) $r['days']], $stmt->fetchAll());
        }

        $this->success([
            'helping' => $helping,
            'lost' => $lost,
            'hard' => $hard,
            'marking' => array_slice($marking, 0, 6),
            'marking_total' => array_sum(array_column($marking, 'waiting')),
            'to_check' => $toCheck,
            'challenge' => $challenge,
        ]);
    }

    public function taught($pageId): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE enote_page_lost l INNER JOIN enote_topics et ON et.id = l.topic_id AND et.teacher_id = ?
             SET l.cleared_at = NOW() WHERE l.page_id = ? AND l.cleared_at IS NULL"
        );
        $stmt->execute([(int) $this->getCurrentUserId(), (int) $pageId]);
        $this->success(['cleared' => $stmt->rowCount()]);
    }
}
