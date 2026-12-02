<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use PDO;

/**
 * The Virtual Lab experiment an eNote page is linked to (enote_page_lab_links, migration 176).
 * Every reader of a topic (student, teacher, HOD, admin) gets it on each page as `lab_experiment`.
 */
class ENotePageLabs
{
    private static ?bool $ready = null;

    public static function ready(PDO $db): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = (bool) $db->query("SHOW TABLES LIKE 'enote_page_lab_links'")->fetch();
            } catch (\PDOException $e) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }

    /**
     * Each page gets `lab_experiment` ({id, title, category} or null).
     * @param array<int, array<string, mixed>> $pages
     * @return array<int, array<string, mixed>>
     */
    public static function attach(PDO $db, array $pages): array
    {
        $ids = array_values(array_filter(array_map(fn($p) => (int) ($p['id'] ?? 0), $pages)));
        $links = [];
        if ($ids && self::ready($db)) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $db->prepare(
                "SELECT l.page_id, e.id, e.title, e.category
                 FROM enote_page_lab_links l
                 JOIN virtual_lab_experiments e ON e.id = l.experiment_id AND e.deleted_at IS NULL
                 WHERE l.page_id IN ($in)"
            );
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $links[(int) $row['page_id']] = ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'category' => $row['category']];
            }
        }
        foreach ($pages as &$page) {
            $page['lab_experiment'] = $links[(int) ($page['id'] ?? 0)] ?? null;
        }
        unset($page);
        return $pages;
    }

    /** Links (or, with null, unlinks) a page */
    public static function set(PDO $db, int $pageId, ?int $experimentId, int $teacherId): void
    {
        if ($experimentId === null) {
            $db->prepare('DELETE FROM enote_page_lab_links WHERE page_id = ?')->execute([$pageId]);
            return;
        }
        $db->prepare(
            'INSERT INTO enote_page_lab_links (page_id, experiment_id, linked_by) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE experiment_id = VALUES(experiment_id), linked_by = VALUES(linked_by), created_at = NOW()'
        )->execute([$pageId, $experimentId, $teacherId]);
    }
}
