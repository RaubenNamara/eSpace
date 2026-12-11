-- Tusome Assistant (AssistantController, KnowledgeBase). All three tables also create themselves on
-- first use, and the knowledge base is loaded from backend/resources/manual/*.md by itself.

-- The knowledge base: the user manual, one row per task, each for one audience
-- (everyone / student / teacher / hod / admin)
CREATE TABLE IF NOT EXISTS assistant_knowledge (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(160) NOT NULL,
    audience VARCHAR(20) NOT NULL,
    title VARCHAR(200) NOT NULL,
    questions TEXT NULL,
    keywords VARCHAR(500) NULL,
    answer TEXT NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    source VARCHAR(20) NOT NULL DEFAULT 'manual',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assistant_slug (slug),
    KEY idx_assistant_audience (audience, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- When the manual was last loaded (a hash of the files)
CREATE TABLE IF NOT EXISTS assistant_meta (
    k VARCHAR(50) PRIMARY KEY,
    v VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every message people send the assistant
CREATE TABLE IF NOT EXISTS assistant_questions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    role VARCHAR(20) NOT NULL,
    question VARCHAR(300) NOT NULL,
    answer TEXT NULL,
    found TINYINT(1) NOT NULL DEFAULT 0,
    used_ai TINYINT(1) NOT NULL DEFAULT 0,
    entries VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_assistant_q_user (user_id, role, created_at),
    KEY idx_assistant_q_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
