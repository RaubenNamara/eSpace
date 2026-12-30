<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * Which chats a class teacher may read: those of the stream(s) they are class teacher of
 * (classes.class_teacher_id), and no one else's. Asked again on every request, so changing a
 * stream's class teacher takes effect at once. Reading only - nothing here lets them write.
 *
 * A stream's chats are:
 *   - its class group chats
 *   - group chats (study groups) one of its learners is in
 *   - direct chats between learners, when one of them is in the stream
 * A learner's private chat with a member of staff (a teacher, HOD or the super admin) is not
 * included: a learner must be able to write to them about anyone, their class teacher too.
 */
final class StreamChatAccess
{
    /** @return list<array{id: int, name: string}> the streams this teacher is class teacher of */
    public static function streams(\PDO $db, int $teacherId): array
    {
        if ($teacherId <= 0) {
            return [];
        }
        $stmt = $db->prepare('SELECT id, name, stream_name FROM classes WHERE class_teacher_id = ? AND deleted_at IS NULL ORDER BY name, stream_name');
        $stmt->execute([$teacherId]);
        return array_map(
            static fn (array $c) => ['id' => (int) $c['id'], 'name' => trim($c['name'] . ' ' . ($c['stream_name'] ?? ''))],
            $stmt->fetchAll(\PDO::FETCH_ASSOC)
        );
    }

    /**
     * The SQL condition for "conversation $alias is one of these streams' chats".
     * @param list<int> $classIds from streams() - never taken from the request unchecked
     */
    public static function conversationSql(array $classIds, string $alias = 'c'): string
    {
        if (!$classIds) {
            return '1 = 0';
        }
        $in = implode(',', array_map('intval', $classIds));
        return "(
            ({$alias}.type = 'class' AND {$alias}.class_id IN ({$in}))
            OR ({$alias}.type IN ('group', 'direct')
                AND EXISTS (
                    SELECT 1 FROM chat_participants scp
                    INNER JOIN student_department_enrollments sce ON sce.student_id = scp.user_id
                    WHERE scp.conversation_id = {$alias}.id AND scp.user_role = 'student'
                      AND sce.class_id IN ({$in}) AND sce.status = 'active' AND sce.deleted_at IS NULL
                )
                AND ({$alias}.type = 'group' OR NOT EXISTS (
                    SELECT 1 FROM chat_participants scs
                    WHERE scs.conversation_id = {$alias}.id AND scs.user_role <> 'student'
                ))
            )
        )";
    }

    public static function mayRead(\PDO $db, int $teacherId, int $conversationId): bool
    {
        $ids = array_column(self::streams($db, $teacherId), 'id');
        if (!$ids) {
            return false;
        }
        $stmt = $db->prepare('SELECT 1 FROM chat_conversations c WHERE c.id = ? AND c.deleted_at IS NULL AND ' . self::conversationSql($ids));
        $stmt->execute([$conversationId]);
        return (bool) $stmt->fetchColumn();
    }

    /** Was this attachment ("/uploads/chat/...") sent in a chat this class teacher may read? */
    public static function mayOpenAttachment(\PDO $db, int $teacherId, string $attachment): bool
    {
        $ids = array_column(self::streams($db, $teacherId), 'id');
        if (!$ids) {
            return false;
        }
        $stmt = $db->prepare(
            'SELECT 1 FROM chat_messages m INNER JOIN chat_conversations c ON c.id = m.conversation_id
              WHERE m.attachment = ? AND c.deleted_at IS NULL AND ' . self::conversationSql($ids) . \eSpace\App\Services\ChatService::notDeleted($db, 'm') . ' LIMIT 1'
        );
        $stmt->execute([$attachment]);
        return (bool) $stmt->fetchColumn();
    }
}
