<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * Records a mark changed after the learner was given the script back (released, or returned by
 * auto-marking): who changed it, when, and from what to what. Read by the "Marks changed after
 * release" check (Services\DataChecks) and shown on the teacher's assessment page.
 *
 *     $before = MarkChangeLog::before($db, $submissionId);
 *     ... UPDATE assignment_submissions ...
 *     MarkChangeLog::after($db, $submissionId, $before, 'marking');
 *
 * Never stops the save it watches: a failure here is only logged.
 */
final class MarkChangeLog
{
    /** @return array{total: ?string, released: bool}|null */
    public static function before(\PDO $db, int $submissionId): ?array
    {
        try {
            $stmt = $db->prepare("SELECT total_score, released_at, status FROM assignment_submissions WHERE id = ?");
            $stmt->execute([$submissionId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            return [
                'total' => $row['total_score'] === null ? null : (string) $row['total_score'],
                'released' => $row['released_at'] !== null || $row['status'] === 'returned',
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function after(\PDO $db, int $submissionId, ?array $before, string $source): void
    {
        if ($before === null || !$before['released']) {
            return;
        }
        try {
            if (!Schema::hasTable($db, 'mark_changes')) {
                return;
            }
            $stmt = $db->prepare("SELECT assignment_id, student_id, total_score FROM assignment_submissions WHERE id = ?");
            $stmt->execute([$submissionId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row || !self::changed($before['total'], $row['total_score'] === null ? null : (string) $row['total_score'])) {
                return;
            }
            $db->prepare(
                "INSERT INTO mark_changes (submission_id, assignment_id, student_id, old_score, new_score, changed_by_id, changed_by_role, changed_by_name, source, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $submissionId, (int) $row['assignment_id'], (int) $row['student_id'], $before['total'], $row['total_score'],
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
                $_SESSION['role'] ?? null,
                isset($_SESSION['username']) ? mb_substr((string) $_SESSION['username'], 0, 120) : null,
                mb_substr($source, 0, 40),
                PHP_SAPI === 'cli' ? null : ClientIp::get(),
            ]);
        } catch (\Throwable $e) {
            error_log('MarkChangeLog: ' . $e->getMessage());
        }
    }

    /** Two scores differ (to the hundredth; null and a number differ) */
    public static function changed(?string $old, ?string $new): bool
    {
        if ($old === null || $new === null) {
            return $old !== $new;
        }
        return abs((float) $old - (float) $new) >= 0.005;
    }
}
