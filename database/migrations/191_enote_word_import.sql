-- 191: eNotes from a Word document. When the super admin switches it on (Admin > Settings),
-- teachers creating an eNote topic can upload a .docx: its notes open in the builder for that
-- topic, ready to edit (frontend/src/utils/wordImport.ts). Off unless switched on.
-- Safe to run again.
ALTER TABLE `school_settings`
  ADD COLUMN IF NOT EXISTS `enote_word_import` TINYINT(1) NOT NULL DEFAULT 0;
