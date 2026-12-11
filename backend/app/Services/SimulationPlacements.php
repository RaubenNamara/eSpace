<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use PDO;

/**
 * Simulations placed on eNote pages (enote_simulations). The page's own writing holds where each
 * one is drawn:
 *
 *   <figure class="media"><oembed url="/tusome-sim/{placement id}?h={height}&w={width %}&t={title}"></oembed></figure>
 *
 * - the editor's media embed, so it moves with the writing, flows to the next page like a picture
 * and passes both HTML cleaners unchanged. The reader swaps it for the live player.
 *
 * Linked copies of a topic (one per class stream, see ENoteController::duplicateTopic) share the
 * same pages: a change made here to a page's writing is made to the same page of every copy, as the
 * builder's own saves are.
 */
class SimulationPlacements
{
    /** a whole placement figure in a page's writing (group 1: the placement id) */
    public const EMBED_RE = '#<figure\b[^>]*>\s*<oembed\b[^>]*\burl="(?:https?://)?/tusome-sim/(\d+)(?:\?[^"]*)?"[^>]*>\s*</oembed>\s*</figure>#i';

    public static function embedHtml(int $placementId, int $height, int $width, string $title): string
    {
        $t = rawurlencode(mb_substr(trim($title), 0, 60));
        return '<figure class="media"><oembed url="/tusome-sim/' . $placementId . '?h=' . $height . '&amp;w=' . $width . '&amp;t=' . $t . '"></oembed></figure>';
    }

    /**
     * CKEditor's media embed puts "https://" before any address without one, so a simulation
     * inserted in the builder came back as url="https:///tusome-sim/5..": written back as
     * /tusome-sim/5.. (the form every page, check and player looks for)
     */
    public static function normalize(string $html): string
    {
        if (stripos($html, 'tusome-sim/') === false) {
            return $html;
        }
        return (string) preg_replace('#(\burl=")https?://(?=/tusome-sim/)#i', '$1', $html);
    }

    /** @return int[] the placement ids in a page's writing, in order */
    public static function idsIn(string $html): array
    {
        if (stripos($html, '/tusome-sim/') === false) {
            return [];
        }
        preg_match_all('#\burl="(?:https?://)?/tusome-sim/(\d+)#i', $html, $m);
        return array_values(array_unique(array_map('intval', $m[1] ?? [])));
    }

    public static function contains(string $html, int $placementId): bool
    {
        return (bool) preg_match('#\burl="(?:https?://)?/tusome-sim/' . $placementId . '(?:\?|")#', $html);
    }

    public static function remove(string $html, int $placementId): string
    {
        return (string) preg_replace_callback(self::EMBED_RE, fn($m) => (int) $m[1] === $placementId ? '' : $m[0], $html);
    }

    /**
     * the figure with a new size (its place and position classes kept); the title the teacher gave
     * it on the page and its zoom stay, $title is only for one that has none
     */
    public static function resize(string $html, int $placementId, int $height, int $width, string $title): string
    {
        return (string) preg_replace_callback(
            '#(\burl=")(?:https?://)?/tusome-sim/' . $placementId . '(?:\?([^"]*))?"#',
            function ($m) use ($placementId, $height, $width, $title) {
                parse_str(str_replace('&amp;', '&', $m[2] ?? ''), $q);
                $t = trim((string) ($q['t'] ?? '')) !== '' ? (string) $q['t'] : $title;
                $url = '/tusome-sim/' . $placementId . '?h=' . $height . '&amp;w=' . $width . '&amp;t=' . rawurlencode(mb_substr(trim($t), 0, 60));
                $z = (int) ($q['z'] ?? 100);
                if ($z >= 50 && $z <= 200 && $z !== 100) {
                    $url .= '&amp;z=' . $z;
                }
                return $m[1] . $url . '"';
            },
            $html
        );
    }

    public static function append(string $html, string $figure): string
    {
        return rtrim($html) . $figure;
    }

    /**
     * Changes a page's writing (and the same page of its linked copies): bumps the revision, so a
     * builder open on an older copy is told rather than overwriting it, and keeps the page history.
     *
     * @param callable(string): string $change
     */
    public static function editPage(PDO $db, int $pageId, callable $change, int $teacherId): bool
    {
        $stmt = $db->prepare(
            "SELECT ep.id, ep.topic_id, ep.order_number, ep.title, ep.content, ep.revision, et.content_group_id, et.teacher_id
             FROM enote_pages ep JOIN enote_topics et ON et.id = ep.topic_id
             WHERE ep.id = ? AND ep.deleted_at IS NULL AND et.deleted_at IS NULL"
        );
        $stmt->execute([$pageId]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$page) {
            return false;
        }
        $targets = [$page];
        if ($page['content_group_id'] !== null) {
            $q = $db->prepare(
                "SELECT ep.id, ep.topic_id, ep.order_number, ep.title, ep.content, ep.revision
                 FROM enote_pages ep JOIN enote_topics et ON et.id = ep.topic_id
                 WHERE et.content_group_id = ? AND et.id <> ? AND et.teacher_id = ? AND et.deleted_at IS NULL
                   AND ep.order_number = ? AND ep.deleted_at IS NULL"
            );
            $q->execute([(int) $page['content_group_id'], (int) $page['topic_id'], (int) $page['teacher_id'], (int) $page['order_number']]);
            $targets = array_merge($targets, $q->fetchAll(PDO::FETCH_ASSOC));
        }
        $changed = false;
        $upd = $db->prepare("UPDATE enote_pages SET content = ?, revision = revision + 1, updated_at = NOW() WHERE id = ?");
        $touch = $db->prepare("UPDATE enote_topics SET updated_at = NOW() WHERE id = ?");
        foreach ($targets as $i => $p) {
            $before = (string) $p['content'];
            $after = $change($before);
            if ($after === $before) {
                continue;
            }
            $upd->execute([$after, (int) $p['id']]);
            $touch->execute([(int) $p['topic_id']]);
            if ($i === 0) {
                ENotePageHistory::recordEdit($db, $p, html_entity_decode((string) $p['title'], ENT_QUOTES, 'UTF-8'), $after, $teacherId);
            }
            $changed = true;
        }
        return $changed;
    }

    /**
     * After the builder saved a page: placements found in its writing belong to it (one cut from
     * another page and pasted here moves with it), and those no longer in it are marked detached
     * (kept: a cut is often pasted on the next page's save).
     */
    public static function syncPage(PDO $db, int $pageId, int $topicId, string $content): void
    {
        if (!SimulationSchema::ready($db)) {
            return;
        }
        try {
            $ids = self::idsIn($content);
            if ($ids) {
                $in = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $db->prepare("SELECT es.id, es.page_id, p.content AS page_content FROM enote_simulations es LEFT JOIN enote_pages p ON p.id = es.page_id AND p.deleted_at IS NULL WHERE es.id IN ($in)");
                $stmt->execute($ids);
                $rows = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $rows[(int) $r['id']] = $r;
                }
                $here = $db->prepare("UPDATE enote_simulations SET detached_at = NULL, display_order = ? WHERE id = ?");
                $move = $db->prepare("UPDATE enote_simulations SET page_id = ?, topic_id = ?, detached_at = NULL, display_order = ? WHERE id = ?");
                foreach ($ids as $i => $pid) {
                    $row = $rows[$pid] ?? null;
                    if (!$row) {
                        continue;
                    }
                    if ((int) $row['page_id'] === $pageId) {
                        $here->execute([$i + 1, $pid]);
                    } elseif ($row['page_content'] === null || !self::contains((string) $row['page_content'], $pid)) {
                        // moved here from a page that no longer shows it (a linked copy's page still
                        // showing it is the same page in another class - left as it is)
                        $move->execute([$pageId, $topicId, $i + 1, $pid]);
                    }
                }
            }
            $params = [$pageId];
            $notIn = '';
            if ($ids) {
                $notIn = ' AND id NOT IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
                $params = array_merge($params, $ids);
            }
            $db->prepare("UPDATE enote_simulations SET detached_at = NOW() WHERE page_id = ? AND detached_at IS NULL" . $notIn)->execute($params);
        } catch (\PDOException $e) {
            error_log('SimulationPlacements::syncPage ' . $e->getMessage());
        }
    }

    /** @return array<string, mixed> a placement row as the API gives it */
    public static function present(array $row): array
    {
        $settings = json_decode((string) ($row['settings'] ?? ''), true);
        return [
            'id' => (int) $row['id'],
            'simulation_id' => (int) $row['simulation_id'],
            'version_id' => (int) $row['version_id'],
            'version_number' => isset($row['version_number']) ? (int) $row['version_number'] : null,
            'latest_version_number' => isset($row['latest_version_number']) ? (int) $row['latest_version_number'] : null,
            'topic_id' => (int) $row['topic_id'],
            'topic_title' => isset($row['topic_title']) ? html_entity_decode((string) $row['topic_title'], ENT_QUOTES, 'UTF-8') : null,
            'page_id' => (int) $row['page_id'],
            'page_number' => isset($row['order_number']) ? (int) $row['order_number'] : null,
            'page_title' => isset($row['page_title']) ? html_entity_decode((string) $row['page_title'], ENT_QUOTES, 'UTF-8') : null,
            'page_missing' => !empty($row['page_missing']),
            'class_label' => $row['class_label'] ?? null,
            'width' => (int) $row['width_pct'],
            'height' => (int) $row['height_px'],
            'settings' => self::settings($settings),
            'detached' => !empty($row['detached_at']),
            'simulation_title' => $row['simulation_title'] ?? null,
            'created_at' => $row['created_at'] ?? null,
        ];
    }

    /** @return array{showTitle: bool, autoplay: bool, showControls: bool} */
    public static function settings(mixed $s): array
    {
        $s = is_array($s) ? $s : [];
        return [
            'showTitle' => ($s['showTitle'] ?? true) !== false,
            'autoplay' => !empty($s['autoplay']),
            'showControls' => ($s['showControls'] ?? true) !== false,
        ];
    }
}
