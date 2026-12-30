<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * Deleting an eNote topic together with its pages.
 *
 * The table allows one page per topic, place and deletion time (unique_topic_order), and pages
 * move up when one before them is deleted, so several deleted pages can have had the same place.
 * Only pages still there are stamped - stamping the already deleted ones again would give them
 * all the same time and the delete would fail - and each gets a time of its own where needed.
 */
class ENotePages
{
    /**
     * Soft delete topics and the pages still in them, together or not at all.
     * @param int[] $topicIds
     */
    public static function deleteTopics(\PDO $db, array $topicIds): void
    {
        $ids = self::ids($topicIds);
        if (!$ids) {
            return;
        }
        $own = !$db->inTransaction();
        if ($own) {
            $db->beginTransaction();
        }
        try {
            $in = implode(',', $ids);
            $db->exec("UPDATE enote_topics SET deleted_at = NOW() WHERE id IN ({$in}) AND deleted_at IS NULL");
            self::deletePagesOf($db, $ids);
            if ($own) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($own && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Soft delete the pages still in these topics.
     * @param int[] $topicIds
     */
    public static function deletePagesOf(\PDO $db, array $topicIds): void
    {
        $ids = self::ids($topicIds);
        if (!$ids) {
            return;
        }
        $in = implode(',', $ids);
        $db->exec(
            "UPDATE enote_pages p
             INNER JOIN (
                 SELECT live.id,
                        GREATEST(NOW(), COALESCE(gone.last_at + INTERVAL 1 SECOND, NOW())) + INTERVAL (live.n - 1) SECOND AS at
                 FROM (SELECT id, topic_id, order_number,
                              ROW_NUMBER() OVER (PARTITION BY topic_id, order_number ORDER BY id) AS n
                       FROM enote_pages WHERE topic_id IN ({$in}) AND deleted_at IS NULL) live
                 LEFT JOIN (SELECT topic_id, order_number, MAX(deleted_at) AS last_at
                            FROM enote_pages WHERE topic_id IN ({$in}) AND deleted_at IS NOT NULL
                            GROUP BY topic_id, order_number) gone
                        ON gone.topic_id = live.topic_id AND gone.order_number = live.order_number
             ) stamp ON stamp.id = p.id
             SET p.deleted_at = stamp.at"
        );
    }

    /** @return int[] */
    private static function ids(array $topicIds): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $topicIds))));
    }
}
