-- eNotes: an index on (student_id, last_viewed_at) for enote_page_views.
-- The table's key is (page_id, student_id), so "this student's reading" - the student dashboard's
-- learning time and the student activity report (by date range) - had to read the whole table,
-- which grows with every student and every page they open. With this it reads only that student's rows.
-- Safe to run again: only adds the index if it isn't there.
SET @has := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'enote_page_views' AND index_name = 'idx_page_views_student_viewed');
SET @sql := IF(@has = 0, 'ALTER TABLE enote_page_views ADD INDEX idx_page_views_student_viewed (student_id, last_viewed_at)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
