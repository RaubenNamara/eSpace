-- 194: deleting in Chats.
-- chat_messages.deleted_at: a student deleted their own message before anyone had seen it. It leaves
-- the chat for everybody; only the super admin still sees it, marked as deleted
-- (Services\ChatService::deleteUnseen).
-- chat_calls.recording_deleted_at / _by: the super admin (users.id) deleted a call's recording; the
-- line in the list of calls stays (Services\CallService::deleteRecording).
-- Safe to run again.
ALTER TABLE `chat_messages`
  ADD COLUMN IF NOT EXISTS `deleted_at` DATETIME NULL;

ALTER TABLE `chat_calls`
  ADD COLUMN IF NOT EXISTS `recording_deleted_at` DATETIME NULL,
  ADD COLUMN IF NOT EXISTS `recording_deleted_by` INT UNSIGNED NULL;
