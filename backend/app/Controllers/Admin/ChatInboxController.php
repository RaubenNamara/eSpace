<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ChatService;

/**
 * The super admin's own messages ("Messages" in the admin menu): direct chats that students and
 * teachers start with a super admin ("Super admin" in their New chat), answered here. Separate
 * from Admin\ChatController, the read-only monitor of everyone's chats. A super admin takes part
 * as ChatService::SUPER_ADMIN_ROLE with their users.id. Plain admins have no inbox.
 */
class ChatInboxController extends Controller
{
    private ChatService $chat;

    public function __construct()
    {
        parent::__construct();
        $this->chat = new ChatService();
    }

    /** The signed-in super admin's users.id, or null (answered with 403) */
    private function me(): ?int
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return null;
        }
        if (($_SESSION['role'] ?? '') !== 'super_admin' || empty($_SESSION['user_id'])) {
            $this->error('Messages are for super admins', 403);
            return null;
        }
        return (int) $_SESSION['user_id'];
    }

    /** A conversation this super admin is in, or null (answered with 404) */
    private function mine($id): ?array
    {
        $me = $this->me();
        if ($me === null) {
            return null;
        }
        $cid = (int) $id;
        if (!$this->chat->isParticipant($cid, $me, ChatService::SUPER_ADMIN_ROLE)) {
            $this->notFound('Conversation not found');
            return null;
        }
        return [$me, $cid];
    }

    /** GET /admin/chat/inbox/contacts - people come to the super admin; nobody to start with here */
    public function contacts(): void
    {
        if ($this->me() === null) {
            return;
        }
        $this->success(['colleagues' => [], 'students' => [], 'classes' => []]);
    }

    /** GET /admin/chat/inbox/conversations */
    public function conversations(): void
    {
        $me = $this->me();
        if ($me === null) {
            return;
        }
        $this->success(['conversations' => $this->chat->listConversations($me, ChatService::SUPER_ADMIN_ROLE, true)]);
    }

    /** GET /admin/chat/inbox/unread-count */
    public function unreadCount(): void
    {
        $me = $this->me();
        if ($me === null) {
            return;
        }
        // login-page messages not yet sorted out count too, so the badge shows them
        $loginHelp = 0;
        try {
            $loginHelp = (int) \eSpace\Config\Database::getInstance()->query("SELECT COUNT(*) FROM login_help_messages WHERE handled_at IS NULL")->fetchColumn();
        } catch (\Throwable $e) {
            // no table yet: nobody has written from the login page
        }
        $this->success(['count' => $this->chat->totalUnreadCount($me, ChatService::SUPER_ADMIN_ROLE) + $loginHelp, 'login_help' => $loginHelp]);
    }

    /** GET /admin/chat/inbox/conversations/{id} */
    public function messages($id): void
    {
        if (!($m = $this->mine($id))) {
            return;
        }
        [$me, $cid] = $m;
        $this->success([
            'messages' => $this->chat->getMessages($cid, $me, ChatService::SUPER_ADMIN_ROLE),
            'status' => $this->chat->getThreadStatus($cid, $me, ChatService::SUPER_ADMIN_ROLE),
        ]);
    }

    /** POST /admin/chat/inbox/conversations/{id}/send   { message | message_html, reply_to_id?, file? } */
    public function sendMessage($id): void
    {
        if (!($m = $this->mine($id))) {
            return;
        }
        [$me, $cid] = $m;
        $data = $this->input();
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
        $messageId = $this->chat->sendMessage($cid, $me, ChatService::SUPER_ADMIN_ROLE, htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), $attachment, $replyToId, $messageHtml);
        $this->success(['id' => $messageId], 'Message sent');
    }

    /** POST /admin/chat/inbox/conversations/{id}/activity   { activity: typing | recording | null } */
    public function activity($id): void
    {
        if (!($m = $this->mine($id))) {
            return;
        }
        [$me, $cid] = $m;
        $activity = $this->input('activity');
        $this->chat->setActivity($cid, $me, ChatService::SUPER_ADMIN_ROLE, is_string($activity) ? $activity : null);
        $this->success([]);
    }

    /** POST /admin/chat/inbox/conversations/{id}/clear - for this super admin only */
    public function clearChat($id): void
    {
        if (!($m = $this->mine($id))) {
            return;
        }
        [$me, $cid] = $m;
        $this->chat->clearChat($cid, $me, ChatService::SUPER_ADMIN_ROLE);
        $this->success([], 'Chat cleared');
    }

    /** POST /admin/chat/inbox/clear-all - every chat cleared for this super admin only */
    public function clearAll(): void
    {
        $me = $this->me();
        if ($me === null) {
            return;
        }
        $n = $this->chat->clearAllChats($me, ChatService::SUPER_ADMIN_ROLE);
        $this->success(['cleared' => $n], 'All chats cleared');
    }

    // --- Login help: messages from the login page, from people who could not sign in ---

    /** GET /admin/chat/inbox/login-help - the newest 200, with the account each login belongs to */
    public function loginHelp(): void
    {
        if ($this->me() === null) {
            return;
        }
        $db = \eSpace\Config\Database::getInstance();
        \eSpace\App\Controllers\LoginHelpController::ensureSchema($db);
        $rows = $db->query(
            "SELECT h.id, h.name, h.login, h.contact, h.message, h.user_id, h.user_role, h.created_at, h.handled_at,
                    COALESCE(CONCAT(s.first_name, ' ', s.last_name), CONCAT(t.first_name, ' ', t.last_name)) AS account_name,
                    CONCAT(c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT(' ', c.stream_name))) AS class_label
               FROM login_help_messages h
               LEFT JOIN students s ON h.user_role = 'student' AND s.id = h.user_id
               LEFT JOIN classes c ON c.id = s.class_id
               LEFT JOIN teachers t ON h.user_role = 'teacher' AND t.id = h.user_id
              ORDER BY h.handled_at IS NOT NULL, h.created_at DESC
              LIMIT 200"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $open = (int) $db->query("SELECT COUNT(*) FROM login_help_messages WHERE handled_at IS NULL")->fetchColumn();
        $this->success(['messages' => $rows, 'open' => $open]);
    }

    /** POST /admin/chat/inbox/login-help/{id}/done { done: bool } - sorted out (or back to open) */
    public function loginHelpDone($id): void
    {
        $me = $this->me();
        if ($me === null) {
            return;
        }
        $db = \eSpace\Config\Database::getInstance();
        \eSpace\App\Controllers\LoginHelpController::ensureSchema($db);
        $done = $this->input('done', true);
        $done = !in_array($done, [false, 0, '0', 'false'], true);
        $db->prepare("UPDATE login_help_messages SET handled_at = " . ($done ? 'NOW()' : 'NULL') . ", handled_by = ? WHERE id = ?")
            ->execute([$done ? $me : null, (int) $id]);
        $this->success([], $done ? 'Marked as sorted out' : 'Moved back to open');
    }

    /**
     * POST /admin/chat/inbox/login-help/{id}/chat - opens (or starts) a chat with the account the
     * login belongs to, so the answer is waiting when they sign in
     */
    public function loginHelpChat($id): void
    {
        $me = $this->me();
        if ($me === null) {
            return;
        }
        $db = \eSpace\Config\Database::getInstance();
        \eSpace\App\Controllers\LoginHelpController::ensureSchema($db);
        $stmt = $db->prepare("SELECT user_id, user_role FROM login_help_messages WHERE id = ?");
        $stmt->execute([(int) $id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row || !$row['user_id'] || !in_array($row['user_role'], ['student', 'teacher'], true)) {
            $this->error('That login does not match an account - answer them by their phone or email', 422);
            return;
        }
        $cid = $this->chat->findOrCreateDirectConversation($me, ChatService::SUPER_ADMIN_ROLE, (int) $row['user_id'], (string) $row['user_role']);
        $this->success(['id' => $cid]);
    }
}
