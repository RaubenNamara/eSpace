<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Student;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ChatService;
use eSpace\App\Support\StudentAccess;

/**
 * Student Chat Controller
 *
 * A student can message classmates (other students sharing a class/department enrollment),
 * message teachers of their department(s), and use the auto-membership group chat for each class
 * they're enrolled in.
 */
class ChatController extends Controller
{
    private ChatService $chat;

    public function __construct()
    {
        parent::__construct();
        $this->chat = new ChatService();
    }

    private function getStudentId(): ?int
    {
        return $_SESSION['user_id'] ?? null;
    }

    private function requireChatAccess(int $studentId): bool
    {
        if (StudentAccess::allows($this->chat->getDb(), $studentId, 'can_use_chat', true)) {
            return true;
        }

        $this->error('Chat access is disabled for this account', 403);
        return false;
    }

    /**
     * People this student can start a direct chat with: classmates + teachers of their
     * department(s)
     * GET /student/chat/contacts
     */
    public function contacts(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $db = $this->chat->getDb();

        $classmates = [];
        if (StudentAccess::allows($db, $studentId, 'can_view_classmates', true)) {
            $contactFilters = StudentAccess::nonContentOnlyFilterSql($db, 's')
                . StudentAccess::chatEnabledFilterSql($db, 's');
            $stmt = $db->prepare(
                "SELECT DISTINCT s.id, s.first_name, s.last_name, 'student' as role
             FROM student_department_enrollments sde1
             INNER JOIN student_department_enrollments sde2
                ON sde1.class_id = sde2.class_id AND sde1.department_id = sde2.department_id
             INNER JOIN students s ON sde2.student_id = s.id
             WHERE sde1.student_id = :student_id_a AND sde2.student_id != :student_id_b
               AND sde1.deleted_at IS NULL AND sde2.deleted_at IS NULL AND sde1.status = 'active' AND sde2.status = 'active' AND s.deleted_at IS NULL{$contactFilters}
             ORDER BY s.first_name, s.last_name"
            );
            $stmt->execute(['student_id_a' => $studentId, 'student_id_b' => $studentId]);
            $classmates = $this->chat->attachPresence($stmt->fetchAll());
        }

        $stmt = $db->prepare(
            "SELECT DISTINCT t.id, t.first_name, t.last_name, 'teacher' as role
             FROM teachers t
             WHERE t.department_id IN (
                 SELECT DISTINCT department_id FROM student_department_enrollments
                 WHERE student_id = :student_id AND deleted_at IS NULL AND status = 'active'
             ) AND t.deleted_at IS NULL
             ORDER BY t.first_name, t.last_name"
        );
        $stmt->execute(['student_id' => $studentId]);
        $teachers = $this->chat->attachPresence($stmt->fetchAll());

        $this->success(['classmates' => $classmates, 'teachers' => $teachers, 'admins' => $this->chat->superAdminContacts()]);
    }

    /**
     * The classes this student can open a group chat for
     * GET /student/chat/classes
     */
    public function classes(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $db = $this->chat->getDb();
        $stmt = $db->prepare(
            "SELECT DISTINCT c.id as class_id, c.name as class_name, c.stream_name, sde.department_id, d.name as department_name
             FROM student_department_enrollments sde
             INNER JOIN classes c ON sde.class_id = c.id
             LEFT JOIN departments d ON sde.department_id = d.id
             WHERE sde.student_id = :student_id AND sde.deleted_at IS NULL AND sde.status = 'active' AND c.deleted_at IS NULL
             ORDER BY c.name"
        );
        $stmt->execute(['student_id' => $studentId]);

        $this->success(['classes' => $stmt->fetchAll()]);
    }

    /**
     * GET /student/chat/conversations
     */
    public function conversations(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $this->success(['conversations' => $this->chat->listConversations($studentId, 'student')]);
    }

    /**
     * GET /student/chat/unread-count
     */
    public function unreadCount(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $this->success(['count' => $this->chat->totalUnreadCount($studentId, 'student')]);
    }

    /**
     * Open (or create) a direct chat with a contact, or a class group chat
     * POST /student/chat/conversations
     */
    public function createConversation(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $data = $this->input();
        $db = $this->chat->getDb();

        if (($data['type'] ?? '') === 'class') {
            $classId = (int) ($data['class_id'] ?? 0);
            $departmentId = (int) ($data['department_id'] ?? 0);

            $stmt = $db->prepare(
                "SELECT id FROM student_department_enrollments
                 WHERE student_id = :student_id AND class_id = :class_id AND department_id = :department_id AND deleted_at IS NULL AND status = 'active'"
            );
            $stmt->execute(['student_id' => $studentId, 'class_id' => $classId, 'department_id' => $departmentId]);
            if (!$stmt->fetch()) {
                $this->error('You are not enrolled in this class', 403);
                return;
            }

            $conversationId = $this->chat->findOrCreateClassConversation($classId, $departmentId, $studentId, 'student');
            $this->success(['id' => $conversationId]);
            return;
        }

        $contactId = (int) ($data['contact_id'] ?? 0);
        $contactRole = $data['contact_role'] ?? '';

        if (!$contactId || !in_array($contactRole, ['student', 'teacher', 'super_admin'], true)) {
            $this->validationError(['contact_id' => 'A valid contact is required']);
            return;
        }

        // the school's super admins: anyone may message them directly
        if ($contactRole === 'super_admin') {
            if (!$this->chat->isActiveSuperAdmin($contactId)) {
                $this->error('That contact is not reachable', 403);
                return;
            }
            $this->success(['id' => $this->chat->findOrCreateDirectConversation($studentId, 'student', $contactId, ChatService::SUPER_ADMIN_ROLE)]);
            return;
        }

        // Verify the contact is actually reachable (classmate or department teacher)
        if ($contactRole === 'student') {
            if (!StudentAccess::allows($db, $studentId, 'can_view_classmates', true)) {
                $this->error('Classmate access is disabled for this account', 403);
                return;
            }
            $contactFilters = StudentAccess::nonContentOnlyFilterSql($db, 'contact_student')
                . StudentAccess::chatEnabledFilterSql($db, 'contact_student');
            $stmt = $db->prepare(
                "SELECT 1 FROM student_department_enrollments sde1
                 INNER JOIN student_department_enrollments sde2
                    ON sde1.class_id = sde2.class_id AND sde1.department_id = sde2.department_id
                 INNER JOIN students contact_student
                    ON contact_student.id = sde2.student_id AND contact_student.deleted_at IS NULL{$contactFilters}
                 WHERE sde1.student_id = :me AND sde2.student_id = :contact_id
                   AND sde1.deleted_at IS NULL AND sde2.deleted_at IS NULL AND sde1.status = 'active' AND sde2.status = 'active' LIMIT 1"
            );
        } else {
            $stmt = $db->prepare(
                "SELECT 1 FROM teachers t WHERE t.id = :contact_id AND t.deleted_at IS NULL AND t.department_id IN (
                    SELECT DISTINCT department_id FROM student_department_enrollments WHERE student_id = :me AND deleted_at IS NULL AND status = 'active'
                 ) LIMIT 1"
            );
        }
        $stmt->execute(['me' => $studentId, 'contact_id' => $contactId]);
        if (!$stmt->fetch()) {
            $this->error('That contact is not reachable', 403);
            return;
        }

        $conversationId = $this->chat->findOrCreateDirectConversation($studentId, 'student', $contactId, $contactRole);
        $this->success(['id' => $conversationId]);
    }

    /**
     * GET /student/chat/conversations/{id}
     */
    public function messages($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $conversationId = (int) $id;
        if (!$this->chat->isParticipant($conversationId, $studentId, 'student')) {
            $this->notFound('Conversation not found');
            return;
        }

        $this->success([
            'messages' => $this->chat->getMessages($conversationId, $studentId, 'student'),
            // typing / recording, and the other person's online / last seen (direct chats)
            'status' => $this->chat->getThreadStatus($conversationId, $studentId, 'student'),
        ]);
    }

    /**
     * Typing or recording a voice note in a conversation (or stopped) - shown to the others as
     * "typing..." / "recording audio..."
     * POST /student/chat/conversations/{id}/activity  { activity: 'typing' | 'recording' | null }
     */
    public function activity($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $conversationId = (int) $id;
        if (!$this->chat->isParticipant($conversationId, $studentId, 'student')) {
            $this->notFound('Conversation not found');
            return;
        }

        $activity = $this->input('activity');
        $this->chat->setActivity($conversationId, $studentId, 'student', is_string($activity) ? $activity : null);
        $this->success([]);
    }

    /**
     * POST /student/chat/conversations/{id}/send
     */
    public function sendMessage($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $conversationId = (int) $id;
        if (!$this->chat->isParticipant($conversationId, $studentId, 'student')) {
            $this->notFound('Conversation not found');
            return;
        }

        // blocked either way in this direct chat: nothing is sent (ChatService blocking)
        if ($blocked = $this->chat->sendBlockedReason($conversationId, $studentId, 'student')) {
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
            $studentId,
            'student',
            htmlspecialchars($message, ENT_QUOTES, 'UTF-8'),
            $attachment,
            $replyToId,
            $messageHtml
        );

        $this->success(['id' => $messageId], 'Message sent');
    }

    /**
     * Clear this student's own view of a conversation's history. Only affects what this
     * student sees going forward - the other participant(s) and any HOD/Admin monitoring
     * view are unaffected, since the underlying messages are never touched.
     * POST /student/chat/conversations/{id}/clear
     */
    public function clearChat($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }

        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }

        $conversationId = (int) $id;
        if (!$this->chat->clearChat($conversationId, $studentId, 'student')) {
            $this->notFound('Conversation not found');
            return;
        }

        $this->success([], 'Chat cleared');
    }

    /**
     * Delete my own messages that nobody else has seen yet. Only the super admin can still see them.
     * POST /student/chat/conversations/{id}/delete-messages   { ids: [1, 2] }
     */
    public function deleteMessages($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }
        $ids = $this->input('ids');
        if (!is_array($ids) || !$ids || count($ids) > 100) {
            $this->validationError(['ids' => 'Choose the messages to delete']);
            return;
        }
        if (!$this->chat->isParticipant((int) $id, $studentId, 'student')) {
            $this->notFound('Conversation not found');
            return;
        }
        $deleted = $this->chat->deleteUnseen((int) $id, $studentId, 'student', array_filter($ids, 'is_scalar'));
        if ($deleted === 0) {
            $this->error('This message has already been seen, so it can\'t be deleted.', 409);
            return;
        }
        $this->success(['deleted' => $deleted], 'Message deleted');
    }

    /**
     * Block or unblock the other person in a direct chat - they can't message you, nor you them,
     * until you unblock. POST /student/chat/conversations/{id}/block  {blocked: true|false}
     */
    public function block($id): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $studentId = $this->getStudentId();
        if (!$studentId) {
            $this->error('Student not found', 403);
            return;
        }
        if (!$this->requireChatAccess($studentId)) {
            return;
        }
        $conversationId = (int) $id;
        if (!$this->chat->isParticipant($conversationId, $studentId, 'student')) {
            $this->notFound('Conversation not found');
            return;
        }
        $blocked = filter_var($this->input()['blocked'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if (!$this->chat->setBlocked($conversationId, $studentId, 'student', $blocked)) {
            $this->error('Only a direct chat with a student or teacher can be blocked', 422);
            return;
        }
        $this->success(['block' => $this->chat->blockState($conversationId, $studentId, 'student')], $blocked ? 'Blocked' : 'Unblocked');
    }
}
