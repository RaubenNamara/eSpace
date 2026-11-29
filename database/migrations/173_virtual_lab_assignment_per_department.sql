-- Virtual Lab: the same experiment can be published to the same class in the same term by more
-- than one department (e.g. S.6 for Physics and for Biology). Students only see experiments
-- published in their own department, but the old unique key (experiment_id, class_id, term_id)
-- allowed one row per class and term, so a second department's publish silently reused the first
-- department's row and its students never got it.
-- The key now also holds the department. Teachers' own rows have no department_id (NULL), and
-- NULLs never clash in a unique key, so a computed department_key (0 for NULL) is used instead.
-- Safe to run again: each step only runs if it hasn't been done.

SET @has := (SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'virtual_lab_assignments' AND column_name = 'department_key');
SET @sql := IF(@has = 0,
  'ALTER TABLE virtual_lab_assignments ADD COLUMN department_key INT UNSIGNED AS (IFNULL(department_id, 0)) PERSISTENT AFTER department_id',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- drop and re-add in one statement, so the experiment foreign key always has an index to use
SET @done := (SELECT COUNT(*) FROM information_schema.statistics
              WHERE table_schema = DATABASE() AND table_name = 'virtual_lab_assignments'
                AND index_name = 'unique_lab_assignment' AND column_name = 'department_key');
SET @sql := IF(@done = 0,
  'ALTER TABLE virtual_lab_assignments DROP INDEX unique_lab_assignment, ADD UNIQUE KEY unique_lab_assignment (experiment_id, class_id, term_id, department_key)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
