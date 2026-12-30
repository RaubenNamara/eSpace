<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\App\Utils\MimeType;
use eSpace\App\Utils\ChatHtml;
use eSpace\App\Support\StudentAccess;
use PDO;

/**
 * Chat Service
 *
 * Shared logic for the messaging feature, used by Student/Teacher/HOD/Admin ChatControllers.
 * Participants are identified by an (id, role) pair rather than a single `users.id` FK, because
 * this app resolves identity per-role (students/teachers/hods/admins each have their own table
 * with an independently auto-incrementing id) - the same pattern every other controller in this
 * app uses via $_SESSION['user_id'] + $_SESSION['role'].
 */
class ChatService
{
    private const MAX_FILE_SIZE = 25 * 1024 * 1024; // 25MB
    private const UPLOAD_SUBDIR = 'chat';

    /** A user counts as "online" if their last heartbeat was within this many seconds. */
    private const ONLINE_THRESHOLD_SECONDS = 90;

    /** "typing..." / "recording audio..." shows while the last report is this fresh (the composer re-reports every few seconds). */
    private const ACTIVITY_FRESH_SECONDS = 6;

    /** chat_participants.last_delivered_at / activity / activity_at exist (migration 140) */
    private static ?bool $liveColumns = null;

    /**
     * Names and online status already looked up in this request, by "role:id". A chat list or a
     * page of messages names the same few people over and over; without this every mention was its
     * own query (thousands per poll for the admin's monitor). preloadPeople() fills these in bulk.
     * @var array<string, string>
     */
    private array $nameCache = [];
    /** @var array<string, array{is_online: bool, last_active_at: ?string, seen_seconds_ago: ?int}> */
    private array $presenceCache = [];

    /** MIME type => attachment category */
    private const ALLOWED_MIME = [
        'image/jpeg' => 'image',
        'image/png' => 'image',
        'image/gif' => 'image',
        'image/webp' => 'image',
        'audio/webm' => 'audio',
        'audio/ogg' => 'audio',
        'audio/mpeg' => 'audio',
        'audio/mp4' => 'audio',
        'audio/wav' => 'audio',
        'audio/x-wav' => 'audio',
        'video/mp4' => 'video',
        'video/webm' => 'video',
        'application/pdf' => 'file',
        'application/msword' => 'file',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'file',
    ];

    public function getDb(): PDO
    {
        return \eSpace\Config\Database::getInstance();
    }

    /**
     * Resolve a display name for a participant by (id, role)
     */
    public function getUserName(int $id, string $role): string
    {
        $key = "{$role}:{$id}";
        if (isset($this->nameCache[$key])) {
            return $this->nameCache[$key];
        }
        $db = $this->getDb();

        if ($role === 'student') {
            $stmt = $db->prepare("SELECT first_name, last_name FROM students WHERE id = :id");
        } elseif ($role === 'teacher') {
            $stmt = $db->prepare("SELECT first_name, last_name FROM teachers WHERE id = :id");
        } elseif ($role === 'hod') {
            $stmt = $db->prepare(
                "SELECT t.first_name, t.last_name FROM hods h
                 LEFT JOIN teachers t ON h.teacher_id = t.id
                 WHERE h.id = :id"
            );
        } else {
            $stmt = $db->prepare("SELECT username as first_name, '' as last_name FROM users WHERE id = :id");
        }

        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $this->nameCache[$key] = self::nameOf($row ?: null, $role);
    }

    private static function nameOf(?array $row, string $role): string
    {
        if (!$row || empty($row['first_name'])) {
            return ucfirst($role);
        }
        return trim($row['first_name'] . ' ' . ($row['last_name'] ?? ''));
    }

    /** online = a heartbeat within ONLINE_THRESHOLD_SECONDS and no sign-out since */
    private static function presenceOf(?array $row): array
    {
        $lastActiveAt = $row['last_active_at'] ?? null;
        // Measured against MySQL's own clock - the same one that wrote last_active_at (NOW()). PHP's
        // clock is UTC while MySQL's can be local time, which used to keep people "online" for hours.
        $seenAgo = isset($row['seen_ago']) && $row['seen_ago'] !== null ? max(0, (int) $row['seen_ago']) : null;
        $isOnline = $seenAgo !== null && $seenAgo <= self::ONLINE_THRESHOLD_SECONDS
            // signed out since their last activity: offline at once
            && !(!empty($row['signed_out_at']) && $row['signed_out_at'] >= $lastActiveAt);

        return ['is_online' => $isOnline, 'last_active_at' => $lastActiveAt, 'seen_seconds_ago' => $seenAgo];
    }

    /**
     * Look up the names and online status of many people at once - one query per role instead of
     * two per person - so getUserName() / getUserPresence() answer them from the cache.
     * @param array<int, array{0: int, 1: string}> $people [id, role] pairs
     */
    public function preloadPeople(array $people): void
    {
        $byRole = [];
        foreach ($people as [$id, $role]) {
            if (!isset($this->nameCache["{$role}:{$id}"]) || !isset($this->presenceCache["{$role}:{$id}"])) {
                $byRole[$role][(int) $id] = true;
            }
        }
        $db = $this->getDb();
        foreach ($byRole as $role => $ids) {
            $table = match ($role) { 'student' => 'students', 'teacher' => 'teachers', 'hod' => 'hods', default => 'users' };
            $signedOut = \eSpace\App\Support\SignOut::column($table, 'p');
            $names = match ($role) {
                'student', 'teacher' => 'p.first_name, p.last_name',
                'hod' => 't.first_name, t.last_name',
                default => "p.username AS first_name, '' AS last_name",
            };
            $join = $role === 'hod' ? 'LEFT JOIN teachers t ON p.teacher_id = t.id' : '';
            foreach (array_chunk(array_keys($ids), 500) as $chunk) {
                $in = implode(',', array_map('intval', $chunk));
                $rows = $db->query(
                    "SELECT p.id, {$names}, p.last_active_at, TIMESTAMPDIFF(SECOND, p.last_active_at, NOW()) AS seen_ago, {$signedOut} AS signed_out_at
                     FROM {$table} p {$join} WHERE p.id IN ({$in})"
                )->fetchAll();
                $found = [];
                foreach ($rows as $row) {
                    $key = "{$role}:" . (int) $row['id'];
                    $found[(int) $row['id']] = true;
                    $this->nameCache[$key] = self::nameOf($row, $role);
                    $this->presenceCache[$key] = self::presenceOf($row);
                }
                foreach ($chunk as $id) {
                    if (!isset($found[$id])) {
                        $this->nameCache["{$role}:{$id}"] = ucfirst($role);
                        $this->presenceCache["{$role}:{$id}"] = self::presenceOf(null);
                    }
                }
            }
        }
    }

    /**
     * Online status for a participant by (id, role) - "online" means a presence heartbeat
     * (POST /presence/ping, sent periodically by the frontend while the app is open) landed
     * within the last ONLINE_THRESHOLD_SECONDS.
     */
    public function getUserPresence(int $id, string $role): array
    {
        $key = "{$role}:{$id}";
        if (isset($this->presenceCache[$key])) {
            return $this->presenceCache[$key];
        }
        $db = $this->getDb();

        $table = match ($role) { 'student' => 'students', 'teacher' => 'teachers', 'hod' => 'hods', default => 'users' };
        $signedOut = \eSpace\App\Support\SignOut::column($table, 'p');
        $stmt = $db->prepare("SELECT p.last_active_at, TIMESTAMPDIFF(SECOND, p.last_active_at, NOW()) AS seen_ago, {$signedOut} AS signed_out_at FROM {$table} p WHERE p.id = :id");

        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $this->presenceCache[$key] = self::presenceOf($row ?: null);
    }

    /**
     * Attach is_online/last_active_at to a list of rows that each already have 'id' and 'role'
     * keys (e.g. a contacts list) - used wherever a list of people, rather than a single
     * participant, needs a presence dot.
     */
    public function attachPresence(array $rows): array
    {
        $this->preloadPeople(array_map(fn ($r) => [(int) $r['id'], (string) $r['role']], $rows));
        foreach ($rows as &$row) {
            $presence = $this->getUserPresence((int) $row['id'], $row['role']);
            $row['is_online'] = $presence['is_online'];
            $row['last_active_at'] = $presence['last_active_at'];
        }
        unset($row);

        return $rows;
    }

    /**
     * Whether (userId, userRole) is a participant of $conversationId
     */
    public function isParticipant(int $conversationId, int $userId, string $userRole): bool
    {
        $stmt = $this->getDb()->prepare(
            "SELECT id FROM chat_participants WHERE conversation_id = :cid AND user_id = :uid AND user_role = :role"
        );
        $stmt->execute(['cid' => $conversationId, 'uid' => $userId, 'role' => $userRole]);
        return (bool) $stmt->fetch();
    }

    /**
     * Add a participant if not already present (idempotent)
     */
    public function ensureParticipant(int $conversationId, int $userId, string $userRole): void
    {
        $stmt = $this->getDb()->prepare(
            "INSERT IGNORE INTO chat_participants (conversation_id, user_id, user_role, joined_at)
             VALUES (:cid, :uid, :role, NOW())"
        );
        $stmt->execute(['cid' => $conversationId, 'uid' => $userId, 'role' => $userRole]);
    }

    /**
     * Clear this participant's own view of a conversation's history. This only stamps
     * chat_participants.cleared_at for (conversationId, userId, userRole) - it never touches
     * chat_messages, so the other participant(s) and admin monitoring (which reads
     * chat_messages directly and never joins chat_participants) are completely unaffected.
     * Returns false if the caller isn't actually a participant.
     */
    /**
     * How a super admin takes part in a chat: chat_participants.user_role / chat_messages.sender_role
     * are ENUMs without 'super_admin', so a super admin is 'admin' with their users.id (users ids
     * are unique across admins and super admins, so this names exactly one person).
     */
    public const SUPER_ADMIN_ROLE = 'admin';

    /**
     * The school's super admins, as chat contacts anyone signed in can message directly
     * ("Super admin" in New chat): active super_admin accounts, named by their username.
     */
    public function superAdminContacts(): array
    {
        [$in, $names] = $this->messageableSuperAdmins();
        $stmt = $this->getDb()->prepare(
            "SELECT id, username AS first_name, '' AS last_name, 'super_admin' AS role, 'Super admin' AS department_name
               FROM users WHERE role = 'super_admin' AND is_active = 1 AND deleted_at IS NULL AND username IN ({$in}) ORDER BY username"
        );
        $stmt->execute($names);
        return $this->attachPresence($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Which super admins students and teachers can message: by username, from CHAT_SUPER_ADMINS
     * in backend/.env (comma separated), else just "superadmin" - other super admin accounts
     * (a director, a deputy...) are not offered. [placeholders, usernames] for an IN (...).
     */
    private function messageableSuperAdmins(): array
    {
        $raw = (string) (\eSpace\Config\Config::get('CHAT_SUPER_ADMINS') ?: 'superadmin');
        $names = array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)), static fn ($n) => $n !== '')));
        $names = $names ?: ['superadmin'];
        return [implode(',', array_fill(0, count($names), '?')), $names];
    }

    /** Whether $id is a super admin students and teachers may message (active, and one of CHAT_SUPER_ADMINS) */
    public function isActiveSuperAdmin(int $id): bool
    {
        [$in, $names] = $this->messageableSuperAdmins();
        $stmt = $this->getDb()->prepare("SELECT 1 FROM users WHERE id = ? AND role = 'super_admin' AND is_active = 1 AND deleted_at IS NULL AND username IN ({$in})");
        $stmt->execute(array_merge([$id], $names));
        return (bool) $stmt->fetchColumn();
    }

    // ---- Blocking -------------------------------------------------------------------------------
    // A student, teacher or HOD can block the other person in a direct chat: from then on neither
    // can send there (the blocked person is told they can't message this person) until the
    // blocker unblocks. Group and class chats are not affected, and the super admin can't be
    // blocked (that is where learners and staff go for help). Nothing is deleted: the admin's
    // chat monitor still sees the whole chat. An HOD is the same person as their teacher account,
    // so 'hod' is kept as 'teacher' (the id is teachers.id in both).

    private bool $blockTableReady = false;

    private function ensureBlockTable(): void
    {
        if ($this->blockTableReady) {
            return;
        }
        $this->getDb()->exec(
            "CREATE TABLE IF NOT EXISTS chat_blocks (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                blocker_id INT UNSIGNED NOT NULL,
                blocker_role VARCHAR(20) NOT NULL,
                blocked_id INT UNSIGNED NOT NULL,
                blocked_role VARCHAR(20) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_chat_block (blocker_id, blocker_role, blocked_id, blocked_role),
                KEY idx_chat_blocked (blocked_id, blocked_role)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->blockTableReady = true;
    }

    private static function blockRole(string $role): string
    {
        return $role === 'hod' ? 'teacher' : $role;
    }

    /** The other person in a direct chat, or null (group/class chat, or nobody else) */
    private function directOther(int $conversationId, int $userId, string $userRole): ?array
    {
        $stmt = $this->getDb()->prepare(
            "SELECT cp.user_id, cp.user_role FROM chat_conversations c
             INNER JOIN chat_participants cp ON cp.conversation_id = c.id AND NOT (cp.user_id = :uid AND cp.user_role = :role)
             WHERE c.id = :cid AND c.type = 'direct' LIMIT 1"
        );
        $stmt->execute(['cid' => $conversationId, 'uid' => $userId, 'role' => $userRole]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? ['id' => (int) $row['user_id'], 'role' => (string) $row['user_role']] : null;
    }

    /**
     * Who has blocked whom in this chat, for the person looking:
     * can_block (a direct chat with a student or teacher), blocked_by_me, blocked_me.
     */
    public function blockState(int $conversationId, int $userId, string $userRole): array
    {
        $other = $this->directOther($conversationId, $userId, $userRole);
        if ($other === null || !in_array(self::blockRole($other['role']), ['student', 'teacher'], true)) {
            return ['can_block' => false, 'blocked_by_me' => false, 'blocked_me' => false];
        }
        $this->ensureBlockTable();
        $me = [$userId, self::blockRole($userRole)];
        $them = [$other['id'], self::blockRole($other['role'])];
        $stmt = $this->getDb()->prepare(
            "SELECT blocker_id, blocker_role FROM chat_blocks
             WHERE (blocker_id = ? AND blocker_role = ? AND blocked_id = ? AND blocked_role = ?)
                OR (blocker_id = ? AND blocker_role = ? AND blocked_id = ? AND blocked_role = ?)"
        );
        $stmt->execute([...$me, ...$them, ...$them, ...$me]);
        $byMe = false;
        $byThem = false;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
            if ((int) $b['blocker_id'] === $me[0] && $b['blocker_role'] === $me[1]) {
                $byMe = true;
            } else {
                $byThem = true;
            }
        }
        return ['can_block' => true, 'blocked_by_me' => $byMe, 'blocked_me' => $byThem];
    }

    /** Why this person can't send in this chat right now, or null if they can */
    public function sendBlockedReason(int $conversationId, int $userId, string $userRole): ?string
    {
        $state = $this->blockState($conversationId, $userId, $userRole);
        if ($state['blocked_by_me']) {
            return 'You blocked this person. Unblock them to send a message.';
        }
        if ($state['blocked_me']) {
            return "You can't send messages to this person.";
        }
        return null;
    }

    /** Block or unblock the other person in a direct chat. False when this chat can't be blocked. */
    public function setBlocked(int $conversationId, int $userId, string $userRole, bool $blocked): bool
    {
        $other = $this->directOther($conversationId, $userId, $userRole);
        if ($other === null || !in_array(self::blockRole($other['role']), ['student', 'teacher'], true)) {
            return false;
        }
        $this->ensureBlockTable();
        $params = [$userId, self::blockRole($userRole), $other['id'], self::blockRole($other['role'])];
        $sql = $blocked
            ? "INSERT IGNORE INTO chat_blocks (blocker_id, blocker_role, blocked_id, blocked_role) VALUES (?, ?, ?, ?)"
            : "DELETE FROM chat_blocks WHERE blocker_id = ? AND blocker_role = ? AND blocked_id = ? AND blocked_role = ?";
        $this->getDb()->prepare($sql)->execute($params);
        return true;
    }

    /**
     * Clears every chat this person is in, for them only (chat_participants.cleared_at, as
     * clearChat) - nothing is deleted, so the admin's chat monitor still has it all. Returns how
     * many chats were cleared.
     */
    public function clearAllChats(int $userId, string $userRole): int
    {
        $stmt = $this->getDb()->prepare(
            "UPDATE chat_participants SET cleared_at = NOW() WHERE user_id = :uid AND user_role = :role"
        );
        $stmt->execute(['uid' => $userId, 'role' => $userRole]);
        return $stmt->rowCount();
    }

    public function clearChat(int $conversationId, int $userId, string $userRole): bool
    {
        if (!$this->isParticipant($conversationId, $userId, $userRole)) {
            return false;
        }

        $stmt = $this->getDb()->prepare(
            "UPDATE chat_participants SET cleared_at = NOW()
             WHERE conversation_id = :cid AND user_id = :uid AND user_role = :role"
        );
        $stmt->execute(['cid' => $conversationId, 'uid' => $userId, 'role' => $userRole]);

        return true;
    }

    /**
     * Find an existing direct conversation between two participants, or create one
     */
    public function findOrCreateDirectConversation(int $aId, string $aRole, int $bId, string $bRole): int
    {
        $db = $this->getDb();

        $stmt = $db->prepare(
            "SELECT cp1.conversation_id
             FROM chat_participants cp1
             INNER JOIN chat_participants cp2 ON cp1.conversation_id = cp2.conversation_id
             INNER JOIN chat_conversations c ON c.id = cp1.conversation_id
             WHERE c.type = 'direct' AND c.deleted_at IS NULL
               AND cp1.user_id = :a_id AND cp1.user_role = :a_role
               AND cp2.user_id = :b_id AND cp2.user_role = :b_role"
        );
        $stmt->execute(['a_id' => $aId, 'a_role' => $aRole, 'b_id' => $bId, 'b_role' => $bRole]);
        $existing = $stmt->fetch();
        if ($existing) {
            return (int) $existing['conversation_id'];
        }

        $stmt = $db->prepare(
            "INSERT INTO chat_conversations (type, created_by, created_by_role, created_at, updated_at)
             VALUES ('direct', :created_by, :created_by_role, NOW(), NOW())"
        );
        $stmt->execute(['created_by' => $aId, 'created_by_role' => $aRole]);
        $conversationId = (int) $db->lastInsertId();

        $this->ensureParticipant($conversationId, $aId, $aRole);
        $this->ensureParticipant($conversationId, $bId, $bRole);

        return $conversationId;
    }

    /**
     * Find (or create) the group chat for a class/department pairing, syncing every currently
     * enrolled student into it as a participant.
     */
    public function findOrCreateClassConversation(int $classId, int $departmentId, int $creatorId, string $creatorRole): int
    {
        $db = $this->getDb();

        $stmt = $db->prepare(
            "SELECT id FROM chat_conversations WHERE type = 'class' AND class_id = :class_id AND department_id = :department_id AND deleted_at IS NULL"
        );
        $stmt->execute(['class_id' => $classId, 'department_id' => $departmentId]);
        $existing = $stmt->fetch();

        if ($existing) {
            $conversationId = (int) $existing['id'];
        } else {
            $stmt = $db->prepare(
                "SELECT c.name as class_name, c.stream_name, d.name as department_name
                 FROM classes c LEFT JOIN departments d ON d.id = :department_id
                 WHERE c.id = :class_id"
            );
            $stmt->execute(['class_id' => $classId, 'department_id' => $departmentId]);
            $meta = $stmt->fetch();
            $name = $meta
                ? trim(($meta['class_name'] ?? 'Class') . ($meta['stream_name'] ? ' - ' . $meta['stream_name'] : '') . ' (' . ($meta['department_name'] ?? '') . ')')
                : 'Class Chat';

            $stmt = $db->prepare(
                "INSERT INTO chat_conversations (type, name, created_by, created_by_role, class_id, department_id, created_at, updated_at)
                 VALUES ('class', :name, :created_by, :created_by_role, :class_id, :department_id, NOW(), NOW())"
            );
            $stmt->execute([
                'name' => $name,
                'created_by' => $creatorId,
                'created_by_role' => $creatorRole,
                'class_id' => $classId,
                'department_id' => $departmentId,
            ]);
            $conversationId = (int) $db->lastInsertId();
        }

        // Sync currently-enrolled students into the group (additive only - doesn't remove
        // students who since left the class, keeping this simple and idempotent).
        $chatEnabledFilter = StudentAccess::chatEnabledFilterSql($db, 's');
        $stmt = $db->prepare(
            "SELECT DISTINCT sde.student_id FROM student_department_enrollments sde
             JOIN students s ON s.id = sde.student_id AND s.deleted_at IS NULL{$chatEnabledFilter}
             WHERE sde.class_id = :class_id AND sde.department_id = :department_id
               AND sde.deleted_at IS NULL AND sde.status = 'active'"
        );
        $stmt->execute(['class_id' => $classId, 'department_id' => $departmentId]);
        foreach ($stmt->fetchAll() as $row) {
            $this->ensureParticipant($conversationId, (int) $row['student_id'], 'student');
        }

        return $conversationId;
    }

    /**
     * List conversations for a participant, each with the latest message preview, an unread
     * count, and a resolved display name (the other person for direct chats, the group/class
     * name otherwise).
     */
    /**
     * Whether migration 140 (delivered ticks, typing/recording) has run - until it has, chat keeps
     * working exactly as before, just without those extras.
     */
    private function hasLiveColumns(): bool
    {
        if (self::$liveColumns === null) {
            try {
                self::$liveColumns = \eSpace\App\Support\Schema::hasColumn($this->getDb(), 'chat_participants', 'activity_at');
            } catch (\PDOException $e) {
                self::$liveColumns = false;
            }
        }
        return self::$liveColumns;
    }

    /**
     * This person's eSpace has just fetched their chats, so every message sent to them so far has
     * reached them (two grey ticks for the sender). Called from the chat list and the unread badge,
     * which every open eSpace polls.
     */
    public function markDelivered(int $userId, string $userRole): void
    {
        if (!$this->hasLiveColumns()) {
            return;
        }
        $this->getDb()->prepare(
            "UPDATE chat_participants SET last_delivered_at = NOW() WHERE user_id = :uid AND user_role = :role"
        )->execute(['uid' => $userId, 'role' => $userRole]);
    }

    /**
     * Report that this participant is typing / recording a voice note in a conversation, or has
     * stopped (null).
     */
    public function setActivity(int $conversationId, int $userId, string $userRole, ?string $activity): void
    {
        if (!$this->hasLiveColumns()) {
            return;
        }
        $activity = in_array($activity, ['typing', 'recording'], true) ? $activity : null;
        $this->getDb()->prepare(
            "UPDATE chat_participants SET activity = :a, activity_at = " . ($activity === null ? 'NULL' : 'NOW()') . "
             WHERE conversation_id = :cid AND user_id = :uid AND user_role = :role"
        )->execute(['a' => $activity, 'cid' => $conversationId, 'uid' => $userId, 'role' => $userRole]);
    }

    /**
     * Who else in the conversation is typing or recording right now.
     * @return array<int, array{name: string, activity: string}>
     */
    public function getActivity(int $conversationId, int $userId, string $userRole): array
    {
        if (!$this->hasLiveColumns()) {
            return [];
        }
        $stmt = $this->getDb()->prepare(
            "SELECT user_id, user_role, activity FROM chat_participants
             WHERE conversation_id = :cid AND activity IS NOT NULL
               AND activity_at >= NOW() - INTERVAL " . self::ACTIVITY_FRESH_SECONDS . " SECOND
               AND NOT (user_id = :uid AND user_role = :role)"
        );
        $stmt->execute(['cid' => $conversationId, 'uid' => $userId, 'role' => $userRole]);
        return array_map(fn($r) => [
            'name' => $this->getUserName((int) $r['user_id'], $r['user_role']),
            'activity' => $r['activity'],
        ], $stmt->fetchAll());
    }

    /**
     * Live status for an open conversation: who is typing/recording, and for a direct chat the
     * other person's online / last-seen. Polled alongside the messages.
     */
    public function getThreadStatus(int $conversationId, int $userId, string $userRole): array
    {
        $stmt = $this->getDb()->prepare(
            "SELECT c.type, cp.user_id, cp.user_role FROM chat_conversations c
             LEFT JOIN chat_participants cp ON cp.conversation_id = c.id AND NOT (cp.user_id = :uid AND cp.user_role = :role)
             WHERE c.id = :cid LIMIT 1"
        );
        $stmt->execute(['cid' => $conversationId, 'uid' => $userId, 'role' => $userRole]);
        $row = $stmt->fetch();
        $presence = ($row && $row['type'] === 'direct' && $row['user_id'] !== null)
            ? $this->getUserPresence((int) $row['user_id'], $row['user_role'])
            : null;

        return [
            'activity' => $this->getActivity($conversationId, $userId, $userRole),
            'presence' => $presence,
            'block' => $this->blockState($conversationId, $userId, $userRole),
        ];
    }

    /**
     * How far the slowest other participant has got: [read up to, delivered up to] (MySQL
     * datetimes, null = not yet). A message of mine is read / delivered once it is at or before
     * these - in a group that means every other member, as on WhatsApp.
     */
    private function othersProgress(array $others): array
    {
        $readUpTo = null;
        $deliveredUpTo = null;
        foreach (array_values($others) as $i => $o) {
            $read = $o['last_read_at'];
            $delivered = max((string) $o['last_read_at'], (string) ($o['last_delivered_at'] ?? '')) ?: null;
            $readUpTo = $i === 0 ? $read : ($read === null || $readUpTo === null ? null : min($readUpTo, $read));
            $deliveredUpTo = $i === 0 ? $delivered : ($delivered === null || $deliveredUpTo === null ? null : min($deliveredUpTo, $delivered));
        }
        return [$readUpTo, $deliveredUpTo];
    }

    private static function tickStatus(string $createdAt, ?string $readUpTo, ?string $deliveredUpTo): string
    {
        if ($readUpTo !== null && $createdAt <= $readUpTo) {
            return 'read';
        }
        return $deliveredUpTo !== null && $createdAt <= $deliveredUpTo ? 'delivered' : 'sent';
    }

    // ---- Deleting a message ----
    // A student can delete their own message until someone else in the chat has seen it. It is marked,
    // not removed: it leaves the chat, the previews and the counts for everyone, and only the super
    // admin still sees it, with a red cross (in the monitor, and in their own messages).

    /** SQL that leaves out deleted messages; empty on a database without migration 194 yet */
    public static function notDeleted(PDO $db, string $alias = 'chat_messages'): string
    {
        return \eSpace\App\Support\Schema::hasColumn($db, 'chat_messages', 'deleted_at') ? " AND {$alias}.deleted_at IS NULL" : '';
    }

    /**
     * Delete those of these messages that are this person's own and that nobody else has seen.
     *
     * @param list<int> $ids
     * @return int how many were deleted
     */
    public function deleteUnseen(int $conversationId, int $userId, string $userRole, array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $live = self::notDeleted($this->getDb(), 'm');
        if (!$ids || $live === '') {
            return 0;
        }
        $in = implode(',', $ids);
        $stmt = $this->getDb()->prepare(
            "UPDATE chat_messages m SET m.deleted_at = NOW()
             WHERE m.id IN ({$in}) AND m.conversation_id = ? AND m.sender_id = ? AND m.sender_role = ? AND m.call_id IS NULL{$live}
               AND NOT EXISTS (
                    SELECT 1 FROM chat_participants p WHERE p.conversation_id = m.conversation_id
                      AND NOT (p.user_id = m.sender_id AND p.user_role = m.sender_role) AND p.last_read_at >= m.created_at)"
        );
        $stmt->execute([$conversationId, $userId, $userRole]);
        return $stmt->rowCount();
    }

    public function listConversations(int $userId, string $userRole, bool $hideClearedEmpty = false): array
    {
        $db = $this->getDb();
        $this->markDelivered($userId, $userRole);

        $stmt = $db->prepare(
            "SELECT c.id, c.type, c.name, c.class_id, c.department_id, c.updated_at, cp.last_read_at, cp.cleared_at
             FROM chat_conversations c
             INNER JOIN chat_participants cp ON cp.conversation_id = c.id AND cp.user_id = :uid AND cp.user_role = :role
             WHERE c.deleted_at IS NULL
             ORDER BY c.updated_at DESC"
        );
        $stmt->execute(['uid' => $userId, 'role' => $userRole]);
        $conversations = $stmt->fetchAll();

        $result = [];
        foreach ($conversations as $conv) {
            $displayName = $conv['name'];
            $presence = ['is_online' => false, 'last_active_at' => null];
            $other = null;

            if ($conv['type'] === 'direct') {
                $stmt = $db->prepare(
                    "SELECT user_id, user_role FROM chat_participants
                     WHERE conversation_id = :cid AND NOT (user_id = :uid AND user_role = :role) LIMIT 1"
                );
                $stmt->execute(['cid' => $conv['id'], 'uid' => $userId, 'role' => $userRole]);
                $other = $stmt->fetch();
                $displayName = $other ? $this->getUserName((int) $other['user_id'], $other['user_role']) : 'Unknown';
                if ($other) {
                    $presence = $this->getUserPresence((int) $other['user_id'], $other['user_role']);
                }
            }

            $lastMessageSql = "SELECT message, attachment_type, attachment_name, sender_id, sender_role, created_at
                 FROM chat_messages WHERE conversation_id = :cid" . self::notDeleted($db);
            $lastMessageParams = ['cid' => $conv['id']];
            if ($conv['cleared_at']) {
                $lastMessageSql .= " AND created_at > :cleared_at";
                $lastMessageParams['cleared_at'] = $conv['cleared_at'];
            }
            $lastMessageSql .= " ORDER BY created_at DESC LIMIT 1";
            $stmt = $db->prepare($lastMessageSql);
            $stmt->execute($lastMessageParams);
            $lastMessage = $stmt->fetch();
            // cleared, and nothing said since: off this person's list until someone writes again
            if ($hideClearedEmpty && $conv['cleared_at'] && !$lastMessage) {
                continue;
            }

            // ticks beside my own last message in the list, as on WhatsApp
            $lastStatus = null;
            if ($lastMessage && (int) $lastMessage['sender_id'] === $userId && $lastMessage['sender_role'] === $userRole) {
                $deliveredCol = $this->hasLiveColumns() ? 'last_delivered_at' : 'NULL AS last_delivered_at';
                $st = $db->prepare(
                    "SELECT last_read_at, {$deliveredCol} FROM chat_participants
                     WHERE conversation_id = :cid AND NOT (user_id = :uid AND user_role = :role)"
                );
                $st->execute(['cid' => $conv['id'], 'uid' => $userId, 'role' => $userRole]);
                [$readUpTo, $deliveredUpTo] = $this->othersProgress($st->fetchAll());
                $lastStatus = self::tickStatus($lastMessage['created_at'], $readUpTo, $deliveredUpTo);
            }

            $unreadWhere = "conversation_id = :cid AND NOT (sender_id = :uid AND sender_role = :role)" . self::notDeleted($db);
            $params = ['cid' => $conv['id'], 'uid' => $userId, 'role' => $userRole];
            if ($conv['last_read_at']) {
                $unreadWhere .= " AND created_at > :last_read_at";
                $params['last_read_at'] = $conv['last_read_at'];
            }
            if ($conv['cleared_at']) {
                $unreadWhere .= " AND created_at > :cleared_at";
                $params['cleared_at'] = $conv['cleared_at'];
            }
            $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM chat_messages WHERE {$unreadWhere}");
            $stmt->execute($params);
            $unread = (int) $stmt->fetch()['cnt'];

            $result[] = [
                'id' => (int) $conv['id'],
                'type' => $conv['type'],
                'name' => $displayName,
                'class_id' => $conv['class_id'] ? (int) $conv['class_id'] : null,
                'department_id' => $conv['department_id'] ? (int) $conv['department_id'] : null,
                'updated_at' => $conv['updated_at'],
                'is_online' => $presence['is_online'],
                'last_active_at' => $presence['last_active_at'],
                // Who a direct chat is with (lets a list be split into students and colleagues)
                'other_id' => $other ? (int) $other['user_id'] : null,
                'other_role' => $other ? $other['user_role'] : null,
                'last_message' => $lastMessage ? [
                    'message' => $lastMessage['message'],
                    'attachment_type' => self::isVoiceNoteName($lastMessage['attachment_name'] ?? null) ? 'audio' : $lastMessage['attachment_type'],
                    'sender_name' => $this->getUserName((int) $lastMessage['sender_id'], $lastMessage['sender_role']),
                    'is_mine' => (int) $lastMessage['sender_id'] === $userId && $lastMessage['sender_role'] === $userRole,
                    'status' => $lastStatus,
                    'created_at' => $lastMessage['created_at'],
                ] : null,
                'unread_count' => $unread,
                // someone typing / recording here right now ("typing..." in the list, like WhatsApp)
                'activity' => $this->getActivity((int) $conv['id'], $userId, $userRole),
            ];
        }

        return $result;
    }

    /**
     * Total unread message count across every conversation this participant is in - a single
     * lean query for the header's Messages badge, rather than the heavier per-conversation
     * breakdown listConversations() computes (N+1 queries for previews/presence it doesn't need).
     */
    public function totalUnreadCount(int $userId, string $userRole): int
    {
        $this->markDelivered($userId, $userRole);
        $stmt = $this->getDb()->prepare(
            "SELECT COUNT(*) as cnt
             FROM chat_messages m
             INNER JOIN chat_participants cp ON cp.conversation_id = m.conversation_id
                 AND cp.user_id = :uid AND cp.user_role = :role
             WHERE NOT (m.sender_id = :uid2 AND m.sender_role = :role2)
               AND (cp.last_read_at IS NULL OR m.created_at > cp.last_read_at)
               AND (cp.cleared_at IS NULL OR m.created_at > cp.cleared_at)" . self::notDeleted($this->getDb(), 'm')
        );
        $stmt->execute(['uid' => $userId, 'role' => $userRole, 'uid2' => $userId, 'role2' => $userRole]);
        return (int) $stmt->fetch()['cnt'];
    }

    /**
     * Get messages in a conversation (oldest first), each with sender name and a quoted preview
     * of the message it's replying to, if any. Marks the conversation read for this participant.
     */
    public function getMessages(int $conversationId, int $userId, string $userRole, int $limit = 100): array
    {
        $db = $this->getDb();

        // Ticks, as in WhatsApp: one grey = sent, two grey = delivered to everyone else (their
        // eSpace has fetched it), two blue = read by everyone else. In a group that means every
        // other member, so a busy class chat mostly shows delivered.
        $deliveredCol = $this->hasLiveColumns() ? 'last_delivered_at' : 'NULL AS last_delivered_at';
        $stmt = $db->prepare(
            "SELECT user_id, user_role, last_read_at, {$deliveredCol}, cleared_at FROM chat_participants
             WHERE conversation_id = :cid"
        );
        $stmt->execute(['cid' => $conversationId]);
        $participants = $stmt->fetchAll();

        $selfClearedAt = null;
        $others = [];
        foreach ($participants as $p) {
            if ((int) $p['user_id'] === $userId && $p['user_role'] === $userRole) {
                $selfClearedAt = $p['cleared_at'];
            } else {
                $others[] = $p;
            }
        }
        [$readUpTo, $deliveredUpTo] = $this->othersProgress($others);
        // a student may delete what nobody else has seen; the super admin still sees what was deleted
        $live = self::notDeleted($db, 'm');
        $mayDelete = $live !== '' && $userRole === 'student';
        $anyoneReadUpTo = max(array_map(fn ($o) => (string) $o['last_read_at'], $others) ?: ['']);
        $hide = $userRole !== self::SUPER_ADMIN_ROLE;

        $sql = "SELECT m.*, r.message as reply_message, r.sender_id as reply_sender_id, r.sender_role as reply_sender_role
             FROM chat_messages m
             LEFT JOIN chat_messages r ON m.reply_to_id = r.id" . ($hide ? self::notDeleted($db, 'r') : '') . "
             WHERE m.conversation_id = :cid" . ($hide ? $live : '');
        if ($selfClearedAt !== null) {
            $sql .= " AND m.created_at > :cleared_at";
        }
        $sql .= " ORDER BY m.created_at DESC LIMIT :limit";

        $stmt = $db->prepare($sql);
        $stmt->bindValue('cid', $conversationId, PDO::PARAM_INT);
        if ($selfClearedAt !== null) {
            $stmt->bindValue('cleared_at', $selfClearedAt);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = array_reverse($stmt->fetchAll());
        $this->preloadSenders($rows);

        $messages = array_map(function ($row) use ($userId, $userRole, $readUpTo, $deliveredUpTo, $mayDelete, $anyoneReadUpTo) {
            $isMine = (int) $row['sender_id'] === $userId && $row['sender_role'] === $userRole;
            $status = $isMine ? self::tickStatus($row['created_at'], $readUpTo, $deliveredUpTo) : null;

            return [
                'id' => (int) $row['id'],
                'sender_id' => (int) $row['sender_id'],
                'sender_role' => $row['sender_role'],
                'sender_name' => $this->getUserName((int) $row['sender_id'], $row['sender_role']),
                'is_mine' => $isMine,
                'is_read' => $status === 'read',
                'status' => $status,
                'can_delete' => $isMine && $mayDelete && empty($row['call_id']) && $row['created_at'] > $anyoneReadUpTo,
                'deleted_at' => $row['deleted_at'] ?? null,
                'message' => $row['message'],
                // the formatted version (cleaned when it was sent), or null for a plain message
                'message_html' => $row['message_html'] ?? null,
                'attachment' => $row['attachment'],
                'attachment_type' => self::isVoiceNoteName($row['attachment_name'] ?? null) ? 'audio' : $row['attachment_type'],
                'attachment_name' => $row['attachment_name'],
                'attachment_size' => $row['attachment_size'] ? (int) $row['attachment_size'] : null,
                'reply_to' => $row['reply_to_id'] ? [
                    'id' => (int) $row['reply_to_id'],
                    'message' => $row['reply_message'] ?? 'Deleted message',
                    'sender_name' => $row['reply_sender_id'] !== null ? $this->getUserName((int) $row['reply_sender_id'], $row['reply_sender_role']) : null,
                ] : null,
                // the line a voice call left (CallService)
                'is_call' => !empty($row['call_id']),
                'created_at' => $row['created_at'],
            ];
        }, $rows);

        $stmt = $db->prepare(
            "UPDATE chat_participants SET last_read_at = NOW()" . ($this->hasLiveColumns() ? ', last_delivered_at = NOW()' : '') . " WHERE conversation_id = :cid AND user_id = :uid AND user_role = :role"
        );
        $stmt->execute(['cid' => $conversationId, 'uid' => $userId, 'role' => $userRole]);

        return $messages;
    }

    /**
     * The text of a message being sent, from the request: [plain text, formatted HTML or null].
     * A formatted message (message_html) is cleaned by ChatHtml, and its plain text - kept in
     * `message` for previews, search, notifications and older apps - is made from that cleaned
     * HTML, not taken from the browser. Throws InvalidArgumentException for a message that is
     * too long.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function messageFrom(array $data): array
    {
        $html = $data['message_html'] ?? null;
        if (is_string($html) && trim($html) !== '') {
            $clean = ChatHtml::clean($html);
            return [$clean['text'], $clean['html']];
        }
        $message = trim((string) ($data['message'] ?? ''));
        if (mb_strlen($message) > ChatHtml::MAX_TEXT) {
            throw new \InvalidArgumentException('This message is too long.');
        }
        return [$message, null];
    }

    /** chat_messages.message_html (migration 168), added here too if a database hasn't had it yet */
    private function ensureHtmlColumn(): void
    {
        static $done = false;
        if (!$done) {
            $this->getDb()->exec('ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS message_html MEDIUMTEXT NULL AFTER message');
            $done = true;
        }
    }

    /**
     * Send a message (text and/or an already-uploaded attachment) into a conversation and bump
     * the conversation's updated_at so it sorts to the top of the list.
     */
    public function sendMessage(int $conversationId, int $senderId, string $senderRole, string $message, ?array $attachment, ?int $replyToId, ?string $messageHtml = null): int
    {
        $db = $this->getDb();
        if ($messageHtml !== null) {
            $this->ensureHtmlColumn();
        }

        $stmt = $db->prepare(
            "INSERT INTO chat_messages
                (conversation_id, sender_id, sender_role, message, " . ($messageHtml !== null ? 'message_html, ' : '') . "reply_to_id, attachment, attachment_type, attachment_name, attachment_size, created_at)
             VALUES
                (:cid, :sender_id, :sender_role, :message, " . ($messageHtml !== null ? ':message_html, ' : '') . ":reply_to_id, :attachment, :attachment_type, :attachment_name, :attachment_size, NOW())"
        );
        $stmt->execute(($messageHtml !== null ? ['message_html' => $messageHtml] : []) + [
            'cid' => $conversationId,
            'sender_id' => $senderId,
            'sender_role' => $senderRole,
            'message' => $message,
            'reply_to_id' => $replyToId,
            'attachment' => $attachment['url'] ?? null,
            'attachment_type' => $attachment['category'] ?? null,
            'attachment_name' => $attachment['name'] ?? null,
            'attachment_size' => $attachment['size'] ?? null,
        ]);
        $messageId = (int) $db->lastInsertId();

        $stmt = $db->prepare("UPDATE chat_conversations SET updated_at = NOW() WHERE id = :id");
        $stmt->execute(['id' => $conversationId]);

        // the message is out, so the sender is no longer "typing..."
        $this->setActivity($conversationId, $senderId, $senderRole, null);

        if ($attachment === null && ($senderRole === 'student' || $senderRole === 'teacher')) {
            try {
                $this->greetingAutoReply($conversationId, $message);
            } catch (\Throwable $e) {
                error_log('Chat auto-reply: ' . $e->getMessage());
            }
        }

        return $messageId;
    }

    // What the super admin's chat says, by itself, to a message that is only a greeting
    public const GREETING_REPLY = "Hello, and thank you for reaching out. How may we help you? Please write your question or the problem you have, and we will get back to you as soon as we can.\n\n(Automatic reply)";

    /**
     * A student or teacher who only greets the super admin ("hi", "good morning sir") gets an
     * automatic reply asking how we may help. A message about a problem gets none - a person answers
     * it. Only in a direct chat with a messageable super admin, and not when the super admin has
     * written in that chat in the last 12 hours (no repeat replies, none mid-conversation).
     */
    private function greetingAutoReply(int $conversationId, string $message): void
    {
        if (!self::isOnlyGreeting($message)) {
            return;
        }
        $db = $this->getDb();
        $stmt = $db->prepare(
            "SELECT p.user_id FROM chat_conversations c
               JOIN chat_participants p ON p.conversation_id = c.id AND p.user_role = :role
              WHERE c.id = :cid AND c.type = 'direct' LIMIT 1"
        );
        $stmt->execute(['role' => self::SUPER_ADMIN_ROLE, 'cid' => $conversationId]);
        $adminId = (int) $stmt->fetchColumn();
        if (!$adminId || !$this->isActiveSuperAdmin($adminId)) {
            return;
        }
        $recent = $db->prepare(
            "SELECT 1 FROM chat_messages WHERE conversation_id = :cid AND sender_role = :role
               AND created_at > (NOW() - INTERVAL 12 HOUR) LIMIT 1"
        );
        $recent->execute(['cid' => $conversationId, 'role' => self::SUPER_ADMIN_ROLE]);
        if ($recent->fetchColumn()) {
            return;
        }
        $this->sendMessage($conversationId, $adminId, self::SUPER_ADMIN_ROLE, htmlspecialchars(self::GREETING_REPLY, ENT_QUOTES, 'UTF-8'), null, null);
    }

    /**
     * True when a message is nothing but a greeting - "hi", "Hello sir!", "good morning admin",
     * "hey, how are you?", "oli otya" - with no question or problem in it.
     */
    public static function isOnlyGreeting(string $message): bool
    {
        $text = mb_strtolower(trim(html_entity_decode(strip_tags($message), ENT_QUOTES, 'UTF-8')));
        if ($text === '' || mb_strlen($text) > 80) {
            return false;
        }
        // letters and spaces only (punctuation and emoji dropped); "good morning" -> words
        $words = preg_split('/\s+/u', trim((string) preg_replace('/[^\p{L}\s]+/u', ' ', $text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$words) {
            return false;
        }
        $greetings = ['hi', 'hii', 'hiii', 'hello', 'helo', 'hallo', 'hey', 'heyy', 'greetings', 'morning', 'afternoon',
            'evening', 'howdy', 'yo', 'sup', 'wassup', 'whatsup', 'salut', 'jambo', 'habari', 'otya', 'gyebale', 'wasuze',
            'osiibye', 'mwasuze', 'mwasibye', 'agandi', 'oraire', 'oriregye', 'kopere', 'mirembe'];
        $fillers = ['good', 'day', 'night', 'sir', 'madam', 'maam', 'mam', 'admin', 'superadmin', 'super', 'dear', 'there',
            'mr', 'mrs', 'ms', 'teacher', 'and', 'how', 'are', 'you', 'u', 'r', 'doing', 'is', 'it', 'going', 'fine', 'well',
            'hope', 'im', 'i', 'am', 'all', 'everyone', 'team', 'tusome', 'oli', 'ko', 'nyabo', 'ssebo', 'mukama', 'nnyabo',
            'please', 'pliz', 'plz', 'o', 'oh', 'your', 'the', 'a', 'to', 'very', 'nice', 'kale', 'ota', 'ki', 'sana', 'ne'];
        $sawGreeting = false;
        foreach ($words as $w) {
            if (in_array($w, $greetings, true)) {
                $sawGreeting = true;
            } elseif (!in_array($w, $fillers, true)) {
                return false; // a word that says something more - a person should answer
            }
        }
        return $sawGreeting || in_array('good', $words, true) && (in_array('day', $words, true) || in_array('night', $words, true));
    }

    /**
     * List conversations for admin monitoring. When $departmentId is null, every
     * conversation is in scope; otherwise only conversations touching that department (a
     * participating teacher of that department, a participating student enrolled in that
     * department, or a class conversation tagged with that department) are included. Unlike
     * listConversations(), the caller isn't a real participant, so every participant is listed
     * instead of resolving a single "other person" name, and there's no unread count.
     * $classIds: only these streams' chats, for their class teacher (Support\StreamChatAccess).
     */
    public function listConversationsInScope(?int $departmentId, ?int $viewerId = null, ?string $viewerRole = null, ?array $classIds = null): array
    {
        $db = $this->getDb();

        $where = ['c.deleted_at IS NULL'];
        $params = [];

        if ($departmentId !== null) {
            $where[] = "(
                c.department_id = :dept_direct
                OR EXISTS (
                    SELECT 1 FROM chat_participants cp
                    INNER JOIN teachers t ON cp.user_id = t.id AND cp.user_role = 'teacher'
                    WHERE cp.conversation_id = c.id AND t.department_id = :dept_teacher
                )
                OR EXISTS (
                    SELECT 1 FROM chat_participants cp
                    INNER JOIN student_department_enrollments sde ON cp.user_id = sde.student_id AND cp.user_role = 'student'
                    WHERE cp.conversation_id = c.id AND sde.department_id = :dept_student AND sde.deleted_at IS NULL AND sde.status = 'active'
                )
            )";
            $params['dept_direct'] = $departmentId;
            $params['dept_teacher'] = $departmentId;
            $params['dept_student'] = $departmentId;
        }

        if ($classIds !== null) {
            $where[] = \eSpace\App\Support\StreamChatAccess::conversationSql($classIds);
        }

        $sql = "SELECT c.id, c.type, c.name, c.class_id, c.department_id, c.updated_at
                FROM chat_conversations c
                WHERE " . implode(' AND ', $where) . "
                ORDER BY c.updated_at DESC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $conversations = $stmt->fetchAll();
        if (!$conversations) {
            return [];
        }

        // Everything the list needs, in a handful of queries for all the chats together (this list is
        // polled every few seconds and can hold hundreds of chats with a whole class in each):
        // every chat's members, their names and online status, and every chat's last message.
        $seesDeleted = $viewerRole === 'super_admin';
        $membersOf = [];
        $lastOf = [];
        $people = [];
        foreach (array_chunk(array_map(fn ($c) => (int) $c['id'], $conversations), 500) as $chunk) {
            $in = implode(',', $chunk);
            foreach ($db->query("SELECT conversation_id, user_id, user_role FROM chat_participants WHERE conversation_id IN ({$in})")->fetchAll() as $p) {
                $membersOf[(int) $p['conversation_id']][] = $p;
                $people[] = [(int) $p['user_id'], $p['user_role']];
            }
            $last = $db->query(
                "SELECT m.*
                 FROM chat_messages m
                 INNER JOIN (SELECT conversation_id, MAX(id) AS id FROM chat_messages WHERE conversation_id IN ({$in})" . ($seesDeleted ? '' : self::notDeleted($db)) . " GROUP BY conversation_id) x ON x.id = m.id"
            )->fetchAll();
            foreach ($last as $m) {
                $lastOf[(int) $m['conversation_id']] = $m;
                $people[] = [(int) $m['sender_id'], $m['sender_role']];
            }
        }
        $this->preloadPeople($people);

        // What this admin has not seen yet, chat by chat (the light-green count on the list)
        $unreadOf = $viewerId ? $this->monitorUnread($viewerId, (string) $viewerRole, array_map(fn ($c) => (int) $c['id'], $conversations)) : [];

        $result = [];
        foreach ($conversations as $conv) {
            $participants = array_map(
                fn($p) => array_merge(
                    ['id' => (int) $p['user_id'], 'role' => $p['user_role'], 'name' => $this->getUserName((int) $p['user_id'], $p['user_role'])],
                    $this->getUserPresence((int) $p['user_id'], $p['user_role'])
                ),
                $membersOf[(int) $conv['id']] ?? []
            );
            $last = $lastOf[(int) $conv['id']] ?? null;

            $displayName = $conv['name'] ?: implode(' & ', array_column($participants, 'name'));

            // A class or group chat sends how many are in it, not who: the admin's monitor never
            // lists a whole class of learners by name. A direct chat still names its two people.
            $roles = array_count_values(array_column($participants, 'role'));
            $members = [
                'total' => count($participants),
                'students' => $roles['student'] ?? 0,
                'teachers' => ($roles['teacher'] ?? 0) + ($roles['hod'] ?? 0),
                'online' => count(array_filter($participants, fn ($p) => !empty($p['is_online']))),
            ];

            $result[] = [
                'id' => (int) $conv['id'],
                'type' => $conv['type'],
                'name' => $displayName,
                'participants' => $conv['type'] === 'direct' ? $participants : [],
                'members' => $members,
                'class_id' => $conv['class_id'] ? (int) $conv['class_id'] : null,
                'department_id' => $conv['department_id'] ? (int) $conv['department_id'] : null,
                'updated_at' => $conv['updated_at'],
                'unread_count' => $unreadOf[(int) $conv['id']] ?? 0,
                'last_message' => $last ? [
                    'message' => $last['message'],
                    'attachment_type' => $last['attachment_type'],
                    'sender_name' => $this->getUserName((int) $last['sender_id'], $last['sender_role']),
                    'deleted' => !empty($last['deleted_at']),
                    'created_at' => $last['created_at'],
                ] : null,
            ];
        }

        return $result;
    }

    // ---- The admin's monitor: what each admin has read, chat by chat. The admin is not a member
    // of the chats (chat_participants), so this is kept apart, in chat_monitor_reads.
    private static bool $monitorTableReady = false;

    private function ensureMonitorTable(): bool
    {
        if (self::$monitorTableReady) {
            return true;
        }
        try {
            $this->getDb()->exec(
                "CREATE TABLE IF NOT EXISTS chat_monitor_reads (
                    viewer_id INT UNSIGNED NOT NULL,
                    viewer_role VARCHAR(20) NOT NULL,
                    conversation_id INT UNSIGNED NOT NULL,
                    last_read_at DATETIME NOT NULL,
                    PRIMARY KEY (viewer_id, viewer_role, conversation_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            return self::$monitorTableReady = true;
        } catch (\PDOException $e) {
            error_log('chat_monitor_reads unavailable: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Messages in each chat newer than this admin last opened it. The first time an admin's monitor
     * is used, every chat counts as read then - so it starts at nothing new, not years of history;
     * a chat that starts afterwards counts all its messages.
     *
     * @param list<int> $conversationIds
     * @return array<int, int> conversation id => unread messages
     */
    private function monitorUnread(int $viewerId, string $viewerRole, array $conversationIds): array
    {
        if (!$conversationIds || !$this->ensureMonitorTable()) {
            return [];
        }
        $db = $this->getDb();
        $has = $db->prepare('SELECT 1 FROM chat_monitor_reads WHERE viewer_id = ? AND viewer_role = ? LIMIT 1');
        $has->execute([$viewerId, $viewerRole]);
        if (!$has->fetchColumn()) {
            $seed = $db->prepare("INSERT IGNORE INTO chat_monitor_reads (viewer_id, viewer_role, conversation_id, last_read_at) SELECT ?, ?, id, NOW() FROM chat_conversations WHERE deleted_at IS NULL");
            $seed->execute([$viewerId, $viewerRole]);
            return [];
        }
        $out = [];
        foreach (array_chunk($conversationIds, 500) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            $stmt = $db->prepare(
                "SELECT m.conversation_id, COUNT(*) AS n
                 FROM chat_messages m
                 LEFT JOIN chat_monitor_reads r ON r.conversation_id = m.conversation_id AND r.viewer_id = ? AND r.viewer_role = ?
                 WHERE m.conversation_id IN ({$in}) AND (r.last_read_at IS NULL OR m.created_at > r.last_read_at)" . ($viewerRole === 'super_admin' ? '' : self::notDeleted($db, 'm')) . "
                 GROUP BY m.conversation_id"
            );
            $stmt->execute([$viewerId, $viewerRole]);
            foreach ($stmt->fetchAll() as $row) {
                $out[(int) $row['conversation_id']] = (int) $row['n'];
            }
        }
        return $out;
    }

    /** The admin opened this chat in the monitor: everything in it is seen */
    public function markMonitorRead(int $conversationId, int $viewerId, string $viewerRole): void
    {
        if (!$this->ensureMonitorTable()) {
            return;
        }
        $this->getDb()->prepare(
            "INSERT INTO chat_monitor_reads (viewer_id, viewer_role, conversation_id, last_read_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE last_read_at = NOW()"
        )->execute([$viewerId, $viewerRole, $conversationId]);
    }

    /**
     * Get messages in a conversation for the admin's read-only monitor - same shape as
     * getMessages() but never marks anything read since the monitor isn't a real participant.
     * $withDeleted: also what students deleted, for the super admin.
     */
    public function getMessagesReadOnly(int $conversationId, bool $withDeleted = false, int $limit = 300): array
    {
        $db = $this->getDb();
        // the latest messages (re-read every few seconds while the admin watches), oldest first
        $stmt = $db->prepare(
            "SELECT m.*, r.message as reply_message, r.sender_id as reply_sender_id, r.sender_role as reply_sender_role
             FROM chat_messages m
             LEFT JOIN chat_messages r ON m.reply_to_id = r.id" . ($withDeleted ? '' : self::notDeleted($db, 'r')) . "
             WHERE m.conversation_id = :cid" . ($withDeleted ? '' : self::notDeleted($db, 'm')) . "
             ORDER BY m.created_at DESC, m.id DESC
             LIMIT :limit"
        );
        $stmt->bindValue('cid', $conversationId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = array_reverse($stmt->fetchAll());
        $this->preloadSenders($rows);

        return array_map(function ($row) {
            return [
                'id' => (int) $row['id'],
                'sender_id' => (int) $row['sender_id'],
                'sender_role' => $row['sender_role'],
                'sender_name' => $this->getUserName((int) $row['sender_id'], $row['sender_role']),
                'deleted_at' => $row['deleted_at'] ?? null,
                'message' => $row['message'],
                // the formatted version (cleaned when it was sent), or null for a plain message
                'message_html' => $row['message_html'] ?? null,
                'attachment' => $row['attachment'],
                'attachment_type' => self::isVoiceNoteName($row['attachment_name'] ?? null) ? 'audio' : $row['attachment_type'],
                'attachment_name' => $row['attachment_name'],
                'attachment_size' => $row['attachment_size'] ? (int) $row['attachment_size'] : null,
                'reply_to' => $row['reply_to_id'] ? [
                    'id' => (int) $row['reply_to_id'],
                    'message' => $row['reply_message'] ?? 'Deleted message',
                    'sender_name' => $row['reply_sender_id'] !== null ? $this->getUserName((int) $row['reply_sender_id'], $row['reply_sender_role']) : null,
                ] : null,
                // the line a voice call left (CallService)
                'is_call' => !empty($row['call_id']),
                'created_at' => $row['created_at'],
            ];
        }, $rows);
    }

    /** the names of everyone who wrote (or is quoted in) these messages, in one go */
    private function preloadSenders(array $rows): void
    {
        $people = [];
        foreach ($rows as $row) {
            $people[] = [(int) $row['sender_id'], (string) $row['sender_role']];
            if (($row['reply_sender_id'] ?? null) !== null) {
                $people[] = [(int) $row['reply_sender_id'], (string) $row['reply_sender_role']];
            }
        }
        $this->preloadPeople($people);
    }

    /**
     * Validate and store an uploaded chat attachment (image/audio/video/document). Returns
     * ['url','path','category','name','size'], or null (having sent an error response via
     * $controller) if validation fails.
     */
    /** voice notes recorded in chat before uploads kept them as audio were saved as "video" */
    public static function isVoiceNoteName(?string $name): bool
    {
        return $name !== null && preg_match('/^voice-note-\d+\./i', $name) === 1;
    }

    public function handleUpload(\eSpace\App\Controllers\Controller $controller): ?array
    {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $controller->error('No file uploaded or upload error occurred', 400);
            return null;
        }

        $file = $_FILES['file'];

        if ($file['size'] > self::MAX_FILE_SIZE) {
            $controller->error('File exceeds maximum size of 25MB', 400);
            return null;
        }

        $mimeType = MimeType::detect($file['tmp_name'], $file['name'] ?? null);

        if (!isset(self::ALLOWED_MIME[$mimeType])) {
            $controller->error('Unsupported file type', 400);
            return null;
        }

        $category = self::ALLOWED_MIME[$mimeType];
        // A recorded voice note is a .webm, which file sniffing calls video/webm - the composer names
        // them voice-note-<time>.webm, so keep those as voice messages
        if ($category === 'video' && preg_match('/^voice-note-\d+\.(webm|ogg|m4a|mp4)$/i', (string) ($file['name'] ?? ''))) {
            $category = 'audio';
        }

        $uploadDir = __DIR__ . '/../../public/uploads/' . self::UPLOAD_SUBDIR . '/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'chat_' . bin2hex(random_bytes(8)) . '_' . time() . ($ext ? '.' . preg_replace('/[^a-zA-Z0-9]/', '', $ext) : '');
        $filepath = $uploadDir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $filepath)) {
            $controller->serverError('Failed to save uploaded file');
            return null;
        }

        return [
            'url' => '/uploads/' . self::UPLOAD_SUBDIR . '/' . $filename,
            'path' => $filepath,
            'category' => $category,
            'name' => htmlspecialchars(basename($file['name']), ENT_QUOTES, 'UTF-8'),
            'size' => (int) $file['size'],
        ];
    }
}
