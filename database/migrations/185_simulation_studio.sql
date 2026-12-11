-- Simulation Studio: teachers' interactive 2D simulations and where they sit in eNote pages.
-- Also created on first use (Services/SimulationSchema::ensure), so running this by hand is optional.
--
--  simulations          a teacher's simulation: its working copy (draft_doc, JSON checked by
--                       Services/SimulationDoc) and the version students see (current_version_id)
--  simulation_versions  each published version, never changed afterwards
--  enote_simulations    a simulation placed on one eNote page, showing one version (placements
--                       keep their version until the teacher moves them to a newer one). The page's
--                       writing holds <figure class="media"><oembed url="/tusome-sim/{id}?h=..&w=.."></oembed></figure>
--                       where the simulation is drawn; the reader plays it there.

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
