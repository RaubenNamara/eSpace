<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ChatService;
use eSpace\App\Services\NotificationService;
use eSpace\App\Support\StudentAccess;

/**
 * Students helping students. One who does well in a subject may offer to help in it; one who is
 * stuck asks; a helper from the same class takes it and the two talk in Chats, where teachers and the
 * super admin see what they always see. Until somebody accepts, no names are shown.
 *
 * GET  /student/helpers                          what I can help in, who is asking, what I asked
 * PUT  /student/helpers/subjects/{id}            { on }
 * POST /student/helpers/requests                 { page_id } or { subject_id, topic }
 * POST /student/helpers/requests/{id}/accept|helped|close
 */
class PeerHelpController extends Controller
{
    /** Good enough to help: this average, over at least this many pieces of returned work */
    public const FROM = 70;
    private const PIECES = 2;
    private const MAX_OPEN = 3;
    private const DAYS = 14;
    /** classmates and topics helped => the badge */
    private const BADGES = [1 => ['bronze', 'Helping hand'], 5 => ['silver', 'Class helper'], 15 => ['gold', 'Class teacher']];

    private function db(): \PDO
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** Helping ends in a chat, so it needs what a chat with a classmate needs */
    private function allowed(): bool
    {
        $sid = (int) $this->getCurrentUserId();
        return StudentAccess::allows($this->db(), $sid, 'can_use_chat', true) && StudentAccess::allows($this->db(), $sid, 'can_view_classmates', true);
    }

    private function good(int $sid): array
    {
        $stmt = $this->db()->prepare(
            "SELECT s.id, s.name, AVG(sb.percentage) AS average, EXISTS (SELECT 1 FROM peer_helpers h WHERE h.student_id = ? AND h.subject_id = s.id) AS is_on
             FROM assignment_submissions sb
             INNER JOIN assignments a ON a.id = sb.assignment_id AND a.deleted_at IS NULL
             INNER JOIN subjects s ON s.id = a.subject_id AND s.deleted_at IS NULL
             WHERE sb.student_id = ? AND sb.deleted_at IS NULL AND sb.status = 'returned' AND sb.percentage IS NOT NULL
               AND EXISTS (SELECT 1 FROM student_department_enrollments e WHERE e.student_id = sb.student_id AND e.department_id = s.department_id AND e.status = 'active' AND e.deleted_at IS NULL)
             GROUP BY s.id, s.name HAVING COUNT(*) >= " . self::PIECES . ' AND average >= ' . self::FROM . ' ORDER BY s.name'
        );
        $stmt->execute([$sid, $sid]);
        return array_map(fn ($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'average' => (int) round((float) $r['average']), 'on' => (bool) $r['is_on']], $stmt->fetchAll());
    }

    /** SQL: request `r` is one student :me may take - same class and subject, offered, still good at it, not blocked */
    private function mayTake(): string
    {
        return "r.status = 'open' AND r.student_id <> :me AND r.created_at >= DATE_SUB(NOW(), INTERVAL " . self::DAYS . " DAY)
            AND EXISTS (SELECT 1 FROM peer_helpers h WHERE h.student_id = :me2 AND h.subject_id = r.subject_id)
            AND EXISTS (SELECT 1 FROM student_department_enrollments e WHERE e.student_id = :me3 AND e.class_id = r.class_id AND e.department_id = s.department_id AND e.status = 'active' AND e.deleted_at IS NULL)
            AND NOT EXISTS (SELECT 1 FROM chat_blocks b WHERE b.blocker_role = 'student' AND b.blocked_role = 'student'
                 AND ((b.blocker_id = r.student_id AND b.blocked_id = :me4) OR (b.blocker_id = :me5 AND b.blocked_id = r.student_id)))";
    }

    public function index(): void
    {
        $sid = (int) $this->getCurrentUserId();
        $allowed = $this->allowed();
        $good = $allowed ? $this->good($sid) : [];
        $on = array_column(array_filter($good, fn ($g) => $g['on']), 'id');
        $db = $this->db();
        $asking = [];
        if ($on) {
            $stmt = $db->prepare("SELECT r.id, r.topic, r.subject_id, s.name AS subject, r.created_at FROM peer_help_requests r INNER JOIN subjects s ON s.id = r.subject_id WHERE " . $this->mayTake() . ' ORDER BY r.id LIMIT 20');
            $stmt->execute(['me' => $sid, 'me2' => $sid, 'me3' => $sid, 'me4' => $sid, 'me5' => $sid]);
            $asking = array_values(array_filter($stmt->fetchAll(), fn ($r) => in_array((int) $r['subject_id'], $on, true)));
        }
        $name = fn ($t) => "CONCAT($t.first_name, ' ', LEFT($t.last_name, 1), '.')";
        $stmt = $db->prepare(
            "SELECT r.id, r.topic, s.name AS subject, r.status, r.created_at, r.student_id = ? AS is_mine, CASE WHEN r.helper_id IS NULL THEN NULL WHEN r.student_id = ? THEN {$name('h')} ELSE {$name('a')} END AS other
             FROM peer_help_requests r INNER JOIN subjects s ON s.id = r.subject_id
             INNER JOIN students a ON a.id = r.student_id LEFT JOIN students h ON h.id = r.helper_id
             WHERE (r.student_id = ? OR r.helper_id = ?) AND ((r.status = 'open' AND r.created_at >= DATE_SUB(NOW(), INTERVAL " . self::DAYS . " DAY)) OR r.status = 'accepted' OR (r.status = 'helped' AND r.closed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)))
             ORDER BY r.status = 'helped', r.id DESC LIMIT 40"
        );
        $stmt->execute([$sid, $sid, $sid, $sid]);
        $rows = array_map(fn ($r) => ['id' => (int) $r['id'], 'topic' => $r['topic'], 'subject' => $r['subject'], 'status' => $r['status'], 'with' => $r['other'], 'mine' => (bool) $r['is_mine']], $stmt->fetchAll());
        $subjects = $db->prepare(
            "SELECT DISTINCT s.id, s.name FROM student_department_enrollments e INNER JOIN subjects s ON s.department_id = e.department_id AND s.deleted_at IS NULL
             WHERE e.student_id = ? AND e.status = 'active' AND e.deleted_at IS NULL ORDER BY s.name"
        );
        $subjects->execute([$sid]);
        $this->success([
            'allowed' => $allowed,
            'from' => self::FROM,
            'can_help' => $good,
            'asking' => array_map(fn ($r) => ['id' => (int) $r['id'], 'topic' => $r['topic'], 'subject' => $r['subject']], $asking),
            'mine' => array_values(array_filter($rows, fn ($r) => $r['mine'])),
            'helping' => array_values(array_filter($rows, fn ($r) => !$r['mine'])),
            'helped' => $this->helped($sid),
            'subjects' => array_map(fn ($s) => ['id' => (int) $s['id'], 'name' => $s['name']], $subjects->fetchAll()),
        ]);
    }

    /** Different classmates and topics this student has helped with */
    private function helped(int $sid): int
    {
        $stmt = $this->db()->prepare("SELECT COUNT(DISTINCT student_id, topic) FROM peer_help_requests WHERE helper_id = ? AND status = 'helped'");
        $stmt->execute([$sid]);
        return (int) $stmt->fetchColumn();
    }

    public function offer($id): void
    {
        $sid = (int) $this->getCurrentUserId();
        $on = filter_var($this->input('on', true), FILTER_VALIDATE_BOOLEAN);
        if ($on && (!$this->allowed() || !in_array((int) $id, array_column($this->good($sid), 'id'), true))) {
            $this->error('You can offer to help in a subject once your average in it is ' . self::FROM . '% or more.', 422);
            return;
        }
        $this->db()->prepare($on ? 'INSERT IGNORE INTO peer_helpers (student_id, subject_id) VALUES (?, ?)' : 'DELETE FROM peer_helpers WHERE student_id = ? AND subject_id = ?')->execute([$sid, (int) $id]);
        $this->success(['on' => $on]);
    }

    public function ask(): void
    {
        $sid = (int) $this->getCurrentUserId();
        if (!$this->allowed()) {
            $this->error('Chats with classmates are off for your account. Ask your teacher instead.', 403);
            return;
        }
        $db = $this->db();
        $pageId = (int) $this->input('page_id', 0);
        $subjectId = (int) $this->input('subject_id', 0);
        $topic = mb_substr(trim((string) (is_scalar($t = $this->input('topic', '')) ? $t : '')), 0, 200);
        if ($pageId) {
            $stmt = $db->prepare("SELECT et.subject_id, et.title FROM enote_pages ep INNER JOIN enote_topics et ON et.id = ep.topic_id WHERE ep.id = :p AND " . ENoteController::visibilityClause());
            $stmt->execute(['p' => $pageId, 'student_id' => $sid, 'student_id_te' => $sid]);
            $p = $stmt->fetch();
            [$subjectId, $topic] = $p ? [(int) $p['subject_id'], mb_substr((string) $p['title'], 0, 200)] : [0, ''];
        }
        $stmt = $db->prepare(
            "SELECT e.class_id, s.name FROM student_department_enrollments e INNER JOIN subjects s ON s.department_id = e.department_id
             WHERE e.student_id = ? AND s.id = ? AND e.status = 'active' AND e.deleted_at IS NULL LIMIT 1"
        );
        $stmt->execute([$sid, $subjectId]);
        $in = $stmt->fetch();
        if (!$in || mb_strlen($topic) < 3) {
            $this->error($in ? 'Say what you are stuck on.' : 'Choose one of your subjects.', 422);
            return;
        }
        $stmt = $db->prepare("SELECT id, subject_id, topic FROM peer_help_requests WHERE student_id = ? AND (status = 'accepted' OR (status = 'open' AND created_at >= DATE_SUB(NOW(), INTERVAL " . self::DAYS . ' DAY)))');
        $stmt->execute([$sid]);
        $open = $stmt->fetchAll();
        foreach ($open as $o) {
            if ((int) $o['subject_id'] === $subjectId && $o['topic'] === $topic) {
                $this->success(['id' => (int) $o['id'], 'helpers' => null]);
                return;
            }
        }
        if (count($open) >= self::MAX_OPEN) {
            $this->error('You already have ' . self::MAX_OPEN . ' requests waiting. Close one first.', 429);
            return;
        }
        $db->prepare('INSERT INTO peer_help_requests (student_id, subject_id, class_id, topic, page_id) VALUES (?, ?, ?, ?, ?)')->execute([$sid, $subjectId, (int) $in['class_id'], $topic, $pageId ?: null]);
        $id = (int) $db->lastInsertId();

        // Tell those who offered, without a name
        $stmt = $db->prepare(
            "SELECT h.student_id FROM peer_helpers h INNER JOIN subjects s ON s.id = h.subject_id INNER JOIN students st ON st.id = h.student_id AND st.deleted_at IS NULL
             INNER JOIN student_department_enrollments e ON e.student_id = h.student_id AND e.class_id = ? AND e.department_id = s.department_id AND e.status = 'active' AND e.deleted_at IS NULL
             WHERE h.subject_id = ? AND h.student_id <> ?
               AND NOT EXISTS (SELECT 1 FROM chat_blocks b WHERE b.blocker_role = 'student' AND b.blocked_role = 'student' AND ((b.blocker_id = ? AND b.blocked_id = h.student_id) OR (b.blocker_id = h.student_id AND b.blocked_id = ?)))"
        );
        $stmt->execute([(int) $in['class_id'], $subjectId, $sid, $sid, $sid]);
        $helpers = array_unique(array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));
        foreach (array_slice($helpers, 0, 20) as $h) {
            (new NotificationService())->notify($h, 'student', 'peer_help', 'A classmate needs help', "{$in['name']}: {$topic}. Can you explain it?", ['link' => '/student/helpers']);
        }
        $this->success(['id' => $id, 'helpers' => count($helpers)]);
    }

    public function act($id, $what): void
    {
        $sid = (int) $this->getCurrentUserId();
        $db = $this->db();
        $stmt = $db->prepare('SELECT r.*, s.name AS subject FROM peer_help_requests r INNER JOIN subjects s ON s.id = r.subject_id WHERE r.id = ?');
        $stmt->execute([(int) $id]);
        $r = $stmt->fetch();
        if ($what === 'accept') {
            $stmt = $db->prepare('SELECT 1 FROM peer_help_requests r INNER JOIN subjects s ON s.id = r.subject_id WHERE r.id = :id AND ' . $this->mayTake());
            $stmt->execute(['id' => (int) $id, 'me' => $sid, 'me2' => $sid, 'me3' => $sid, 'me4' => $sid, 'me5' => $sid]);
            $ok = $r && $this->allowed() && $stmt->fetchColumn();
            if ($ok) {
                $upd = $db->prepare("UPDATE peer_help_requests SET helper_id = ?, status = 'accepted', accepted_at = NOW() WHERE id = ? AND status = 'open'");
                $upd->execute([$sid, (int) $id]);
                $ok = $upd->rowCount() === 1;
            }
            if (!$ok) {
                $this->error('Somebody else is helping already, or it was closed.', 409);
                return;
            }
            $chat = (new ChatService())->findOrCreateDirectConversation($sid, 'student', (int) $r['student_id'], 'student');
            $this->tell((int) $r['student_id'], $sid, 'will help you', "{$r['topic']}. Open Chats to talk.", "/student/chat?conversation={$chat}");
            $this->success(['conversation_id' => $chat]);
            return;
        }
        // the one who asked says it helped; either may end it
        $asker = $r && (int) $r['student_id'] === $sid;
        $helper = $r && (int) $r['helper_id'] === $sid;
        if ($what === 'chat' && ($asker || $helper) && $r['status'] === 'accepted') {
            $this->success(['conversation_id' => (new ChatService())->findOrCreateDirectConversation($sid, 'student', (int) ($asker ? $r['helper_id'] : $r['student_id']), 'student')]);
            return;
        }
        if ($what === 'helped' && $asker && $r['status'] === 'accepted') {
            $db->prepare("UPDATE peer_help_requests SET status = 'helped', closed_at = NOW() WHERE id = ?")->execute([(int) $id]);
            $this->tell((int) $r['helper_id'], $sid, 'says you helped', "{$r['topic']}. Thank you for teaching a classmate!", '/student/helpers');
            $this->badge((int) $r['helper_id'], (int) $r['class_id']);
            $this->success(['status' => 'helped']);
            return;
        }
        if ($what === 'close' && (($asker && in_array($r['status'], ['open', 'accepted'], true)) || ($helper && $r['status'] === 'accepted'))) {
            // a helper who can't after all gives it back, so somebody else can take it
            $db->prepare($asker ? "UPDATE peer_help_requests SET status = 'closed', closed_at = NOW() WHERE id = ?" : "UPDATE peer_help_requests SET status = 'open', helper_id = NULL, accepted_at = NULL WHERE id = ?")->execute([(int) $id]);
            $this->success(['status' => $asker ? 'closed' : 'open']);
            return;
        }
        $this->notFound('Not found');
    }

    private function tell(int $to, int $from, string $did, string $message, string $link): void
    {
        $stmt = $this->db()->prepare("SELECT CONCAT(first_name, ' ', LEFT(last_name, 1), '.') FROM students WHERE id = ?");
        $stmt->execute([$from]);
        (new NotificationService())->notify($to, 'student', 'peer_help', $stmt->fetchColumn() . ' ' . $did, $message, ['link' => $link]);
    }

    private function badge(int $helper, int $classId): void
    {
        [$type, $title] = self::BADGES[$this->helped($helper)] ?? [null, null];
        $term = $this->db()->query('SELECT t.id, y.name FROM terms t LEFT JOIN academic_years y ON y.id = t.academic_year_id WHERE t.is_current = 1 LIMIT 1')->fetch();
        if (!$type || !$term) {
            return;
        }
        $stmt = $this->db()->prepare("SELECT 1 FROM student_awards WHERE student_id = ? AND category = 'helper' AND award_title = ?");
        $stmt->execute([$helper, $title]);
        if (!$stmt->fetchColumn()) {
            $this->db()->prepare(
                "INSERT INTO student_awards (student_id, badge_type, award_title, category, class_id, term_id, academic_year, award_source, status) VALUES (?, ?, ?, 'helper', ?, ?, ?, 'automatic', 'active')"
            )->execute([$helper, $type, $title, $classId, (int) $term['id'], mb_substr((string) $term['name'], 0, 20)]);
        }
    }
}
