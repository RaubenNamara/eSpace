-- Platform database: emails the developer portal sent to independent learners who asked to join
-- (DevPortalController::replyToLearner) - kept under each request so the team sees what was said.
-- DevPortalController also makes this itself when missing; this file is for setting it up by hand.
CREATE TABLE IF NOT EXISTS `learner_request_replies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` INT UNSIGNED NOT NULL,
  `admin_id` INT UNSIGNED NULL,
  `subject` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lrr_request` (`request_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
