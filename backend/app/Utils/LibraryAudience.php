<?php

declare(strict_types=1);

namespace eSpace\App\Utils;

use eSpace\App\Support\IndependentStudentAccess;

/**
 * Which classes (streams) can see an eLibrary book. A teacher ticks the streams when uploading or
 * editing a book; each ticked stream is a row in library_book_classes. A book with rows is seen
 * only by learners in one of those streams; a book with none (every book from before this, and
 * HOD/admin books for a whole department) is seen by the whole department as before.
 *
 * The table comes from migration 181; ensureSchema() makes it on first use. Until it exists every
 * visibility clause here is a no-op, so pages never break on a school that hasn't updated.
 */
final class LibraryAudience
{
    private static ?bool $exists = null;

    public static function exists(\PDO $db): bool
    {
        if (self::$exists === null) {
            try {
                self::$exists = (bool) $db->query("SHOW TABLES LIKE 'library_book_classes'")->fetch();
            } catch (\Throwable $e) {
                self::$exists = false;
            }
        }
        return self::$exists;
    }

    /** Makes the table if migration 181 hasn't run. Never inside a transaction (CREATE commits it). */
    public static function ensureSchema(\PDO $db): void
    {
        if (self::exists($db)) {
            return;
        }
        $db->exec("CREATE TABLE IF NOT EXISTS library_book_classes (
            book_id INT NOT NULL,
            class_id INT NOT NULL,
            PRIMARY KEY (book_id, class_id),
            KEY idx_lbc_class (class_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$exists = true;
    }

    /**
     * SQL (to AND onto a student-enrollment check): the book has no class list, or the enrollment's
     * stream is on it. $book is the books alias, $classIdSql the stream's column or placeholder.
     */
    public static function clause(
        \PDO $db,
        string $book = 'lb',
        string $classIdSql = 'sde.class_id',
        ?string $studentIdSql = 'sde.student_id'
    ): string
    {
        if (!self::exists($db)) {
            return '1=1';
        }
        $allClassesOverride = $studentIdSql === null ? '' : IndependentStudentAccess::classAccessOverrideSql($db, $studentIdSql);
        return "(NOT EXISTS (SELECT 1 FROM library_book_classes lbc_any WHERE lbc_any.book_id = {$book}.id)
                 OR EXISTS (SELECT 1 FROM library_book_classes lbc_me WHERE lbc_me.book_id = {$book}.id AND lbc_me.class_id = {$classIdSql})
                 {$allClassesOverride})";
    }

    /** The class ids sent by the form: an array, a JSON array or "1,2,3"; null when not sent */
    public static function fromRequest(array $data): ?array
    {
        if (!array_key_exists('class_ids', $data)) {
            return null;
        }
        $raw = $data['class_ids'];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $raw), static fn ($i) => $i > 0)));
        return array_slice($ids, 0, 200);
    }

    /** Only the streams that really have learners in the department, in the order given */
    public static function validIds(\PDO $db, array $ids, int $departmentId): array
    {
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare(
            "SELECT DISTINCT c.id FROM classes c
               INNER JOIN student_department_enrollments se ON se.class_id = c.id
              WHERE c.id IN ({$in}) AND se.department_id = ? AND c.deleted_at IS NULL"
        );
        $stmt->execute(array_merge($ids, [$departmentId]));
        $found = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        return array_values(array_filter($ids, static fn ($id) => in_array($id, $found, true)));
    }

    /** Replaces the book's class list */
    public static function save(\PDO $db, int $bookId, array $classIds): void
    {
        self::ensureSchema($db);
        $db->prepare("DELETE FROM library_book_classes WHERE book_id = ?")->execute([$bookId]);
        $ins = $db->prepare("INSERT IGNORE INTO library_book_classes (book_id, class_id) VALUES (?, ?)");
        foreach ($classIds as $cid) {
            $ins->execute([$bookId, (int) $cid]);
        }
    }

    /**
     * Each book's class list with names: book id => [{id, name, stream_name}]
     * @param int[] $bookIds
     */
    public static function forBooks(\PDO $db, array $bookIds): array
    {
        $bookIds = array_values(array_unique(array_map('intval', $bookIds)));
        if (!$bookIds || !self::exists($db)) {
            return [];
        }
        $in = implode(',', array_fill(0, count($bookIds), '?'));
        $stmt = $db->prepare(
            "SELECT lbc.book_id, c.id, c.name, c.stream_name FROM library_book_classes lbc
               INNER JOIN classes c ON c.id = lbc.class_id
              WHERE lbc.book_id IN ({$in}) ORDER BY c.name, c.stream_name"
        );
        $stmt->execute($bookIds);
        $out = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['book_id']][] = ['id' => (int) $r['id'], 'name' => $r['name'], 'stream_name' => $r['stream_name']];
        }
        return $out;
    }
}
