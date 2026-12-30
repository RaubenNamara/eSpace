-- 193: voice calls in Chats (Services\CallService). Off until an administrator switches them on
-- (Admin > Settings), and then only between the hours set there (Kampala time). Two more switches
-- there: students calling each other, and recording. Every call is kept in chat_calls: who, when,
-- how long. A recording is an encrypted file, deleted after 30 days (Support\CallRecording).
-- chat_call_signals holds the few messages the two browsers need
-- to find each other; they are deleted when the call ends.
-- Safe to run again.
ALTER TABLE `school_settings`
  ADD COLUMN IF NOT EXISTS `chat_calls_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `chat_calls_from` CHAR(5) NOT NULL DEFAULT '07:00',
  ADD COLUMN IF NOT EXISTS `chat_calls_to` CHAR(5) NOT NULL DEFAULT '20:00',
  ADD COLUMN IF NOT EXISTS `chat_calls_students` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `chat_calls_record` TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS `chat_calls` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `conversation_id` INT UNSIGNED NOT NULL,
  `caller_id` INT UNSIGNED NOT NULL,
  `caller_role` VARCHAR(10) NOT NULL,          -- student, teacher, hod, or admin (the super admin)
  `callee_id` INT UNSIGNED NOT NULL,
  `callee_role` VARCHAR(10) NOT NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'ringing', -- ringing, active, ended
  `outcome` VARCHAR(12) NULL,                  -- answered, missed, declined, cancelled, failed
  `caller_device` CHAR(32) NOT NULL,           -- the tab the call is in, on each side
  `callee_device` CHAR(32) NULL,
  `created_at` DATETIME NOT NULL,
  `answered_at` DATETIME NULL,
  `ended_at` DATETIME NULL,
  `ended_by` VARCHAR(10) NULL,                 -- 'caller' or 'callee'; empty when it dropped
  `caller_seen_at` DATETIME NOT NULL,
  `callee_seen_at` DATETIME NULL,
  `recorded` TINYINT(1) NOT NULL DEFAULT 0,    -- both people were told it is recorded
  `recording_type` VARCHAR(10) NULL,           -- webm or mp4, once some sound was saved
  `recording_parts` INT UNSIGNED NOT NULL DEFAULT 0,
  `recording_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
  KEY `idx_chat_calls_status` (`status`, `created_at`),
  KEY `idx_chat_calls_caller` (`caller_id`, `caller_role`),
  KEY `idx_chat_calls_callee` (`callee_id`, `callee_role`),
  KEY `idx_chat_calls_when` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_call_signals` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `call_id` INT UNSIGNED NOT NULL,
  `from_side` VARCHAR(10) NOT NULL,            -- 'caller' or 'callee'
  `kind` VARCHAR(10) NOT NULL,                 -- offer, answer, ice
  `payload` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_chat_call_signals` (`call_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- each time an administrator listened to a recording
CREATE TABLE IF NOT EXISTS `chat_call_listens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `call_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `user_role` VARCHAR(20) NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_chat_call_listens` (`call_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Students can call me", each teacher's own choice (no row = yes)
CREATE TABLE IF NOT EXISTS `chat_call_prefs` (
  `teacher_id` INT UNSIGNED NOT NULL PRIMARY KEY,
  `students_can_call` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- the line a call leaves in the chat ("Voice call, 4 min") points at its call
ALTER TABLE `chat_messages`
  ADD COLUMN IF NOT EXISTS `call_id` INT UNSIGNED NULL;
