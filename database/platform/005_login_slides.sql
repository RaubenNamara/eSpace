-- Global images used by the public login-page slideshow. The portal also creates this table on
-- first use, so this file is optional on existing installations. Safe to run again.
CREATE TABLE IF NOT EXISTS `login_slides` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `image_path` VARCHAR(255) NOT NULL,
  `position` SMALLINT UNSIGNED NOT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_login_slides_path` (`image_path`),
  KEY `idx_login_slides_order` (`position`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `login_slides` (`image_path`, `position`) VALUES
  ('/images/login-school.jpg', 1),
  ('/images/login-students.webp', 2),
  ('/images/stmark-campus.webp', 3);
