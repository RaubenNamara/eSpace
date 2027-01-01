-- 197: my exam plan, past papers against the clock, photo answers read by the school's own AI, and
-- students who help classmates. Safe to run again.

-- The topics a student was given for a day, and when they said they had studied each
CREATE TABLE IF NOT EXISTS `exam_plan_days` (
  `student_id` INT UNSIGNED NOT NULL,
  `day` DATE NOT NULL,
  `curriculum_topic_id` INT UNSIGNED NOT NULL,
  `why` VARCHAR(20) NOT NULL DEFAULT 'again',
  `done_at` DATETIME NULL,
  PRIMARY KEY (`student_id`, `day`, `curriculum_topic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One sitting of a written Item Bank paper. answers and marks: JSON, by item_bank_pages.id
CREATE TABLE IF NOT EXISTS `paper_sittings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `item_id` INT UNSIGNED NOT NULL,
  `minutes` SMALLINT UNSIGNED NOT NULL,
  `started_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL,
  `answers` MEDIUMTEXT NULL,
  `marks` TEXT NULL,
  `got` DECIMAL(6,1) NULL,
  `total` DECIMAL(6,1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_paper_sitting` (`student_id`, `item_id`, `finished_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A mistake can come from a past paper too
ALTER TABLE `revision_cards`
  MODIFY COLUMN `source` ENUM('assessment','practice','paper') NOT NULL DEFAULT 'assessment';

-- What the AI read on a learner's photo or scan; the teacher can correct it before it is marked.
-- files: a hash of the files read, so new work is read again
CREATE TABLE IF NOT EXISTS `answer_readings` (
  `submission_id` INT UNSIGNED NOT NULL,
  `question_id` INT UNSIGNED NOT NULL,
  `files` CHAR(64) NOT NULL,
  `body` TEXT NOT NULL,
  `checked_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`submission_id`, `question_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Students who offered to help in a subject they are good at
CREATE TABLE IF NOT EXISTS `peer_helpers` (
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`student_id`, `subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `peer_help_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `topic` VARCHAR(200) NOT NULL,
  `page_id` INT UNSIGNED NULL,
  `helper_id` INT UNSIGNED NULL,
  `status` ENUM('open','accepted','helped','closed') NOT NULL DEFAULT 'open',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `accepted_at` DATETIME NULL,
  `closed_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_peer_help_find` (`status`, `class_id`, `subject_id`),
  KEY `idx_peer_help_student` (`student_id`, `status`),
  KEY `idx_peer_help_helper` (`helper_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
