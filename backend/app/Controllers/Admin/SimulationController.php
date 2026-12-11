<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\SimulationPlacements;
use eSpace\App\Services\SimulationSchema;
use PDO;

/**
 * Simulation Studio, the admin's view: every teacher's simulations, in every department and
 * subject (teachers see only their own department's). To look at, not to change.
 */
class SimulationController extends Controller
{
    private function db(): PDO
    {
        return \eSpace\Config\Database::getInstance();
    }

    private function boot(): bool
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return false;
        }
        try {
            SimulationSchema::ensure($this->db());
        } catch (\PDOException $e) {
            error_log('SimulationSchema::ensure ' . $e->getMessage());
            $this->error('The Simulation Studio is not set up yet (database update 185).', 503);
            return false;
        }
        return true;
    }

    private const SUBJECT_JOIN = "LEFT JOIN subjects sj ON sj.id = COALESCE(s.subject_id,
            (SELECT x.id FROM subjects x WHERE x.department_id = s.department_id AND x.deleted_at IS NULL ORDER BY x.id LIMIT 1))";

    /** GET /admin/simulations/meta - departments and subjects for the filters */
    public function meta(): void
    {
        if (!$this->boot()) return;
        $db = $this->db();
        $depts = $db->query("SELECT id, name FROM departments WHERE deleted_at IS NULL ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        $subjects = $db->query("SELECT id, name, department_id FROM subjects WHERE deleted_at IS NULL ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        $this->success([
            'departments' => array_map(fn($d) => ['id' => (int) $d['id'], 'name' => $d['name']], $depts),
            'subjects' => array_map(fn($s) => ['id' => (int) $s['id'], 'name' => $s['name'], 'department_id' => $s['department_id'] !== null ? (int) $s['department_id'] : null], $subjects),
        ]);
    }

    /** GET /admin/simulations?department_id=&subject_id=&status=published|draft&q= */
    public function index(): void
    {
        if (!$this->boot()) return;
        $where = ['s.deleted_at IS NULL'];
        $params = [];
        if ($d = (int) $this->query('department_id', 0)) {
            $where[] = 's.department_id = ?';
            $params[] = $d;
        }
        if ($sid = (int) $this->query('subject_id', 0)) {
            $where[] = 'sj.id = ?';
            $params[] = $sid;
        }
        $status = $this->query('status');
        if ($status === 'published') {
            $where[] = 's.current_version_id IS NOT NULL';
        } elseif ($status === 'draft') {
            $where[] = 's.current_version_id IS NULL';
        }
        if ($q = trim((string) $this->query('q', ''))) {
            $where[] = "(s.title LIKE ? OR COALESCE(CONCAT(t.first_name, ' ', t.last_name), u.username) LIKE ?)";
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        $stmt = $this->db()->prepare(
            "SELECT s.id, s.title, s.description, s.subject, s.thumbnail, s.visibility, s.current_version_id, s.created_at, s.updated_at,
                    v.version_number, COALESCE(CONCAT(t.first_name, ' ', t.last_name), CONCAT('School (', u.username, ')')) AS owner_name, s.admin_id, d.name AS department_name, sj.name AS subject_name,
                    (SELECT COUNT(*) FROM enote_simulations es WHERE es.simulation_id = s.id AND es.detached_at IS NULL) AS placements
             FROM simulations s
             LEFT JOIN simulation_versions v ON v.id = s.current_version_id
             LEFT JOIN teachers t ON t.id = s.teacher_id
             LEFT JOIN users u ON u.id = s.admin_id
             LEFT JOIN departments d ON d.id = s.department_id
             " . self::SUBJECT_JOIN . "
             WHERE " . implode(' AND ', $where) . "
             ORDER BY s.updated_at DESC
             LIMIT 500"
        );
        $stmt->execute($params);
        $rows = array_map(fn($r) => [
            'id' => (int) $r['id'],
            'title' => (string) $r['title'],
            'description' => (string) $r['description'],
            'thumbnail' => $r['thumbnail'],
            'visibility' => $r['visibility'],
            'status' => $r['current_version_id'] ? 'published' : 'draft',
            'version_number' => $r['version_number'] !== null ? (int) $r['version_number'] : null,
            'owner_name' => trim((string) $r['owner_name']),
            'department_name' => $r['department_name'],
            'subject_name' => $r['subject_name'],
            'placements' => (int) $r['placements'],
            'by_school' => $r['admin_id'] !== null,
            // an admin edits their own in the Studio; teachers' they look at
            'is_mine' => $r['admin_id'] !== null && (int) $r['admin_id'] === (int) ($_SESSION['user_id'] ?? 0),
            'updated_at' => $r['updated_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
        $this->success(['simulations' => $rows]);
    }

    /** GET /admin/simulations/{id} - its latest published version (or the draft), versions and the pages it is on */
    public function show($id): void
    {
        if (!$this->boot()) return;
        $db = $this->db();
        $stmt = $db->prepare(
            "SELECT s.*, COALESCE(CONCAT(t.first_name, ' ', t.last_name), CONCAT('School (', u.username, ')')) AS owner_name, d.name AS department_name, sj.name AS subject_name
             FROM simulations s
             LEFT JOIN teachers t ON t.id = s.teacher_id
             LEFT JOIN users u ON u.id = s.admin_id
             LEFT JOIN departments d ON d.id = s.department_id
             " . self::SUBJECT_JOIN . "
             WHERE s.id = ? AND s.deleted_at IS NULL"
        );
        $stmt->execute([(int) $id]);
        $sim = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $doc = $sim['draft_doc'];
        $showing = 'draft';
        if ($sim['current_version_id']) {
            $q = $db->prepare("SELECT doc FROM simulation_versions WHERE id = ?");
            $q->execute([(int) $sim['current_version_id']]);
            $doc = $q->fetchColumn() ?: $doc;
            $showing = 'published';
        }
        $v = $db->prepare("SELECT id, version_number, notes, published_at FROM simulation_versions WHERE simulation_id = ? ORDER BY version_number DESC");
        $v->execute([(int) $sim['id']]);
        $p = $db->prepare(
            "SELECT es.*, sv.version_number, et.title AS topic_title, pg.order_number, pg.title AS page_title, (pg.id IS NULL) AS page_missing,
                    CONCAT(t.first_name, ' ', t.last_name) AS enote_owner
             FROM enote_simulations es
             JOIN simulation_versions sv ON sv.id = es.version_id
             JOIN enote_topics et ON et.id = es.topic_id AND et.deleted_at IS NULL
             LEFT JOIN enote_pages pg ON pg.id = es.page_id AND pg.deleted_at IS NULL
             LEFT JOIN teachers t ON t.id = et.teacher_id
             WHERE es.simulation_id = ? AND es.detached_at IS NULL
             ORDER BY et.title, pg.order_number"
        );
        $p->execute([(int) $sim['id']]);
        $this->success([
            'simulation' => [
                'id' => (int) $sim['id'],
                'title' => (string) $sim['title'],
                'description' => (string) $sim['description'],
                'owner_name' => trim((string) $sim['owner_name']),
                'department_name' => $sim['department_name'],
                'subject_name' => $sim['subject_name'],
                'visibility' => $sim['visibility'],
                'showing' => $showing,
            ],
            'doc' => json_decode((string) $doc, true),
            'versions' => array_map(fn($r) => ['id' => (int) $r['id'], 'version_number' => (int) $r['version_number'], 'notes' => $r['notes'], 'published_at' => $r['published_at']], $v->fetchAll(PDO::FETCH_ASSOC)),
            'placements' => array_map(fn($r) => SimulationPlacements::present($r) + ['enote_owner' => trim((string) $r['enote_owner'])], $p->fetchAll(PDO::FETCH_ASSOC)),
        ]);
    }
}
