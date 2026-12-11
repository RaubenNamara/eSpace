-- People a student, teacher or HOD has blocked in direct chats (ChatService blocking).
-- Also created by itself on first use.
CREATE TABLE IF NOT EXISTS chat_blocks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blocker_id INT UNSIGNED NOT NULL,
    blocker_role VARCHAR(20) NOT NULL,
    blocked_id INT UNSIGNED NOT NULL,
    blocked_role VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_chat_block (blocker_id, blocker_role, blocked_id, blocked_role),
    KEY idx_chat_blocked (blocked_id, blocked_role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
