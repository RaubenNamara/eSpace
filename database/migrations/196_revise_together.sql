-- 196: Revise - the Daily 5 with a mistakes book, questions made by students, the weekly class
-- challenge, "I'm lost" on eNote pages, and simple-English listening.
-- Safe to run again.

-- Questions and short explanations written by students (a teacher approves them) or by teachers
-- (live at once). Approved ones feed the Daily 5 and the class challenge of that class and subject.
CREATE TABLE IF NOT EXISTS `practice_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kind` ENUM('question','explanation') NOT NULL DEFAULT 'question',
  `author_role` ENUM('student','teacher') NOT NULL,
  `author_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `class_name` VARCHAR(100) NOT NULL,
  `title` VARCHAR(400) NOT NULL,
  `body` TEXT NULL,
  `options` TEXT NULL,
  `correct_option` TINYINT UNSIGNED NULL,
  `status` ENUM('pending','approved','returned') NOT NULL DEFAULT 'pending',
  `teacher_note` VARCHAR(300) NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `reviewed_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_practice_items_find` (`status`, `class_name`, `subject_id`),
  KEY `idx_practice_items_author` (`author_role`, `author_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A revision card is an assessment question or a practice item: `source` says which
ALTER TABLE `revision_cards`
  ADD COLUMN IF NOT EXISTS `source` ENUM('assessment','practice') NOT NULL DEFAULT 'assessment' AFTER `student_id`;
ALTER TABLE `revision_cards` ADD UNIQUE KEY IF NOT EXISTS `uq_revision_card_source` (`student_id`, `source`, `question_id`);
ALTER TABLE `revision_cards` DROP INDEX IF EXISTS `uq_revision_card`;

-- One go a week for each student: the cards they were given and how many they got right
CREATE TABLE IF NOT EXISTS `challenge_entries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `week_start` DATE NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `cards` TEXT NOT NULL,
  `answers` TEXT NOT NULL,
  `right_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `total` TINYINT UNSIGNED NOT NULL,
  `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_challenge_entry` (`week_start`, `student_id`),
  KEY `idx_challenge_class` (`week_start`, `class_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "I'm lost": the teacher sees how many, never who. cleared_at: the teacher has taught it again
CREATE TABLE IF NOT EXISTS `enote_page_lost` (
  `page_id` INT UNSIGNED NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `topic_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `cleared_at` DATETIME NULL,
  PRIMARY KEY (`page_id`, `student_id`),
  KEY `idx_enote_page_lost_topic` (`topic_id`, `cleared_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A page rewritten once in simple English for listening, shared by every student who reads it
CREATE TABLE IF NOT EXISTS `enote_page_simple` (
  `page_id` INT UNSIGNED NOT NULL,
  `content_hash` CHAR(64) NOT NULL,
  `body` TEXT NOT NULL,
  `made_by` INT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`page_id`),
  KEY `idx_enote_page_simple_maker` (`made_by`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
