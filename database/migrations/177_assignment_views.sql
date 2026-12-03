-- Assessments: when each student first and last opened an assessment, so the admin can see who
-- opened it but has not handed it in, and who has not opened it yet. Written when a student opens
-- the assessment page. (The app also creates this table by itself the first time it is needed.)
-- Safe to run again.
CREATE TABLE IF NOT EXISTS assignment_views (
  assignment_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  first_viewed_at DATETIME NOT NULL,
  last_viewed_at DATETIME NOT NULL,
  view_count INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (assignment_id, student_id),
  KEY idx_assignment_views_student (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
