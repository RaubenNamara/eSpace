-- 179: Which reports are open to whom. Each row lets one audience (students, teachers, HODs)
-- see one kind of report (the report card, LOA, AOI, EOC or the yearly report) for one term (the
-- yearly one: one academic year) - for the whole school, one class, or one learner. The admin adds
-- and withdraws them on the Reports page (Admin\ReportReleaseController). Replaces the on/off
-- switches of migrations 160/178 for students, teachers and HODs (parents keep their switch): a
-- switch that was on becomes a whole-school report card release for every term.
-- Safe to run again.
CREATE TABLE IF NOT EXISTS `report_releases` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `audience` ENUM('students','teachers','hods') NOT NULL,
  `report_type` ENUM('card','LOA','AOI','EOC','yearly') NOT NULL,
  `term_id` INT UNSIGNED NULL COMMENT 'card / LOA / AOI / EOC: the term; NULL = every term',
  `academic_year_id` INT UNSIGNED NULL COMMENT 'yearly: the academic year; NULL = every year',
  `class_id` INT UNSIGNED NULL COMMENT 'one class (the learners in it now); NULL with student_id NULL = the whole school',
  `student_id` INT UNSIGNED NULL COMMENT 'one learner',
  `released_by` INT UNSIGNED NULL,
  `released_by_role` VARCHAR(20) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rr_audience_type` (`audience`, `report_type`),
  KEY `idx_rr_class` (`class_id`),
  KEY `idx_rr_student` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- the old switches, once
INSERT INTO `report_releases` (`audience`, `report_type`)
SELECT 'students', 'card' FROM `school_settings` s
WHERE s.id = 1 AND s.report_cards_students = 1
  AND NOT EXISTS (SELECT 1 FROM `report_releases` r WHERE r.audience = 'students');
INSERT INTO `report_releases` (`audience`, `report_type`)
SELECT 'teachers', 'card' FROM `school_settings` s
WHERE s.id = 1 AND s.report_cards_teachers = 1
  AND NOT EXISTS (SELECT 1 FROM `report_releases` r WHERE r.audience = 'teachers');
INSERT INTO `report_releases` (`audience`, `report_type`)
SELECT 'hods', 'card' FROM `school_settings` s
WHERE s.id = 1 AND s.report_cards_hods = 1
  AND NOT EXISTS (SELECT 1 FROM `report_releases` r WHERE r.audience = 'hods');
