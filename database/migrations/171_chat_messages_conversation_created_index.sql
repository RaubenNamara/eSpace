-- Chat: an index on (conversation_id, created_at) for chat_messages.
-- The chat pages poll every few seconds, and each check asks per conversation for its latest
-- message (ORDER BY created_at DESC LIMIT 1) and for the unread messages since a time
-- (created_at > last_read_at). With only conversation_id indexed, MySQL read and sorted every
-- message of the conversation each time; with this it jumps straight to the right ones.
-- Safe to run again: only adds the index if it isn't there.
SET @has := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'chat_messages' AND index_name = 'idx_messages_conv_created');
SET @sql := IF(@has = 0, 'ALTER TABLE chat_messages ADD INDEX idx_messages_conv_created (conversation_id, created_at)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
