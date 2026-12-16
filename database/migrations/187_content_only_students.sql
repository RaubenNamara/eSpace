ALTER TABLE `students`
    MODIFY COLUMN `admission_number` VARCHAR(20) NULL,
    ADD COLUMN `is_content_only` TINYINT(1) NOT NULL DEFAULT 0 AFTER `admission_number`,
    ADD COLUMN `can_use_chat` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_content_only`,
    ADD COLUMN `can_view_classmates` TINYINT(1) NOT NULL DEFAULT 1 AFTER `can_use_chat`;
