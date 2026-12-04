<?php

declare(strict_types=1);

namespace eSpace\App\Utils;

use eSpace\App\Services\ObjectiveAutoMark;

/**
 * A timed assessment whose time has run out is handed in with whatever the learner had saved,
 * even when they closed the page or lost the internet before the page could hand it in: the
 * attempt becomes "submitted" (at the moment its time ended), and an objectives-only paper is
 * marked straight away so the learner sees their score. Questions left unanswered score 0.
 *
 * Run before anything lists or shows attempts (the learner's list and answer page, the teacher's
 * submissions), so nobody sees a finished attempt still "in progress".
 */
final class TimedAttempt
{
    /** The page's own hand-in at time-up has this long (seconds) to arrive before the server does it */
    public const GRACE_SECONDS = 90;

    /**
     * Hand in every expired attempt of one learner and/or one assessment. Returns how many were
     * handed in. Never throws: a failure here must not stop the page that called it.
     */
    public static function closeExpired(\PDO $db, ?int $studentId = null, ?int $assignmentId = null): int
    {
        if ($studentId === null && $assignmentId === null) {
            return 0;
        }
        try {
            $sql = 'SELECT s.id, s.assignment_id
                    FROM assignment_submissions s
                    JOIN assignments a ON a.id = s.assignment_id
                    WHERE s.status = \'in_progress\'
                      AND s.started_at IS NOT NULL
                      AND a.duration_minutes > 0
                      AND a.duration_minutes * 60 + ' . self::GRACE_SECONDS . ' < TIMESTAMPDIFF(SECOND, s.started_at, NOW())';
            $params = [];
            if ($studentId !== null) {
                $sql .= ' AND s.student_id = ?';
                $params[] = $studentId;
            }
            if ($assignmentId !== null) {
                $sql .= ' AND s.assignment_id = ?';
                $params[] = $assignmentId;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $closed = 0;
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                if (self::handIn($db, (int) $row['id'], (int) $row['assignment_id']) !== null) {
                    $closed++;
                }
            }
            return $closed;
        } catch (\Throwable $e) {
            error_log('Closing timed-out attempts failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Hand in one attempt with what was saved and mark it when it is objectives only. The hand-in
     * time is when its time ended (or now, when that is earlier, e.g. a deadline). Returns
     * ['auto_marked' => the marks summary, or null when the teacher marks it], or null when it was
     * no longer in progress (handed in by another request meanwhile).
     */
    public static function handIn(\PDO $db, int $submissionId, int $assignmentId): ?array
    {
        $upd = $db->prepare(
            "UPDATE assignment_submissions s JOIN assignments a ON a.id = s.assignment_id
             SET s.status = 'submitted',
                 s.submitted_at = IF(a.duration_minutes > 0 AND s.started_at IS NOT NULL,
                                     LEAST(NOW(), s.started_at + INTERVAL a.duration_minutes MINUTE), NOW()),
                 s.updated_at = NOW()
             WHERE s.id = ? AND s.status = 'in_progress'"
        );
        $upd->execute([$submissionId]);
        if ($upd->rowCount() === 0) {
            return null;
        }
        $summary = null;
        try {
            $summary = ObjectiveAutoMark::markAndRelease($db, $submissionId, $assignmentId);
        } catch (\Throwable $e) {
            error_log('Objective auto-marking failed: ' . $e->getMessage());
        }
        return ['auto_marked' => $summary];
    }
}
