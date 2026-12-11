<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Services\DepartmentContent;
use eSpace\App\Services\SimulationPlacements;
use eSpace\App\Services\SimulationSchema;
use PDO;

/**
 * GET /{role}/simulations/play/{placementId}?topic_id= (or page_id=) - one simulation on an eNote page, as the
 * reader plays it: the version the placement shows, its size and settings.
 *
 * Asked for only when the reader reaches the page (so opening an eNote loads none of them), and
 * given only when the page is one the reader may open AND that page's writing really holds this
 * placement - nothing else of the teacher's (other simulations, drafts) can be reached from it.
 */
class SimulationPlayerController extends Controller
{
    private function db(): PDO
    {
        return \eSpace\Config\Database::getInstance();
    }

    public function student($pid): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $sid = (int) ($_SESSION['user_id'] ?? 0);
        $this->play((int) $pid, 'p.is_active = 1 AND ' . Student\ENoteController::visibilityClause(), ['student_id' => $sid, 'student_id_te' => $sid]);
    }

    public function teacher($pid): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $tid = ($_SESSION['role'] ?? null) === 'hod' ? (int) ($_SESSION['teacher_id'] ?? 0) : (int) ($_SESSION['user_id'] ?? 0);
        $access = 'et.deleted_at IS NULL AND ' . DepartmentContent::viewable('et.', 'teacher_id', ':teacher_id', $tid, $this->getActiveDepartmentId());
        if ($this->query('builder') === '1') {
            $this->playInBuilder((int) $pid, $access, ['teacher_id' => $tid]);
            return;
        }
        $this->play((int) $pid, $access, ['teacher_id' => $tid]);
    }

    public function hod($pid): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        $stmt = $this->db()->prepare("SELECT department_id FROM hods WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([(int) ($_SESSION['user_id'] ?? 0)]);
        $dept = (int) ($stmt->fetchColumn() ?: 0);
        $this->play((int) $pid, "et.deleted_at IS NULL AND EXISTS (SELECT 1 FROM teacher_department_assignments tda WHERE tda.teacher_id = et.teacher_id AND tda.department_id = :department_id AND tda.deleted_at IS NULL)", ['department_id' => $dept]);
    }

    public function admin($pid): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        if ($this->query('builder') === '1') {
            $this->playInBuilder((int) $pid, 'et.deleted_at IS NULL', []);
            return;
        }
        $this->play((int) $pid, 'et.deleted_at IS NULL', []);
    }

    /**
     * The eNote builder (teachers and admins only): a placement just inserted plays on the page being
     * written before that page is saved, so here the placement need only belong to the eNote
     * (topic_id) the writer may open; students never reach this, the reader keeps the strict check.
     * @param array<string, mixed> $params
     */
    private function playInBuilder(int $pid, string $access, array $params): void
    {
        $db = $this->db();
        $topicId = (int) ($this->query('topic_id') ?? 0);
        if (!SimulationSchema::ready($db) || $topicId <= 0) {
            $this->notFound('Simulation not found');
            return;
        }
        $stmt = $db->prepare(
            "SELECT es.id, es.width_pct, es.height_px, es.settings, sv.version_number, sv.doc, s.title
             FROM enote_simulations es
             JOIN simulation_versions sv ON sv.id = es.version_id
             JOIN simulations s ON s.id = es.simulation_id AND s.deleted_at IS NULL
             JOIN enote_topics et ON et.id = es.topic_id
             WHERE es.id = :pid AND es.topic_id = :topic_id AND {$access}
             LIMIT 1"
        );
        $stmt->execute(array_merge(['pid' => $pid, 'topic_id' => $topicId], $params));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $this->notFound('Simulation not found');
            return;
        }
        $this->success([
            'placement' => [
                'id' => (int) $row['id'],
                'width' => (int) $row['width_pct'],
                'height' => (int) $row['height_px'],
                'settings' => SimulationPlacements::settings(json_decode((string) $row['settings'], true)),
                'version_number' => (int) $row['version_number'],
            ],
            'title' => (string) $row['title'],
            'doc' => json_decode((string) $row['doc'], true),
        ]);
    }

    /** @param array<string, mixed> $params */
    private function play(int $pid, string $access, array $params): void
    {
        $db = $this->db();
        if (!SimulationSchema::ready($db)) {
            $this->notFound('Simulation not found');
            return;
        }
        // the page (page_id) or eNote (topic_id) it is read in: it must hold this placement
        $pageId = (int) ($this->query('page_id') ?? 0);
        $topicId = (int) ($this->query('topic_id') ?? 0);
        if ($pageId <= 0 && $topicId <= 0) {
            $this->notFound('Simulation not found');
            return;
        }
        $where = $pageId > 0 ? 'p.id = :where_id' : 'p.topic_id = :where_id';
        $stmt = $db->prepare(
            "SELECT es.id, es.width_pct, es.height_px, es.settings, sv.version_number, sv.doc, s.title, p.content AS page_content
             FROM enote_simulations es
             JOIN simulation_versions sv ON sv.id = es.version_id
             JOIN simulations s ON s.id = es.simulation_id AND s.deleted_at IS NULL
             JOIN enote_pages p ON {$where} AND p.deleted_at IS NULL AND p.content LIKE :needle
             JOIN enote_topics et ON et.id = p.topic_id
             WHERE es.id = :pid AND {$access}
             LIMIT 50"
        );
        $stmt->execute(array_merge(['pid' => $pid, 'where_id' => $pageId > 0 ? $pageId : $topicId, 'needle' => '%/tusome-sim/' . $pid . '%'], $params));
        $row = null;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (SimulationPlacements::contains((string) $r['page_content'], $pid)) {
                $row = $r;
                break;
            }
        }
        if (!$row) {
            $this->notFound('Simulation not found');
            return;
        }
        $this->success([
            'placement' => [
                'id' => (int) $row['id'],
                'width' => (int) $row['width_pct'],
                'height' => (int) $row['height_px'],
                'settings' => SimulationPlacements::settings(json_decode((string) $row['settings'], true)),
                'version_number' => (int) $row['version_number'],
            ],
            'title' => (string) $row['title'],
            'doc' => json_decode((string) $row['doc'], true),
        ]);
    }
}
