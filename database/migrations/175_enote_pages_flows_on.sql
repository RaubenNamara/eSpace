-- eNotes: pages that flow on from the page before, like Word.
-- When a teacher's writing runs past the end of a book page, the builder carries the rest onto the
-- next page. Such a page is a continuation (flows_on = 1): when room appears on the page before it,
-- its writing is pulled back there, and it is removed once it is empty. A page the teacher started
-- (Add page, Insert page, Page break) stays 0 and is never merged into another page.
-- Safe to run again: only adds the column if it isn't there.
SET @has := (SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'enote_pages' AND column_name = 'flows_on');
SET @sql := IF(@has = 0, 'ALTER TABLE enote_pages ADD COLUMN flows_on TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
