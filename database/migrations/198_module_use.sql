-- 198: which parts of Tusome people open, for the "What people use" report. One line a day for each
-- person and module: counts only, never what was read, typed or searched. Kept 400 days
-- (PresenceController). Safe to run again.
CREATE TABLE IF NOT EXISTS `module_use` (
  `day` DATE NOT NULL,
  `module` VARCHAR(60) NOT NULL COMMENT 'the menu page, e.g. /student/enotes',
  `role` VARCHAR(12) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `visits` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `seconds` MEDIUMINT UNSIGNED NOT NULL DEFAULT 0,
  `quick` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'visits left at once, with nothing done',
  `stuck` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'visits with repeated taps on something that does nothing',
  `errors` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'visits that showed an error message',
  `help` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'visits where the Assistant was opened',
  `trouble` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'visits with any of stuck, errors, help',
  PRIMARY KEY (`day`, `module`, `role`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
