<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ChatService;

/**
 * Teacher Chat Controller
 *
 * A teacher can message any other registered teacher school-wide (colleague to colleague, not
 * limited to their own department), and students enrolled in their own department.
 */
class ChatController extends Controller
{
    private ChatService $chat;

    public function __construct()
    {
        parent::__construct();
        $this->chat = new ChatService();
    }

    private function getTeacherId(): ?int
    {
        if (($_SESSION['role'] ?? null) === 'hod') {
            return $_SESSION['teacher_id'] ?? null;
        }
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Session-scoped active department (see Controller::getActiveDepartmentId()) - a teacher in
     * more than one department can switch this via PUT /teacher/departments/active without
     * changing their admin-set primary.
     */
    private function getTeacherDepartmentId(): ?int
    {
        return $this->getActiveDepartmentId();
    }

    /**
     * People this teacher can start a direct chat with: every other registered teacher
     * school-wide, and students enrolled in this teacher's department
     * GET /teacher/chat/contacts
     */
    public function contacts(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        $departmentId = $this->getTeacherDepartmentId();

        $db = $this->chat->getDb();

        $stmt = $db->prepare(
            "SELECT t.id, t.first_name, t.last_name, 'teacher' as role, d.name as department_name
             FROM teachers t
             LEFT JOIN departments d ON t.department_id = d.id
             WHERE t.id != :teacher_id AND t.deleted_at IS NULL AND t.is_active = 1
             ORDER BY t.first_name, t.last_name"
        );
        $stmt->execute(['teacher_id' => $teacherId]);
        $colleagues = $this->chat->attachPresence($stmt->fetchAll());

        $students = [];
        if ($departmentId) {
            $stmt = $db->prepare(
                "SELECT DISTINCT s.id, s.first_name, s.last_name, 'student' as role
                 FROM students s
                 INNER JOIN student_department_enrollments sde ON sde.student_id = s.id
                 WHERE sde.department_id = :department_id AND sde.deleted_at IS NULL AND s.deleted_at IS NULL
                 ORDER BY s.first_name, s.last_name"
            );
            $stmt->execute(['department_id' => $departmentId]);
            $students = $this->chat->attachPresence($stmt->fetchAll());
        }

        // the department's streams with learners, for the class groups ("My Classes" in New chat)
        $classes = [];
        if ($departmentId) {
            $dn = $db->prepare('SELECT name FROM departments WHERE id = ?');
            $dn->execute([$departmentId]);
            $departmentName = $dn->fetchColumn() ?: null;
            foreach ($this->departmentStreams($departmentId) as $st) {
                $classes[] = $st + ['department_id' => $departmentId, 'department_name' => $departmentName];
            }
        }

        $this->success(['colleagues' => $colleagues, 'students' => $students, 'classes' => $classes, 'admins' => $this->chat->superAdminContacts()]);
    }

    /**
     * GET /teacher/chat/conversations
     */
    public function conversations(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $this->success(['conversations' => $this->chat->listConversations($teacherId, 'teacher', true)]);
    }

    /**
     * Clear every chat, for this teacher only - nothing is deleted (the admin's chat monitor
     * keeps everything). Cleared chats leave the list until someone writes in them again.
     * POST /teacher/chat/clear-all
     */
    public function clearAll(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }
        $n = $this->chat->clearAllChats($teacherId, 'teacher');
        $this->success(['cleared' => $n], 'All chats cleared');
    }

    /**
     * The classes and streams of this teacher's department that have learners, for the class
     * groups: each stream (one class row) with how many learners it has.
     * GET /teacher/chat/classes
     */
    public function classes(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $departmentId = $this->getTeacherDepartmentId();
        if (!$departmentId) {
            $this->success(['streams' => []]);
            return;
        }
        $this->success(['streams' => $this->departmentStreams($departmentId)]);
    }

    /** Streams of the department with active learners: [{class_id, class_name, stream_name, learners}] */
    private function departmentStreams(int $departmentId, ?string $className = null): array
    {
        $stmt = $this->chat->getDb()->prepare(
            "SELECT c.id AS class_id, c.name AS class_name, c.stream_name, COUNT(DISTINCT sde.student_id) AS learners
               FROM student_department_enrollments sde
               JOIN classes c ON c.id = sde.class_id AND c.deleted_at IS NULL
               JOIN students s ON s.id = sde.student_id AND s.deleted_at IS NULL
              WHERE sde.department_id = :department_id AND sde.deleted_at IS NULL AND sde.status = 'active'"
              . ($className !== null ? ' AND c.name = :class_name' : '') . "
              GROUP BY c.id, c.name, c.stream_name
              ORDER BY c.name, c.stream_name"
        );
        $params = ['department_id' => $departmentId];
        if ($className !== null) {
            $params['class_name'] = $className;
        }
        $stmt->execute($params);
        return array_map(static fn ($r) => [
            'class_id' => (int) $r['class_id'],
            'class_name' => $r['class_name'],
            'stream_name' => $r['stream_name'],
            'learners' => (int) $r['learners'],
        ], $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /** The class group of one stream, with this teacher in it (made the first time) */
    private function openClassGroup(int $classId, int $departmentId, int $teacherId): int
    {
        $conversationId = $this->chat->findOrCreateClassConversation($classId, $departmentId, $teacherId, 'teacher');
        $this->chat->ensureParticipant($conversationId, $teacherId, 'teacher');
        return $conversationId;
    }

    /**
     * One message to a whole class: into the class group of every stream of it (S.3 A, S.3 B...)
     * in this teacher's department. The teacher joins each group, so the replies are there.
     * POST /teacher/chat/class-message   { class_name, message | message_html }
     */
    public function classMessage(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $teacherId = $this->getTeacherId();
        $departmentId = $this->getTeacherDepartmentId();
        if (!$teacherId || !$departmentId) {
            $this->error('Teacher must be assigned to a department to message classes', 403);
            return;
        }
        $data = $this->input();
        $className = trim((string) ($data['class_name'] ?? ''));
        $streams = $className !== '' ? $this->departmentStreams($departmentId, $className) : [];
        if (!$streams) {
            $this->validationError(['class_name' => 'That class has no learners in your department']);
            return;
        }
        try {
            [$message, $messageHtml] = ChatService::messageFrom($data);
        } catch (\InvalidArgumentException $e) {
            $this->validationError(['message' => $e->getMessage()]);
            return;
        }
        if ($message === '') {
            $this->validationError(['message' => 'Write the message first']);
            return;
        }

        $ids = [];
        $learners = 0;
        foreach ($streams as $st) {
            $cid = $this->openClassGroup($st['class_id'], $departmentId, $teacherId);
            $this->chat->sendMessage($cid, $teacherId, 'teacher', htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), null, null, $messageHtml);
            $ids[] = $cid;
            $learners += $st['learners'];
        }
        $this->success(
            ['conversation_ids' => $ids, 'streams' => count($streams), 'learners' => $learners],
            'Sent to ' . count($streams) . ' ' . (count($streams) === 1 ? 'stream' : 'streams') . " of {$className} ({$learners} learners)"
        );
    }

    /**
     * GET /teacher/chat/unread-count
     */
    public function unreadCount(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $this->success(['count' => $this->chat->totalUnreadCount($teacherId, 'teacher')]);
    }

    /**
     * Open (or create) a direct chat with a contact
     * POST /teacher/chat/conversations
     */
    public function createConversation(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();

        $data = $this->input();

        // a stream's class group: { class_id } (or { type: 'class', class_id })
        if (($data['type'] ?? '') === 'class' || (!empty($data['class_id']) && empty($data['contact_id']))) {
            $departmentId = $this->getTeacherDepartmentId();
            $classId = (int) ($data['class_id'] ?? 0);
            if (!$teacherId || !$departmentId) {
                $this->error('Teacher must be assigned to a department to message classes', 403);
                return;
            }
            $known = array_column($this->departmentStreams($departmentId), 'class_id');
            if (!in_array($classId, $known, true)) {
                $this->error('That class has no learners in your department', 403);
                return;
            }
            $this->success(['id' => $this->openClassGroup($classId, $departmentId, (int) $teacherId)]);
            return;
        }

        $contactId = (int) ($data['contact_id'] ?? 0);
        $contactRole = $data['contact_role'] ?? '';

        if (!$contactId || !in_array($contactRole, ['student', 'teacher', 'super_admin'], true)) {
            $this->validationError(['contact_id' => 'A valid contact is required']);
            return;
        }

        // the school's super admins: any teacher may message them directly
        if ($contactRole === 'super_admin') {
            if (!$teacherId || !$this->chat->isActiveSuperAdmin($contactId)) {
                $this->error('That contact is not reachable', 403);
                return;
            }
            $this->success(['id' => $this->chat->findOrCreateDirectConversation((int) $teacherId, 'teacher', $contactId, ChatService::SUPER_ADMIN_ROLE)]);
            return;
        }

        $db = $this->chat->getDb();

        if ($contactRole === 'teacher') {
            // Any other registered, active teacher is reachable school-wide
            $stmt = $db->prepare("SELECT 1 FROM teachers WHERE id = :id AND id != :self AND deleted_at IS NULL AND is_active = 1");
            $stmt->execute(['id' => $contactId, 'self' => $teacherId]);
        } else {
            $departmentId = $this->getTeacherDepartmentId();
            if (!$departmentId) {
                $this->error('Teacher must be assigned to a department to message students', 403);
                return;
            }
            $stmt = $db->prepare(
                "SELECT 1 FROM student_department_enrollments WHERE student_id = :id AND department_id = :department_id AND deleted_at IS NULL LIMIT 1"
            );
            $stmt->execute(['id' => $contactId, 'department_id' => $departmentId]);
        }
        if (!$stmt->fetch()) {
            $this->error('That contact is not reachable', 403);
            return;
        }

        $conversationId = $this->chat->findOrCreateDirectConversation($teacherId, 'teacher', $contactId, $contactRole);
        $this->success(['id' => $conversationId]);
    }

    /**
     * GET /teacher/chat/conversations/{id}
     */
    public function messages($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $conversationId = (int) $id;
        if (!$this->chat->isParticipant($conversationId, $teacherId, 'teacher')) {
            $this->notFound('Conversation not found');
            return;
        }

        $this->success([
            'messages' => $this->chat->getMessages($conversationId, $teacherId, 'teacher'),
            // typing / recording, and the other person's online / last seen (direct chats)
            'status' => $this->chat->getThreadStatus($conversationId, $teacherId, 'teacher'),
        ]);
    }

    /**
     * Typing or recording a voice note in a conversation (or stopped) - shown to the others as
     * "typing..." / "recording audio..."
     * POST /teacher/chat/conversations/{id}/activity  { activity: 'typing' | 'recording' | null }
     */
    public function activity($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Not found', 403);
            return;
        }

        $conversationId = (int) $id;
        if (!$this->chat->isParticipant($conversationId, $teacherId, 'teacher')) {
            $this->notFound('Conversation not found');
            return;
        }

        $activity = $this->input('activity');
        $this->chat->setActivity($conversationId, $teacherId, 'teacher', is_string($activity) ? $activity : null);
        $this->success([]);
    }

    /**
     * POST /teacher/chat/conversations/{id}/send
     */
    public function sendMessage($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $conversationId = (int) $id;
        if (!$this->chat->isParticipant($conversationId, $teacherId, 'teacher')) {
            $this->notFound('Conversation not found');
            return;
        }

        // blocked either way in this direct chat: nothing is sent (ChatService blocking)
        if ($blocked = $this->chat->sendBlockedReason($conversationId, $teacherId, 'teacher')) {
            $this->error($blocked, 403);
            return;
        }
        $data = $this->input();
        // a formatted message comes as message_html (cleaned on the server, ChatHtml); message is
        // then worked out from it here, never taken from the browser
        try {
            [$message, $messageHtml] = ChatService::messageFrom($data);
        } catch (\InvalidArgumentException $e) {
            $this->validationError(['message' => $e->getMessage()]);
            return;
        }
        $replyToId = !empty($data['reply_to_id']) ? (int) $data['reply_to_id'] : null;

        $attachment = null;
        if (isset($_FILES['file'])) {
            $attachment = $this->chat->handleUpload($this);
            if ($attachment === null) {
                return;
            }
        }

        if ($message === '' && !$attachment) {
            $this->validationError(['message' => 'Message text or an attachment is required']);
            return;
        }

        $messageId = $this->chat->sendMessage(
            $conversationId,
            $teacherId,
            'teacher',
            htmlspecialchars($message, ENT_QUOTES, 'UTF-8'),
            $attachment,
            $replyToId,
            $messageHtml
        );

        $this->success(['id' => $messageId], 'Message sent');
    }

    /**
     * Clear this teacher's own view of a conversation's history. Only affects what this
     * teacher sees going forward - the other participant(s) and any HOD/Admin monitoring
     * view are unaffected, since the underlying messages are never touched.
     * POST /teacher/chat/conversations/{id}/clear
     */
    public function clearChat($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }

        $conversationId = (int) $id;
        if (!$this->chat->clearChat($conversationId, $teacherId, 'teacher')) {
            $this->notFound('Conversation not found');
            return;
        }

        $this->success([], 'Chat cleared');
    }

    /**
     * Block or unblock the other person in a direct chat - they can't message you, nor you them,
     * until you unblock. POST /teacher/chat/conversations/{id}/block  {blocked: true|false}
     */
    public function block($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $teacherId = $this->getTeacherId();
        if (!$teacherId) {
            $this->error('Teacher not found', 403);
            return;
        }
        $conversationId = (int) $id;
        if (!$this->chat->isParticipant($conversationId, $teacherId, 'teacher')) {
            $this->notFound('Conversation not found');
            return;
        }
        $blocked = filter_var($this->input()['blocked'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if (!$this->chat->setBlocked($conversationId, $teacherId, 'teacher', $blocked)) {
            $this->error('Only a direct chat with a student or teacher can be blocked', 422);
            return;
        }
        $this->success(['block' => $this->chat->blockState($conversationId, $teacherId, 'teacher')], $blocked ? 'Blocked' : 'Unblocked');
    }
}
