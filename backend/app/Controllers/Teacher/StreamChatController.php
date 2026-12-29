<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ChatService;
use eSpace\App\Support\StreamChatAccess;

/**
 * A class teacher reads the chats of their own stream (which ones: Support\StreamChatAccess).
 * Read only, like the admin's monitor: they are not a member, nothing they do marks a message
 * read for its people, and there is no way to send. Any other teacher gets nothing.
 *
 * GET /teacher/chat/streams                        the streams I am class teacher of
 * GET /teacher/chat/streams/conversations?class_id=
 * GET /teacher/chat/streams/conversations/{id}
 */
class StreamChatController extends Controller
{
    private ChatService $chat;

    public function __construct()
    {
        parent::__construct();
        $this->chat = new ChatService();
    }

    /** The signed-in teacher (an HOD's own teacher account), or 0 after answering 401 */
    private function teacherId(): int
    {
        $id = $this->isAuthenticated() ? (int) $this->resolveActiveTeacherId() : 0;
        if ($id <= 0) {
            $this->unauthorized();
        }
        return $id;
    }

    public function streams(): void
    {
        $teacherId = $this->teacherId();
        if ($teacherId <= 0) {
            return;
        }
        $this->success(['streams' => StreamChatAccess::streams($this->chat->getDb(), $teacherId)]);
    }

    public function conversations(): void
    {
        $teacherId = $this->teacherId();
        if ($teacherId <= 0) {
            return;
        }
        $classIds = array_column(StreamChatAccess::streams($this->chat->getDb(), $teacherId), 'id');
        $wanted = (int) $this->query('class_id', 0);
        if ($wanted > 0) {
            $classIds = array_values(array_intersect($classIds, [$wanted]));
        }
        if (!$classIds) {
            $this->forbidden('Only the class teacher of a stream can see its chats');
            return;
        }
        $this->success(['conversations' => $this->chat->listConversationsInScope(null, $teacherId, 'teacher', $classIds)]);
    }

    public function messages($id): void
    {
        $teacherId = $this->teacherId();
        if ($teacherId <= 0) {
            return;
        }
        $conversationId = (int) $id;
        if (!StreamChatAccess::mayRead($this->chat->getDb(), $teacherId, $conversationId)) {
            $this->notFound('Conversation not found');
            return;
        }
        $messages = $this->chat->getMessagesReadOnly($conversationId);
        $this->chat->markMonitorRead($conversationId, $teacherId, 'teacher');
        $this->success(['messages' => $messages]);
    }
}
