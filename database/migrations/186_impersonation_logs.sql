-- "Log in as": every time an admin opens Tusome as a student, teacher or HOD
-- (ImpersonationController). Also created by itself on first use.
CREATE TABLE IF NOT EXISTS impersonation_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    admin_role VARCHAR(20) NOT NULL,
    admin_username VARCHAR(100) NULL,
    target_id INT UNSIGNED NOT NULL,
    target_role VARCHAR(20) NOT NULL,
    target_username VARCHAR(100) NULL,
    target_name VARCHAR(200) NULL,
    ip_address VARCHAR(45) NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at DATETIME NULL,
    KEY idx_imp_admin (admin_id, admin_role),
    KEY idx_imp_target (target_id, target_role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
