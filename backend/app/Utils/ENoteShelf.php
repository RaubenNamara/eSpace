<?php

declare(strict_types=1);

namespace eSpace\App\Utils;

/**
 * The order of eNotes on a shelf (students', teachers' and the admin's bookcases).
 *
 * Default: the syllabus. Curriculum topics (enote_curriculum_topics) were entered class by class,
 * term by term, in teaching order, so a topic's row id is its place in the syllabus. An eNote
 * takes the place of the curriculum topic it is linked to; one that isn't linked takes the place of
 * a curriculum topic with the same title (its own class first, then any class). The frontend sorts
 * by shelf_order, then curriculum_rank, then oldest first (utils/shelfOrder.ts compareTopics).
 *
 * A teacher can arrange their own shelf: shelf_order (migration 183, added by itself on first use)
 * holds their order, and wins over the syllabus. Null = the default.
 */
final class ENoteShelf
{
    private static ?bool $hasColumn = null;

    /** Adds enote_topics.shelf_order if migration 183 hasn't run */
    public static function ensureSchema(\PDO $db): void
    {
        if (self::$hasColumn) {
            return;
        }
        try {
            self::$hasColumn = (bool) $db->query("SHOW COLUMNS FROM enote_topics LIKE 'shelf_order'")->fetch();
            if (!self::$hasColumn) {
                $db->exec("ALTER TABLE enote_topics ADD COLUMN IF NOT EXISTS shelf_order INT NULL DEFAULT NULL AFTER cover_design");
                self::$hasColumn = true;
            }
        } catch (\Throwable $e) {
            error_log('ENoteShelf: could not add shelf_order: ' . $e->getMessage());
            self::$hasColumn = false;
        }
    }

    /**
     * Select-list columns: "et.shelf_order, (...) AS curriculum_rank" for a query on enote_topics
     * aliased `et`. Call ensureSchema() first.
     */
    public static function columns(string $et = 'et'): string
    {
        $order = self::$hasColumn ? "{$et}.shelf_order" : 'NULL';
        return "{$order} AS shelf_order,
                COALESCE(
                    (SELECT ect_l.id FROM enote_curriculum_topics ect_l
                      WHERE ect_l.id = {$et}.curriculum_topic_id),
                    (SELECT MIN(ect_c.id) FROM enote_curriculum_topics ect_c
                      WHERE ect_c.subject_id = {$et}.subject_id AND ect_c.class_id = {$et}.class_id
                        AND ect_c.deleted_at IS NULL AND ect_c.topic = {$et}.title),
                    (SELECT MIN(ect_a.id) FROM enote_curriculum_topics ect_a
                      WHERE ect_a.subject_id = {$et}.subject_id
                        AND ect_a.deleted_at IS NULL AND ect_a.topic = {$et}.title)
                ) AS curriculum_rank";
    }

    /**
     * Saves a teacher's order: $books is a list of books in shelf order, each a list of topic ids
     * (a topic duplicated to several streams is one book). Only the teacher's own topics change.
     * $reset puts the given topics back on the syllabus order. Returns how many were changed.
     */
    public static function save(\PDO $db, int $teacherId, array $books, bool $reset = false): int
    {
        self::ensureSchema($db);
        if (!self::$hasColumn) {
            return 0;
        }
        $stmt = $db->prepare("UPDATE enote_topics SET shelf_order = :o WHERE id = :id AND teacher_id = :t AND deleted_at IS NULL");
        $changed = 0;
        $position = 0;
        foreach ($books as $ids) {
            $position++;
            foreach ((array) $ids as $id) {
                if ((int) $id <= 0) continue;
                $stmt->execute(['o' => $reset ? null : $position, 'id' => (int) $id, 't' => $teacherId]);
                $changed += $stmt->rowCount();
            }
        }
        return $changed;
    }
}
