-- A learner's standing in the school, apart from whether they may sign in (is_active):
--   active       studying now
--   completed_o  finished S.4 (O Level). Grayed until bulk-assigned to S.5 with their subjects.
--   completed_a  finished S.6 (A Level). Grayed for good.
--   left         changed school (left the SMIS roster, or marked by an admin). Grayed.
-- A grayed learner still signs in and sees everything from their years here (work, assessments,
-- eNotes, books), but cannot hand in or change anything (Middleware\StandingGuard). Their ended
-- enrolments are kept as 'completed' or 'transferred' with an end date, which is what limits what
-- they see to work published while they were in each class (Support\StudentAccess::keptEnrollment).
ALTER TABLE students ADD COLUMN IF NOT EXISTS standing ENUM('active','completed_o','completed_a','left') NOT NULL DEFAULT 'active' AFTER is_active;
ALTER TABLE students ADD COLUMN IF NOT EXISTS standing_changed_at TIMESTAMP NULL DEFAULT NULL AFTER standing;
ALTER TABLE students ADD INDEX IF NOT EXISTS idx_students_standing (standing);

-- The "Promote the whole school" button: one row a run, so the page can show what each run did
CREATE TABLE IF NOT EXISTS promotion_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  from_academic_year_id INT UNSIGNED NOT NULL,
  to_academic_year_id INT UNSIGNED NOT NULL,
  promoted INT UNSIGNED NOT NULL DEFAULT 0,
  completed_o INT UNSIGNED NOT NULL DEFAULT 0,
  completed_a INT UNSIGNED NOT NULL DEFAULT 0,
  skipped INT UNSIGNED NOT NULL DEFAULT 0,
  run_by INT UNSIGNED DEFAULT NULL,
  run_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  details LONGTEXT DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_promotion_runs_at (run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
