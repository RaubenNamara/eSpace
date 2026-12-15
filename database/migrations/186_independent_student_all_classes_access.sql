ALTER TABLE `students`
    ADD COLUMN `all_classes_access` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`;
