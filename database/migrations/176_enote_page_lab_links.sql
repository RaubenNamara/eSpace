-- eNotes: a page linked to a Virtual Lab experiment (one per page). The teacher links one of their
-- own experiments from the builder (the bar under each page); readers get a "Lab" button in the
-- page's foot strip - students open their class's assignment of that experiment, everyone else
-- practises it. Safe to run again.
CREATE TABLE IF NOT EXISTS enote_page_lab_links (
  page_id INT UNSIGNED NOT NULL PRIMARY KEY,
  experiment_id INT UNSIGNED NOT NULL,
  linked_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_enote_page_lab_experiment (experiment_id),
  CONSTRAINT fk_enote_page_lab_page FOREIGN KEY (page_id) REFERENCES enote_pages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
