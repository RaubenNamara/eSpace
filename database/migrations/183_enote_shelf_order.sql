-- A teacher's own order for their eNotes on the shelf (Arrange on the teacher's eNotes page).
-- NULL = the default order, which follows the syllabus (ENoteShelf::columns). The app adds this
-- column by itself on first use if this migration hasn't run. Safe to run again.
ALTER TABLE enote_topics ADD COLUMN IF NOT EXISTS shelf_order INT NULL DEFAULT NULL AFTER cover_design;
