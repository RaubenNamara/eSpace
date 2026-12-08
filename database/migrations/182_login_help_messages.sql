-- "Message the super admin" on the login page: messages from people who can't sign in, shown in
-- the super admin's Messages under "Login help". Also created on first use
-- (LoginHelpController::ensureSchema), so running this by hand is optional.
CREATE TABLE IF NOT EXISTS login_help_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    login VARCHAR(150) NULL,
    contact VARCHAR(150) NULL,
    message TEXT NOT NULL,
    user_id INT NULL,
    user_role VARCHAR(20) NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    handled_at DATETIME NULL,
    handled_by INT NULL,
    KEY idx_lhm_open (handled_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
