<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\App\Support\CallRecording;
use eSpace\App\Support\CallRules;
use eSpace\App\Support\RingFlag;
use eSpace\App\Support\Schema;
use eSpace\App\Support\StudentAccess;
use eSpace\Config\Config;
use PDO;

/**
 * Voice calls in a direct chat. The school's rules, all set by its administrators:
 *   - off until switched on, and only between the hours set there;
 *   - then staff (teachers, HODs, the super admin) may ring each other, the super admin may ring
 *     students, and a teacher and the students of their department(s) may ring each other. A teacher can
 *     turn "Students can call me" off; a student then sends a call request in the chat instead,
 *     as they do to the super admin;
 *   - two students who share a class may ring each other only where the school allows that too;
 *   - blocking someone in the chat blocks calls;
 *   - every call is logged for the administrators. Where the school records calls, both people are
 *     told before they talk, and the recording is deleted after 30 days (Support\CallRecording).
 * The sound goes from browser to browser (WebRTC). This class decides who may ring whom, keeps the
 * call's state, passes the two browsers' connection messages between them, and keeps the recording
 * one of them sends.
 *
 * The two sides of a call are 'caller' and 'callee'; $me is always ['id' => , 'role' => ], where the
 * role is student, teacher, hod (one who doesn't also teach) or ChatService::SUPER_ADMIN_ROLE. An
 * HOD who also teaches is that teacher here, whichever of the two they chat as (people()).
 */
final class CallService
{
    public const RING_SECONDS = 45;
    /** nothing heard from one side for this long: its tab, phone or network is gone */
    private const LOST_SECONDS = 60;
    /** unanswered rings to the same person before a pause */
    private const MAX_UNANSWERED = 4;
    private const UNANSWERED_MINUTES = 30;
    /** SQL: a recording this old is still kept */
    private const KEPT = 'COALESCE(c.ended_at, c.created_at) > NOW() - INTERVAL ' . CallRecording::DAYS . ' DAY';

    private PDO $db;
    private ChatService $chat;
    private ?string $school = null;

    public function __construct()
    {
        $this->chat = new ChatService();
        $this->db = $this->chat->getDb();
    }

    // ------------------------------------------------------------------ settings

    /** @return array{enabled: bool, from: string, to: string, students: bool, record: bool} */
    public function settings(): array
    {
        if (!Schema::hasColumn($this->db, 'school_settings', 'chat_calls_record')) {
            return ['enabled' => false, 'from' => '07:00', 'to' => '20:00', 'students' => false, 'record' => false];
        }
        $s = $this->db->query('SELECT chat_calls_enabled, chat_calls_from, chat_calls_to, chat_calls_students, chat_calls_record FROM school_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'enabled' => !empty($s['chat_calls_enabled']),
            'from' => CallRules::hour($s['chat_calls_from'] ?? null) ?? '07:00',
            'to' => CallRules::hour($s['chat_calls_to'] ?? null) ?? '20:00',
            'students' => !empty($s['chat_calls_students']),
            'record' => !empty($s['chat_calls_record']),
        ];
    }

    public static function hasRelay(): bool
    {
        return trim((string) Config::get('TURN_URLS', '')) !== '' && trim((string) Config::get('TURN_SECRET', '')) !== '';
    }

    public function studentsCanCall(int $teacherId): bool
    {
        $stmt = $this->db->prepare('SELECT students_can_call FROM chat_call_prefs WHERE teacher_id = ?');
        $stmt->execute([$teacherId]);
        $choice = $stmt->fetchColumn();
        return $choice === false || (bool) $choice;
    }

    public function setStudentsCanCall(int $teacherId, bool $on): void
    {
        $this->db->prepare(
            'INSERT INTO chat_call_prefs (teacher_id, students_can_call, updated_at) VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE students_can_call = VALUES(students_can_call), updated_at = NOW()'
        )->execute([$teacherId, $on ? 1 : 0]);
    }

    /** The secret name of someone's ring flag, different in every school */
    public function ringKey(int $id, string $role): string
    {
        return substr(hash_hmac('sha256', "ring|{$this->school()}|{$role}|{$id}", $this->secret()), 0, 40);
    }

    private function school(): string
    {
        return $this->school ??= (string) $this->db->query('SELECT DATABASE()')->fetchColumn();
    }

    private function recordings(): CallRecording
    {
        return new CallRecording($this->school(), $this->secret());
    }

    /** APP_KEY where it is set; otherwise made from the database password, equally private (as FileAccess) */
    private function secret(): string
    {
        $secret = (string) Config::get('APP_KEY');
        return strlen($secret) >= 16 ? $secret : 'calls|' . (string) Config::getDatabaseConfig(false)['password'];
    }

    // ------------------------------------------------------------------ who may ring whom

    /**
     * The two people of a direct chat, or [] for any other chat. chat_id and chat_role are who they
     * are in the chat; id and role who they are in a call.
     *
     * @return list<array{id: int, role: string, chat_id: int, chat_role: string}>
     */
    private function people(int $conversationId): array
    {
        $stmt = $this->db->prepare(
            "SELECT p.user_id, p.user_role, h.teacher_id FROM chat_participants p
             JOIN chat_conversations c ON c.id = p.conversation_id AND c.type = 'direct' AND c.deleted_at IS NULL
             LEFT JOIN hods h ON h.id = p.user_id AND p.user_role = 'hod'
             WHERE p.conversation_id = ?"
        );
        $stmt->execute([$conversationId]);
        $rows = array_map(fn ($r) => [
            'id' => (int) ($r['teacher_id'] ?: $r['user_id']),
            'role' => $r['teacher_id'] ? 'teacher' : $r['user_role'],
            'chat_id' => (int) $r['user_id'],
            'chat_role' => $r['user_role'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
        return count($rows) === 2 ? $rows : [];
    }

    private static function same(array $a, array $b): bool
    {
        return $a['id'] === $b['id'] && $a['role'] === $b['role'];
    }

    /** This person as they are in the chat, for its messages, blocks and notifications */
    private function inChat(int $conversationId, int $id, string $role): array
    {
        foreach ($this->people($conversationId) as $p) {
            if (self::same($p, ['id' => $id, 'role' => $role])) {
                return ['id' => $p['chat_id'], 'role' => $p['chat_role']];
            }
        }
        return ['id' => $id, 'role' => $role];
    }

    /** The role notifications and web push know someone by: the super admin is only 'admin' in chats */
    private static function noticeRole(string $chatRole): string
    {
        return $chatRole === ChatService::SUPER_ADMIN_ROLE ? 'super_admin' : $chatRole;
    }

    /**
     * The other person of a direct chat, when $me is one of its two people; null otherwise.
     *
     * @param array{id: int, role: string} $me
     * @return array{id: int, role: string, chat_id: int, chat_role: string}|null
     */
    private function other(int $conversationId, array $me): ?array
    {
        $people = $this->people($conversationId);
        if (!$people || self::same($people[0], $people[1])) {
            return null;
        }
        return self::same($people[0], $me) ? $people[1] : (self::same($people[1], $me) ? $people[0] : null);
    }

    /**
     * Whether calls exist at all between these two in this school: staff with staff, the super
     * admin with anyone, a teacher with their own students, and students who share a class.
     */
    private function mayTalk(array $a, array $b, bool $studentsAllowed): bool
    {
        if ($a['role'] === 'student' && $b['role'] === 'student') {
            return $studentsAllowed && $this->classmates($a['id'], $b['id']);
        }
        if ($a['role'] !== 'student' && $b['role'] !== 'student') {
            return $this->inUse($a) && $this->inUse($b);
        }
        [$staff, $student] = $a['role'] === 'student' ? [$b, $a] : [$a, $b];
        return match ($staff['role']) {
            'teacher' => $this->teaches($staff['id'], $student['id']),
            ChatService::SUPER_ADMIN_ROLE => $this->inUse($staff) && $this->inUse($student),
            default => false,
        };
    }

    /** The account is in use; as 'admin', only a super admin's is */
    private function inUse(array $who): bool
    {
        $sql = match ($who['role']) {
            'teacher' => 'SELECT 1 FROM teachers WHERE id = ? AND deleted_at IS NULL AND is_active = 1',
            'hod' => 'SELECT 1 FROM hods WHERE id = ? AND deleted_at IS NULL AND is_active = 1',
            'student' => 'SELECT 1 FROM students WHERE id = ? AND deleted_at IS NULL',
            ChatService::SUPER_ADMIN_ROLE => "SELECT 1 FROM users WHERE id = ? AND role = 'super_admin' AND deleted_at IS NULL AND is_active = 1",
            default => null,
        };
        if ($sql === null) {
            return false;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$who['id']]);
        return (bool) $stmt->fetchColumn();
    }

    /** The student is in one of the teacher's departments now, and both accounts are in use */
    private function teaches(int $teacherId, int $studentId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM teachers t
             JOIN student_department_enrollments e ON e.student_id = :s AND e.deleted_at IS NULL AND e.status = 'active'
             JOIN students s ON s.id = e.student_id AND s.deleted_at IS NULL
             WHERE t.id = :t AND t.deleted_at IS NULL AND t.is_active = 1
               AND (e.department_id = t.department_id OR EXISTS (
                    SELECT 1 FROM teacher_department_assignments a
                    WHERE a.teacher_id = t.id AND a.department_id = e.department_id AND a.deleted_at IS NULL))
             LIMIT 1"
        );
        $stmt->execute(['s' => $studentId, 't' => $teacherId]);
        return (bool) $stmt->fetchColumn() && StudentAccess::allows($this->db, $studentId, 'can_use_chat', true);
    }

    /** Both are in the same class of a department now, and neither has chats turned off */
    private function classmates(int $a, int $b): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM student_department_enrollments x
             JOIN student_department_enrollments y ON y.class_id = x.class_id AND y.department_id = x.department_id
                  AND y.student_id = :b AND y.deleted_at IS NULL AND y.status = 'active'
             JOIN students s ON s.id = y.student_id AND s.deleted_at IS NULL
             WHERE x.student_id = :a AND x.deleted_at IS NULL AND x.status = 'active' LIMIT 1"
        );
        $stmt->execute(['a' => $a, 'b' => $b]);
        return (bool) $stmt->fetchColumn()
            && StudentAccess::allows($this->db, $a, 'can_use_chat', true) && StudentAccess::allows($this->db, $b, 'can_use_chat', true);
    }

    /**
     * What the open chat shows: no call button at all, a working one, or one that says why not
     * (and, for a student whose teacher takes no calls, the offer to send a call request).
     *
     * @return array{show: bool, can_call: bool, can_request: bool, reason: ?string}
     */
    public function options(int $conversationId, array $me): array
    {
        $none = ['show' => false, 'can_call' => false, 'can_request' => false, 'reason' => null];
        $s = $this->settings();
        if (!$s['enabled']) {
            return $none;
        }
        $other = $this->other($conversationId, $me);
        if (!$other || !$this->mayTalk($me, $other, $s['students'])) {
            return $none;
        }
        $no = fn (string $why, bool $request = false): array => ['show' => true, 'can_call' => false, 'can_request' => $request, 'reason' => $why];
        $here = $this->inChat($conversationId, $me['id'], $me['role']);
        $block = $this->chat->blockState($conversationId, $here['id'], $here['role']);
        if ($block['blocked_by_me']) {
            return $no('You blocked this person. Unblock them to call.');
        }
        if ($block['blocked_me']) {
            return $no("You can't call this person.");
        }
        if (!CallRules::withinHours($s['from'], $s['to'])) {
            return $no('Calls are allowed from ' . CallRules::spoken($s['from']) . ' to ' . CallRules::spoken($s['to']) . '.');
        }
        if ($me['role'] === 'student' && $other['role'] === ChatService::SUPER_ADMIN_ROLE) {
            return $no('Students can ask the super admin to call them. You can send a call request.', true);
        }
        if ($me['role'] === 'student' && $other['role'] === 'teacher' && !$this->studentsCanCall($other['id'])) {
            return $no('This teacher does not take calls from students right now. You can send a call request.', true);
        }
        return ['show' => true, 'can_call' => true, 'can_request' => false, 'reason' => null];
    }

    // ------------------------------------------------------------------ a call's life

    /** @return array{call?: array, error?: string} */
    public function start(int $conversationId, array $me, string $device): array
    {
        $this->sweep();
        $can = $this->options($conversationId, $me);
        if (!$can['can_call']) {
            return ['error' => $can['reason'] ?? 'Calls are not available in this chat.'];
        }
        $callee = $this->other($conversationId, $me);

        // one at a time, so two people ringing each other can't make two calls
        $lock = 'tusome_calls_' . substr(md5($this->school()), 0, 16);
        $got = $this->db->prepare('SELECT GET_LOCK(?, 5)');
        $got->execute([$lock]);
        if ((int) $got->fetchColumn() !== 1) {
            return ['error' => 'Tusome is busy. Please try again.'];
        }
        try {
            foreach ([[$me, 'You are already in a call.'], [$callee, 'They are on another call. Try again in a few minutes.']] as [$who, $busy]) {
                $stmt = $this->db->prepare("SELECT 1 FROM chat_calls WHERE status <> 'ended' AND ((caller_id = ? AND caller_role = ?) OR (callee_id = ? AND callee_role = ?)) LIMIT 1");
                $stmt->execute([$who['id'], $who['role'], $who['id'], $who['role']]);
                if ($stmt->fetchColumn()) {
                    return ['error' => $busy];
                }
            }
            $stmt = $this->db->prepare(
                "SELECT COUNT(*) FROM chat_calls WHERE conversation_id = ? AND caller_id = ? AND caller_role = ? AND outcome IN ('missed','declined','cancelled')
                   AND created_at > NOW() - INTERVAL " . self::UNANSWERED_MINUTES . " MINUTE
                   AND id > COALESCE((SELECT MAX(x.id) FROM chat_calls x WHERE x.conversation_id = ? AND x.outcome = 'answered'), 0)"
            );
            $stmt->execute([$conversationId, $me['id'], $me['role'], $conversationId]);
            if ((int) $stmt->fetchColumn() >= self::MAX_UNANSWERED) {
                return ['error' => 'You have called several times without an answer. Send a message, or try again later.'];
            }
            $this->db->prepare(
                "INSERT INTO chat_calls (conversation_id, caller_id, caller_role, callee_id, callee_role, status, caller_device, created_at, caller_seen_at, recorded)
                 VALUES (?, ?, ?, ?, ?, 'ringing', ?, NOW(), NOW(), ?)"
            )->execute([$conversationId, $me['id'], $me['role'], $callee['id'], $callee['role'], $device, $this->settings()['record'] ? 1 : 0]);
            $id = (int) $this->db->lastInsertId();
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }

        $call = $this->find($id);
        RingFlag::set($this->ringKey($callee['id'], $callee['role']));
        try {
            WebPushService::queue(
                $callee['chat_id'], self::noticeRole($callee['chat_role']), 'Voice call', $this->chat->getUserName($me['id'], $me['role']) . ' is calling you on Tusome',
                WebPushService::urlFor('chat_call', ['conversation_id' => $conversationId], self::noticeRole($callee['chat_role'])), 'chat_call', self::RING_SECONDS
            );
        } catch (\Throwable $e) {
            error_log('Call push: ' . $e->getMessage());
        }
        return ['call' => $this->view($call, $me)];
    }

    /** What this person's Tusome should be showing: the call ringing them, if any */
    public function incoming(array $me): ?array
    {
        $this->sweep();
        $stmt = $this->db->prepare("SELECT * FROM chat_calls WHERE status = 'ringing' AND callee_id = ? AND callee_role = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$me['id'], $me['role']]);
        $call = $stmt->fetch(PDO::FETCH_ASSOC);
        return $call ? $this->view($call, $me) : null;
    }

    /** @return array{call?: array, error?: string} */
    public function answer(int $id, array $me, string $device): array
    {
        $this->sweep();
        $call = $this->mine($id, $me);
        if (!$call || self::side($call, $me) === 'caller') {
            return ['error' => 'This call has ended.'];
        }
        // only the first tab or device to answer gets the call
        $stmt = $this->db->prepare("UPDATE chat_calls SET status = 'active', callee_device = ?, answered_at = NOW(), callee_seen_at = NOW() WHERE id = ? AND status = 'ringing'");
        $stmt->execute([$device, $id]);
        if ($stmt->rowCount() !== 1) {
            return ['error' => $call['status'] === 'active' ? 'You answered this call on another device.' : 'This call has ended.'];
        }
        RingFlag::clear($this->ringKey($me['id'], $me['role']));
        return ['call' => $this->view($this->find($id), $me)];
    }

    /**
     * Pass a connection message to the other browser. False when this tab isn't in the call.
     */
    public function signal(int $id, array $me, string $device, string $kind, string $payload): bool
    {
        $call = $this->mine($id, $me);
        if (!$call || $call['status'] === 'ended' || !$this->isDevice($call, $me, $device)) {
            return false;
        }
        $n = $this->db->prepare('SELECT COUNT(*) FROM chat_call_signals WHERE call_id = ? AND from_side = ?');
        $n->execute([$id, self::side($call, $me)]);
        if ((int) $n->fetchColumn() >= 400) {
            return false;
        }
        $this->db->prepare('INSERT INTO chat_call_signals (call_id, from_side, kind, payload, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$id, self::side($call, $me), $kind, $payload]);
        return true;
    }

    /**
     * One side asks how the call stands: its state, and what the other browser sent since $after.
     * Asking also shows this side is still there. Null when it isn't this person's call.
     */
    public function poll(int $id, array $me, string $device, int $after): ?array
    {
        $call = $this->mine($id, $me);
        if (!$call) {
            return null;
        }
        $in = $this->isDevice($call, $me, $device);
        if ($in && $call['status'] !== 'ended') {
            $column = self::side($call, $me) . '_seen_at';
            $this->db->prepare("UPDATE chat_calls SET {$column} = NOW() WHERE id = ?")->execute([$id]);
        }
        $this->sweep();
        $call = $this->find($id);
        $signals = [];
        if ($in && $call['status'] !== 'ended') {
            $stmt = $this->db->prepare('SELECT id, kind, payload FROM chat_call_signals WHERE call_id = ? AND from_side = ? AND id > ? ORDER BY id LIMIT 200');
            $stmt->execute([$id, self::side($call, $me) === 'caller' ? 'callee' : 'caller', $after]);
            $signals = array_map(fn ($r) => ['id' => (int) $r['id'], 'kind' => $r['kind'], 'payload' => $r['payload']], $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        return ['call' => $this->view($call, $me), 'here' => $in, 'signals' => $signals];
    }

    /** Hang up, decline, or give up ringing. $failed: the browsers never managed to connect. */
    public function end(int $id, array $me, string $device, bool $failed): ?array
    {
        $call = $this->mine($id, $me);
        if (!$call) {
            return null;
        }
        $side = self::side($call, $me);
        // another tab of the same person can't cut a call it isn't in; anyone ringing may decline
        if ($call['status'] === 'active' && !$this->isDevice($call, $me, $device)) {
            return $this->view($call, $me);
        }
        if ($call['status'] === 'ringing') {
            $this->finish($call, $side === 'caller' ? ($failed ? 'failed' : 'cancelled') : 'declined', $side);
        } elseif ($call['status'] === 'active') {
            $this->finish($call, $failed ? 'failed' : 'answered', $side);
        }
        return $this->view($this->find($id), $me);
    }

    /** Calls nobody is keeping up: rung out, or a side that went away */
    public function sweep(): void
    {
        $rows = $this->db->query(
            "SELECT *, (status = 'ringing' AND created_at < NOW() - INTERVAL " . self::RING_SECONDS . " SECOND) AS rung_out
             FROM chat_calls
             WHERE (status = 'ringing' AND (created_at < NOW() - INTERVAL " . self::RING_SECONDS . " SECOND OR caller_seen_at < NOW() - INTERVAL 20 SECOND))
                OR (status = 'active' AND LEAST(caller_seen_at, callee_seen_at) < NOW() - INTERVAL " . self::LOST_SECONDS . " SECOND)"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $call) {
            $this->finish($call, $call['status'] === 'active' ? 'answered' : ($call['rung_out'] ? 'missed' : 'cancelled'), null);
        }
    }

    private function finish(array $call, string $outcome, ?string $by): void
    {
        $id = (int) $call['id'];
        // a call that dropped ended when it was last heard from, not when somebody noticed
        $ended = $by === null && $call['status'] === 'active' ? 'GREATEST(answered_at, LEAST(caller_seen_at, callee_seen_at))' : 'NOW()';
        $stmt = $this->db->prepare("UPDATE chat_calls SET status = 'ended', outcome = ?, ended_by = ?, ended_at = {$ended} WHERE id = ? AND status = ?");
        $stmt->execute([$outcome, $by, $id, $call['status']]);
        if ($stmt->rowCount() !== 1) {
            return; // the other side was first, or it was answered just now
        }
        $this->db->prepare('DELETE FROM chat_call_signals WHERE call_id = ?')->execute([$id]);
        $call = $this->find($id);
        [$calleeId, $calleeRole, $callerId] = [(int) $call['callee_id'], $call['callee_role'], (int) $call['caller_id']];
        RingFlag::clear($this->ringKey($calleeId, $calleeRole));

        // as they are in the chat
        $from = $this->inChat((int) $call['conversation_id'], $callerId, $call['caller_role']);
        $to = $this->inChat((int) $call['conversation_id'], $calleeId, $calleeRole);
        $this->db->prepare('INSERT INTO chat_messages (conversation_id, sender_id, sender_role, message, call_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
            ->execute([(int) $call['conversation_id'], $from['id'], $from['role'], CallRules::summary($outcome, (int) $call['seconds']), $id]);
        $this->db->prepare('UPDATE chat_conversations SET updated_at = NOW() WHERE id = ?')->execute([(int) $call['conversation_id']]);

        if (in_array($outcome, ['answered', 'declined'], true)) {
            // the person called was there: their own call isn't an unread message to them
            $this->db->prepare(
                "UPDATE chat_participants p SET p.last_read_at = NOW()
                 WHERE p.conversation_id = :c AND p.user_id = :u AND p.user_role = :r AND NOT EXISTS (
                    SELECT 1 FROM chat_messages m WHERE m.conversation_id = p.conversation_id AND (m.call_id IS NULL OR m.call_id <> :id)
                      AND NOT (m.sender_id = p.user_id AND m.sender_role = p.user_role)
                      AND m.created_at > COALESCE(p.last_read_at, '2000-01-01')" . ChatService::notDeleted($this->db, 'm') . ')'
            )->execute(['c' => (int) $call['conversation_id'], 'u' => $to['id'], 'r' => $to['role'], 'id' => $id]);
        }

        if (in_array($outcome, ['missed', 'cancelled'], true)) {
            // takes the place of the "is calling you" notification on their phone (same kind, same page)
            (new NotificationService())->notify(
                $to['id'], self::noticeRole($to['role']), 'chat_call', 'Missed voice call',
                $this->chat->getUserName($callerId, $call['caller_role']) . ' called you. Open the chat to reply.',
                ['conversation_id' => (int) $call['conversation_id']]
            );
        }
    }

    /**
     * A student asks someone they can't ring (a teacher who takes no calls, the super admin) to ring them: a message in the chat, and a
     * notification. Once an hour. Returns what to tell the student if it was not sent.
     */
    public function request(int $conversationId, array $me): ?string
    {
        $can = $this->options($conversationId, $me);
        if (!$can['can_request']) {
            return $can['can_call'] ? 'You can call them now.' : ($can['reason'] ?? 'Calls are not available in this chat.');
        }
        $stmt = $this->db->prepare("SELECT 1 FROM notifications WHERE user_id = ? AND user_role = ? AND type = 'chat_call_request' AND created_at > NOW() - INTERVAL 1 HOUR AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.conversation_id')) = ? LIMIT 1");
        $to = $this->other($conversationId, $me);
        $toRole = self::noticeRole($to['chat_role']);
        $stmt->execute([$to['chat_id'], $toRole, (string) $conversationId]);
        if ($stmt->fetchColumn()) {
            return 'You already sent a call request. Please wait for a reply.';
        }
        $this->chat->sendMessage($conversationId, $me['id'], $me['role'], 'Please call me when you have time. (Call request)', null, null);
        (new NotificationService())->notify(
            $to['chat_id'], $toRole, 'chat_call_request', 'Call request',
            $this->chat->getUserName($me['id'], $me['role']) . ' asks you to call when you have time.',
            ['conversation_id' => $conversationId]
        );
        return null;
    }

    // ------------------------------------------------------------------ the administrators' log

    /** @return array{calls: list<array>, total: int, answered: int, minutes: int} */
    public function log(string $from, string $to, string $search, int $limit, int $offset): array
    {
        $this->sweep();
        // the dates are the school's; the database keeps its own clock
        $shift = "CONVERT_TZ(c.created_at, @@session.time_zone, '+03:00')";
        $where = "DATE({$shift}) BETWEEN :from AND :to";
        $params = ['from' => $from, 'to' => $to];
        // each side is one of four kinds of person
        $name = [];
        foreach ([1, 2] as $n) {
            $name[$n] = "CONCAT_WS(' ', s{$n}.first_name, s{$n}.last_name, t{$n}.first_name, t{$n}.last_name, u{$n}.username, h{$n}.first_name, h{$n}.last_name)";
        }
        if ($search !== '') {
            $where .= " AND ({$name[1]} LIKE :q1 OR {$name[2]} LIKE :q2)";
            $params['q1'] = $params['q2'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $join = "FROM chat_calls c
                 LEFT JOIN students s1 ON s1.id = c.caller_id AND c.caller_role = 'student' LEFT JOIN teachers t1 ON t1.id = c.caller_id AND c.caller_role = 'teacher'
                 LEFT JOIN users u1 ON u1.id = c.caller_id AND c.caller_role = 'admin' LEFT JOIN hods h1 ON h1.id = c.caller_id AND c.caller_role = 'hod'
                 LEFT JOIN students s2 ON s2.id = c.callee_id AND c.callee_role = 'student' LEFT JOIN teachers t2 ON t2.id = c.callee_id AND c.callee_role = 'teacher'
                 LEFT JOIN users u2 ON u2.id = c.callee_id AND c.callee_role = 'admin' LEFT JOIN hods h2 ON h2.id = c.callee_id AND c.callee_role = 'hod'
                 WHERE {$where}";
        $seconds = "IF(c.outcome = 'answered', GREATEST(0, TIMESTAMPDIFF(SECOND, c.answered_at, c.ended_at)), 0)";
        $sum = $this->db->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(c.outcome = 'answered'), 0) AS answered, COALESCE(SUM({$seconds}), 0) AS seconds {$join}");
        $sum->execute($params);
        $sum = $sum->fetch(PDO::FETCH_ASSOC);
        $stmt = $this->db->prepare(
            "SELECT c.id, c.caller_role, c.callee_role, c.status, c.outcome, {$seconds} AS seconds, DATE_FORMAT({$shift}, '%Y-%m-%d %H:%i') AS started,
                    {$name[1]} AS caller,
                    {$name[2]} AS callee,
                    (SELECT CONCAT_WS(' ', k.name, k.stream_name) FROM student_department_enrollments e JOIN classes k ON k.id = e.class_id
                      WHERE e.student_id = COALESCE(s1.id, s2.id) AND e.deleted_at IS NULL AND e.status = 'active' ORDER BY e.id DESC LIMIT 1) AS class_name,
                    c.recorded, " . ($this->canDeleteRecordings() ? 'c.recording_deleted_at IS NOT NULL' : '0') . " AS recording_deleted, (c.recording_parts > 0 AND c.status = 'ended' AND " . self::KEPT . ") AS has_recording
             {$join} ORDER BY c.id DESC LIMIT " . max(1, min(5000, $limit)) . ' OFFSET ' . max(0, $offset)
        );
        $stmt->execute($params);
        return [
            'calls' => array_map(fn ($r) => ['id' => (int) $r['id'], 'seconds' => (int) $r['seconds'], 'recorded' => (bool) $r['recorded'], 'has_recording' => (bool) $r['has_recording'], 'recording_deleted' => (bool) $r['recording_deleted']] + $r, $stmt->fetchAll(PDO::FETCH_ASSOC)),
            'total' => (int) $sum['total'], 'answered' => (int) $sum['answered'], 'minutes' => (int) round($sum['seconds'] / 60),
        ];
    }

    // ------------------------------------------------------------------ recordings

    /** Whose browser sends the recording: the staff member's in a call with a student, otherwise the caller's */
    private static function recorder(array $call): string
    {
        return $call['caller_role'] === 'student' && $call['callee_role'] !== 'student' ? 'callee' : 'caller';
    }

    /**
     * The next part of a call's recording, sent every few seconds by one of its two browsers.
     * Returns what went wrong, or null when it is saved (a part sent twice is saved once).
     */
    public function record(int $id, array $me, string $device, int $part, string $type, string $sound): ?string
    {
        $call = $this->mine($id, $me);
        if (!$call || !$call['recorded'] || $call['answered_at'] === null || self::side($call, $me) !== self::recorder($call)
            || !$this->isDevice($call, $me, $device)) {
            return 'This call is not recorded from here.';
        }
        if (!empty($call['recording_deleted_at'])) {
            return 'This recording was deleted.';
        }
        // the last part arrives just after the call ends
        if ($call['ended_at'] !== null) {
            $late = $this->db->prepare('SELECT ended_at < NOW() - INTERVAL 5 MINUTE FROM chat_calls WHERE id = ?');
            $late->execute([$id]);
            if ($late->fetchColumn()) {
                return 'This call has ended.';
            }
        }
        if ($part < (int) $call['recording_parts']) {
            return null;
        }
        $size = strlen($sound);
        if ($size === 0 || $size > CallRecording::MAX_PART || (int) $call['recording_bytes'] + $size > CallRecording::MAX_BYTES) {
            return 'The recording is too long.';
        }
        $took = $this->db->prepare(
            'UPDATE chat_calls SET recording_parts = recording_parts + 1, recording_bytes = recording_bytes + ?, recording_type = COALESCE(recording_type, ?) WHERE id = ? AND recording_parts = ?'
        );
        $took->execute([$size, $type, $id, $part]);
        if ($took->rowCount() !== 1) {
            return 'A part of the recording is missing.';
        }
        if (!$this->recordings()->append($id, $part, $sound)) {
            $this->db->prepare('UPDATE chat_calls SET recording_parts = recording_parts - 1, recording_bytes = recording_bytes - ? WHERE id = ?')->execute([$size, $id]);
            error_log("Call recording {$id} could not be written");
            return 'The recording could not be saved.';
        }
        return null;
    }

    /**
     * A recording for an administrator to listen to; who listened, and when, is kept.
     *
     * @return array{type: string, sound: string}|null
     */
    public function listen(int $id, int $userId, string $role): ?array
    {
        $stmt = $this->db->prepare("SELECT c.recording_type FROM chat_calls c WHERE c.id = ? AND c.status = 'ended' AND c.recording_parts > 0 AND " . self::KEPT);
        $stmt->execute([$id]);
        $type = $stmt->fetchColumn();
        $sound = $type ? $this->recordings()->read($id) : null;
        if ($sound === null) {
            return null;
        }
        $this->db->prepare('INSERT INTO chat_call_listens (call_id, user_id, user_role, created_at) VALUES (?, ?, ?, NOW())')->execute([$id, $userId, $role]);
        return ['type' => (string) $type, 'sound' => $sound];
    }

    private function canDeleteRecordings(): bool
    {
        return Schema::hasColumn($this->db, 'chat_calls', 'recording_deleted_at');
    }

    /**
     * The super admin deletes a finished call's recording, at once and for good. The call stays in
     * the list, and who deleted it, and when, is kept with it.
     *
     * @return bool|null true when deleted, false when the file could not be, null when there is none
     */
    public function deleteRecording(int $id, int $userId): ?bool
    {
        $call = $this->find($id);
        if (!$call || $call['status'] !== 'ended' || (int) $call['recording_parts'] === 0 || !$this->canDeleteRecordings()) {
            return null;
        }
        // marked first, so a last part still on its way can't start the file again
        $this->db->prepare('UPDATE chat_calls SET recording_deleted_at = NOW(), recording_deleted_by = ? WHERE id = ?')->execute([$userId, $id]);
        if (!$this->recordings()->delete($id)) {
            $this->db->prepare('UPDATE chat_calls SET recording_deleted_at = NULL, recording_deleted_by = NULL WHERE id = ?')->execute([$id]);
            error_log("Call recording {$id} could not be deleted");
            return false;
        }
        $this->db->prepare('UPDATE chat_calls SET recording_parts = 0, recording_bytes = 0, recording_type = NULL WHERE id = ?')->execute([$id]);
        return true;
    }

    // ------------------------------------------------------------------ helpers

    /** Which side of the call this person is */
    private static function side(array $call, array $me): string
    {
        return (int) $call['caller_id'] === $me['id'] && $call['caller_role'] === $me['role'] ? 'caller' : 'callee';
    }

    private function find(int $id): array
    {
        $stmt = $this->db->prepare(
            "SELECT *, IF(answered_at IS NULL, 0, GREATEST(0, TIMESTAMPDIFF(SECOND, answered_at, COALESCE(ended_at, NOW())))) AS seconds FROM chat_calls WHERE id = ?"
        );
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function mine(int $id, array $me): ?array
    {
        $call = $this->find($id);
        return $call && (int) $call[self::side($call, $me) . '_id'] === $me['id'] && $call[self::side($call, $me) . '_role'] === $me['role'] ? $call : null;
    }

    private function isDevice(array $call, array $me, string $device): bool
    {
        $its = $call[self::side($call, $me) . '_device'];
        return $its !== null && hash_equals((string) $its, $device);
    }

    private function view(array $call, array $me): array
    {
        $side = self::side($call, $me);
        $with = $side === 'caller' ? 'callee' : 'caller';
        return [
            'id' => (int) $call['id'],
            'conversation_id' => (int) $call['conversation_id'],
            'outgoing' => $side === 'caller',
            'status' => $call['status'],
            'outcome' => $call['outcome'],
            'seconds' => (int) ($call['seconds'] ?? 0),
            'name' => $this->chat->getUserName((int) $call[$with . '_id'], $call[$with . '_role']),
            'role' => $call[$with . '_role'],
            'recorded' => (bool) $call['recorded'],
            // this browser is the one that sends the recording
            'record' => $call['recorded'] && self::recorder($call) === $side,
        ];
    }
}
