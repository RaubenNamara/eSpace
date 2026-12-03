<?php

namespace eSpace\App\Utils;

/**
 * When each student first (and last) opened an assessment, so the admin can tell who opened it
 * but never handed it in from who has not looked at it yet. One row per assessment and student.
 * Recorded from the student's assessment page; never blocks it.
 */
class AssignmentViews
{
    private static bool $ready = false;

    public static function ensureSchema(\PDO $db): bool
    {
        if (self::$ready) {
            return true;
        }
        try {
            $db->exec(
                "CREATE TABLE IF NOT EXISTS assignment_views (
                    assignment_id INT UNSIGNED NOT NULL,
                    student_id INT UNSIGNED NOT NULL,
                    first_viewed_at DATETIME NOT NULL,
                    last_viewed_at DATETIME NOT NULL,
                    view_count INT UNSIGNED NOT NULL DEFAULT 1,
                    PRIMARY KEY (assignment_id, student_id),
                    KEY idx_assignment_views_student (student_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            self::$ready = true;
        } catch (\Throwable $e) {
            error_log('assignment_views schema: ' . $e->getMessage());
        }
        return self::$ready;
    }

    public static function record(\PDO $db, int $assignmentId, int $studentId): void
    {
        if ($assignmentId <= 0 || $studentId <= 0) {
            return;
        }
        try {
            $sql = 'INSERT INTO assignment_views (assignment_id, student_id, first_viewed_at, last_viewed_at, view_count)
                    VALUES (?, ?, NOW(), NOW(), 1)
                    ON DUPLICATE KEY UPDATE last_viewed_at = NOW(), view_count = view_count + 1';
            try {
                $db->prepare($sql)->execute([$assignmentId, $studentId]);
            } catch (\PDOException $e) {
                // the table is not there yet (first use on a server): make it and try once more
                if (!self::ensureSchema($db)) {
                    return;
                }
                $db->prepare($sql)->execute([$assignmentId, $studentId]);
            }
        } catch (\Throwable $e) {
            error_log('assignment_views record: ' . $e->getMessage());
        }
    }

    /** Whether the table exists (reading it must not fail on a server that has never recorded a view) */
    public static function available(\PDO $db): bool
    {
        if (self::$ready) {
            return true;
        }
        try {
            return (bool) $db->query("SHOW TABLES LIKE 'assignment_views'")->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
