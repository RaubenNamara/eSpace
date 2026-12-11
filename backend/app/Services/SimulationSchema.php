<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use PDO;

/**
 * The Simulation Studio's tables (migration 185), made on first use so a deploy works before
 * anyone runs the migration by hand. Checked once per request.
 */
class SimulationSchema
{
    private static ?bool $ready = null;

    /** The same as database/migrations/185_simulation_studio.sql */
    private const STATEMENTS = [
        <<<'SQL'
CREATE TABLE IF NOT EXISTS `simulations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `teacher_id` int(10) unsigned DEFAULT NULL,
  `admin_id` int(10) unsigned DEFAULT NULL,
  `department_id` int(10) unsigned DEFAULT NULL,
  `subject_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(160) NOT NULL,
  `description` varchar(1000) NOT NULL DEFAULT '',
  `subject` varchar(30) NOT NULL DEFAULT 'other',
  `draft_doc` mediumtext NOT NULL,
  `draft_hash` char(40) NOT NULL,
  `thumbnail` mediumtext DEFAULT NULL,
  `visibility` enum('private','department') NOT NULL DEFAULT 'private',
  `current_version_id` int(10) unsigned DEFAULT NULL,
  `template_key` varchar(60) DEFAULT NULL,
  `copied_from_id` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sim_teacher` (`teacher_id`, `deleted_at`),
  KEY `idx_sim_department` (`department_id`, `visibility`, `deleted_at`),
  KEY `idx_sim_subject` (`subject_id`),
  CONSTRAINT `fk_sim_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS `simulation_versions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `simulation_id` int(10) unsigned NOT NULL,
  `version_number` int(10) unsigned NOT NULL,
  `title` varchar(160) NOT NULL,
  `doc` mediumtext NOT NULL,
  `doc_hash` char(40) NOT NULL,
  `notes` varchar(500) NOT NULL DEFAULT '',
  `published_by` int(10) unsigned DEFAULT NULL,
  `published_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sim_version` (`simulation_id`, `version_number`),
  CONSTRAINT `fk_simver_sim` FOREIGN KEY (`simulation_id`) REFERENCES `simulations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS `enote_simulations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `simulation_id` int(10) unsigned NOT NULL,
  `version_id` int(10) unsigned NOT NULL,
  `topic_id` int(10) unsigned NOT NULL,
  `page_id` int(10) unsigned NOT NULL,
  `display_order` smallint(5) unsigned NOT NULL DEFAULT 1,
  `width_pct` tinyint(3) unsigned NOT NULL DEFAULT 100,
  `height_px` smallint(5) unsigned NOT NULL DEFAULT 380,
  `settings` varchar(500) DEFAULT NULL,
  `inserted_by` int(10) unsigned DEFAULT NULL,
  `detached_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_es_page` (`page_id`),
  KEY `idx_es_topic` (`topic_id`),
  KEY `idx_es_simulation` (`simulation_id`),
  KEY `idx_es_version` (`version_id`),
  CONSTRAINT `fk_es_simulation` FOREIGN KEY (`simulation_id`) REFERENCES `simulations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_es_version` FOREIGN KEY (`version_id`) REFERENCES `simulation_versions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_es_page` FOREIGN KEY (`page_id`) REFERENCES `enote_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_es_topic` FOREIGN KEY (`topic_id`) REFERENCES `enote_topics` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
    ];

    public static function ready(PDO $db): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = (bool) $db->query("SHOW TABLES LIKE 'enote_simulations'")->fetch();
            } catch (\PDOException $e) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }

    private static bool $columnsChecked = false;

    public static function ensure(PDO $db): void
    {
        if (!self::ready($db)) {
            foreach (self::STATEMENTS as $stmt) {
                $db->exec($stmt);
            }
            self::$ready = true;
            self::$columnsChecked = true;
            return;
        }
        // tables made before the subject was tied to the department's subject
        if (!self::$columnsChecked) {
            self::$columnsChecked = true;
            if (!$db->query("SHOW COLUMNS FROM simulations LIKE 'subject_id'")->fetch()) {
                $db->exec("ALTER TABLE simulations ADD COLUMN subject_id int(10) unsigned DEFAULT NULL AFTER department_id, ADD KEY idx_sim_subject (subject_id)");
            }
            // simulations an admin makes: the school's (no teacher)
            if (!$db->query("SHOW COLUMNS FROM simulations LIKE 'admin_id'")->fetch()) {
                $db->exec("ALTER TABLE simulations MODIFY teacher_id int(10) unsigned DEFAULT NULL, ADD COLUMN admin_id int(10) unsigned DEFAULT NULL AFTER teacher_id");
            }
        }
    }
}
