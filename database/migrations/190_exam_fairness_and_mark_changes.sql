-- Exam fairness checks (Utils\ExamFairness, shown with the own-work checks on a teacher's
-- assessment page) and the record of marks changed after release.
--
-- Where a script was handed in from: the visitor's address and the browser's device id (a
-- long-lived cookie, Support\DeviceId). One device handing in for several learners, or a learner
-- signing in somewhere else during their attempt, is shown to the teacher to judge.
ALTER TABLE assignment_submissions ADD COLUMN IF NOT EXISTS submitted_ip VARCHAR(45) NULL DEFAULT NULL;
ALTER TABLE assignment_submissions ADD COLUMN IF NOT EXISTS submitted_device CHAR(32) NULL DEFAULT NULL;
ALTER TABLE assignment_submissions ADD INDEX IF NOT EXISTS idx_submissions_device (assignment_id, submitted_device);
ALTER TABLE login_logs ADD COLUMN IF NOT EXISTS device_id CHAR(32) NULL DEFAULT NULL;
ALTER TABLE login_logs ADD INDEX IF NOT EXISTS idx_login_logs_user_time (role, user_id, logged_in_at);

-- A mark changed after the learner was given it back (Support\MarkChangeLog): who, when, from what to what
CREATE TABLE IF NOT EXISTS mark_changes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  submission_id INT UNSIGNED NOT NULL,
  assignment_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  old_score DECIMAL(8,2) NULL,
  new_score DECIMAL(8,2) NULL,
  changed_by_id INT UNSIGNED NULL,
  changed_by_role VARCHAR(20) NULL,
  changed_by_name VARCHAR(120) NULL,
  source VARCHAR(40) NOT NULL DEFAULT 'marking',
  ip_address VARCHAR(45) NULL,
  changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mark_changes_assignment (assignment_id, changed_at),
  KEY idx_mark_changes_time (changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
