-- 199: easy reading - a person's own text size, contrast and spacing, so they follow the account from
-- one phone or computer to another. No row: everything normal. Safe to run again.
CREATE TABLE IF NOT EXISTS `reading_settings` (
  `role` VARCHAR(12) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `text_size` ENUM('normal','large','largest') NOT NULL DEFAULT 'normal',
  `contrast` TINYINT(1) NOT NULL DEFAULT 0,
  `spacing` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`role`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
