<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Teacher;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\DepartmentContent;
use eSpace\App\Services\SimulationDoc;
use eSpace\App\Services\SimulationPlacements;
use eSpace\App\Services\SimulationSchema;
use InvalidArgumentException;
use PDO;

/**
 * Simulation Studio (teachers): their simulations, versions, sharing with the department, and
 * placing them on the pages of eNotes they may edit.
 *
 * A simulation has a working copy (draft_doc) and published versions. Students only ever see a
 * published version: each placement on a page shows the version it was placed with, until the
 * teacher moves it to a newer one (publish() lists the placements left on older versions).
 */
class SimulationController extends Controller
{
    private function db(): PDO
    {
        return \eSpace\Config\Database::getInstance();
    }

    /** an admin works in the Studio too: their simulations are the school's (admin_id, no teacher) */
    private function isAdmin(): bool
    {
        return in_array($_SESSION['role'] ?? null, ['admin', 'super_admin'], true);
    }

    /** the column that says whose a simulation is */
    private function ownerCol(): string
    {
        return $this->isAdmin() ? 'admin_id' : 'teacher_id';
    }

    private function isOwner(array $sim): bool
    {
        return (int) ($sim[$this->ownerCol()] ?? 0) === $this->teacherId() && $this->teacherId() > 0;
    }

    /** [teacher_id, admin_id] for a new simulation */
    private function ownerValues(): array
    {
        return $this->isAdmin() ? [null, $this->teacherId()] : [$this->teacherId(), null];
    }

    /**
     * Which eNotes may be changed: a teacher's own (and their departments' for editors); an admin's,
     * all. Always uses :teacher_id once, so the same parameters fit both.
     */
    private function topicScope(string $alias, int $tid, bool $view = false): string
    {
        if ($this->isAdmin()) {
            return '(:teacher_id >= 0)';
        }
        return $view
            ? DepartmentContent::viewable($alias, 'teacher_id', ':teacher_id', $tid, $this->getActiveDepartmentId())
            : DepartmentContent::editable($alias, 'teacher_id', ':teacher_id', $tid);
    }

    /** the teacher a page edit is recorded against in its history (an admin's: none) */
    private function editor(int $tid): int
    {
        return $this->isAdmin() ? 0 : $tid;
    }

    private function teacherId(): int
    {
        if (($_SESSION['role'] ?? null) === 'hod') {
            return (int) ($_SESSION['teacher_id'] ?? 0);
        }
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    /** signed in as a teacher, tables made: the teacher's id; otherwise answers and gives 0 */
    private function boot(): int
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return 0;
        }
        $tid = $this->teacherId();
        if ($tid <= 0) {
            $this->error('Teacher not found', 403);
            return 0;
        }
        try {
            SimulationSchema::ensure($this->db());
        } catch (\PDOException $e) {
            error_log('SimulationSchema::ensure ' . $e->getMessage());
            $this->error('The Simulation Studio is not set up yet (database update 185).', 503);
            return 0;
        }
        return $tid;
    }

    private function own(int $id, int $tid): ?array
    {
        $stmt = $this->db()->prepare("SELECT * FROM simulations WHERE id = ? AND {$this->ownerCol()} = ? AND deleted_at IS NULL");
        $stmt->execute([$id, $tid]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** the teacher's own, or one a colleague shared with the department (published) */
    private function usable(int $id, int $tid): ?array
    {
        if ($this->isAdmin()) {
            $stmt = $this->db()->prepare("SELECT * FROM simulations WHERE id = ? AND deleted_at IS NULL");
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $dept = (int) ($this->getActiveDepartmentId() ?? 0);
        $stmt = $this->db()->prepare(
            "SELECT * FROM simulations WHERE id = ? AND deleted_at IS NULL
               AND (teacher_id = ? OR (visibility = 'department' AND department_id = ? AND current_version_id IS NOT NULL))"
        );
        $stmt->execute([$id, $tid, $dept]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** a page of an eNote this teacher may edit */
    private function editablePage(int $pageId, int $tid): ?array
    {
        $stmt = $this->db()->prepare(
            "SELECT ep.id, ep.topic_id, ep.order_number, ep.title, et.title AS topic_title
             FROM enote_pages ep JOIN enote_topics et ON et.id = ep.topic_id
             WHERE ep.id = :id AND ep.deleted_at IS NULL AND et.deleted_at IS NULL AND " . $this->topicScope('et.', $tid)
        );
        $stmt->execute(['id' => $pageId, 'teacher_id' => $tid]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** a placement on an eNote this teacher may edit */
    private function editablePlacement(int $pid, int $tid): ?array
    {
        $stmt = $this->db()->prepare(
            "SELECT es.*, s.title AS simulation_title, s.current_version_id
             FROM enote_simulations es
             JOIN enote_topics et ON et.id = es.topic_id AND et.deleted_at IS NULL
             JOIN simulations s ON s.id = es.simulation_id
             WHERE es.id = :id AND " . $this->topicScope('et.', $tid)
        );
        $stmt->execute(['id' => $pid, 'teacher_id' => $tid]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function summary(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'title' => (string) $r['title'],
            'description' => (string) $r['description'],
            'subject' => (string) $r['subject'],
            'subject_id' => isset($r['subject_id_eff']) ? (int) $r['subject_id_eff'] : null,
            'subject_name' => $r['subject_name'] ?? null,
            'department_name' => $r['department_name'] ?? null,
            'thumbnail' => $r['thumbnail'] ?? null,
            'visibility' => (string) $r['visibility'],
            'status' => $r['current_version_id'] ? 'published' : 'draft',
            'version_number' => isset($r['version_number']) ? (int) $r['version_number'] : null,
            'has_unpublished_changes' => $r['current_version_id'] ? (($r['version_hash'] ?? '') !== $r['draft_hash']) : true,
            'placements' => (int) ($r['placements'] ?? 0),
            'owner_name' => isset($r['owner_name']) ? trim((string) $r['owner_name']) : null,
            'is_mine' => $this->isOwner($r),
            'by_school' => $r['teacher_id'] === null,
            'template_key' => $r['template_key'] ?? null,
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
        ];
    }

    private const LIST_SELECT = "SELECT s.id, s.teacher_id, s.admin_id, s.title, s.description, s.subject, s.thumbnail, s.visibility, s.current_version_id, s.draft_hash,
            s.template_key, s.created_at, s.updated_at, v.version_number, v.doc_hash AS version_hash,
            (SELECT COUNT(*) FROM enote_simulations es WHERE es.simulation_id = s.id AND es.detached_at IS NULL) AS placements,
            COALESCE(CONCAT(t.first_name, ' ', t.last_name), CONCAT('School (', u.username, ')')) AS owner_name, sj.id AS subject_id_eff, sj.name AS subject_name, d.name AS department_name
        FROM simulations s
        LEFT JOIN simulation_versions v ON v.id = s.current_version_id
        LEFT JOIN teachers t ON t.id = s.teacher_id
        LEFT JOIN users u ON u.id = s.admin_id
        LEFT JOIN departments d ON d.id = s.department_id
        LEFT JOIN subjects sj ON sj.id = COALESCE(s.subject_id,
            (SELECT x.id FROM subjects x WHERE x.department_id = s.department_id AND x.deleted_at IS NULL ORDER BY x.id LIMIT 1))";

    /** the subjects of the teacher's (active) department: the only ones their simulations are for */
    private function departmentSubjects(): array
    {
        if ($this->isAdmin()) {
            // an admin makes them for any department's subject
            $stmt = $this->db()->query("SELECT id, name, code, department_id FROM subjects WHERE deleted_at IS NULL AND department_id IS NOT NULL ORDER BY name");
        } else {
            $stmt = $this->db()->prepare("SELECT id, name, code, department_id FROM subjects WHERE department_id = ? AND deleted_at IS NULL ORDER BY name");
            $stmt->execute([(int) ($this->getActiveDepartmentId() ?? 0)]);
        }
        return array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'code' => (string) $r['code'], 'department_id' => (int) $r['department_id'], 'key' => SimulationDoc::subjectKey($r['code'], $r['name'])], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** a subject id the teacher may use (one of their department's), or the department's first; with its group key */
    private function pickSubject(mixed $wanted): array
    {
        $subjects = $this->departmentSubjects();
        foreach ($subjects as $sj) {
            if ((int) $wanted === $sj['id']) {
                return [$sj['id'], $sj['key'], $sj['department_id']];
            }
        }
        return $subjects ? [$subjects[0]['id'], $subjects[0]['key'], $subjects[0]['department_id']] : [null, 'other', null];
    }

    /** "the department's simulations": in the teacher's active department (older ones with none count too) */
    private function deptClause(string $alias = 's.'): string
    {
        if ($this->isAdmin()) {
            return '1=1';
        }
        return "({$alias}department_id = " . (int) ($this->getActiveDepartmentId() ?? 0) . " OR {$alias}department_id IS NULL)";
    }

    /** GET /teacher/simulations/subjects - the department's subjects (for the Studio's filters and forms) */
    public function subjects(): void
    {
        if (!$this->boot()) return;
        if ($this->isAdmin()) {
            $depts = $this->db()->query("SELECT id, name FROM departments WHERE deleted_at IS NULL")->fetchAll(PDO::FETCH_KEY_PAIR);
            $subjects = array_map(fn($sj) => $sj + ['department_name' => $depts[$sj['department_id']] ?? null], $this->departmentSubjects());
            $this->success(['department' => null, 'subjects' => $subjects, 'is_admin' => true]);
            return;
        }
        $dept = (int) ($this->getActiveDepartmentId() ?? 0);
        $q = $this->db()->prepare("SELECT name FROM departments WHERE id = ?");
        $q->execute([$dept]);
        $this->success(['department' => ['id' => $dept, 'name' => $q->fetchColumn() ?: null], 'subjects' => $this->departmentSubjects()]);
    }

    /**
     * GET /teacher/simulations?scope=mine|shared&subject_id=&q= (the teacher's active department only)
     */
    public function index(): void
    {
        if (!$tid = $this->boot()) return;
        $db = $this->db();
        $where = ['s.deleted_at IS NULL'];
        $params = [];
        if ($this->query('scope') === 'shared') {
            // colleagues' and the school's (admin-made) published ones for the department
            $where[] = "s.visibility = 'department' AND s.department_id = ? AND (s.teacher_id IS NULL OR s.teacher_id <> ?) AND s.current_version_id IS NOT NULL";
            $params[] = (int) ($this->getActiveDepartmentId() ?? 0);
            $params[] = $tid;
        } else {
            $where[] = 's.' . $this->ownerCol() . ' = ? AND ' . $this->deptClause();
            $params[] = $tid;
        }
        if ($subjectId = (int) $this->query('subject_id', 0)) {
            $where[] = 'sj.id = ?';
            $params[] = $subjectId;
        }
        if ($q = trim((string) $this->query('q', ''))) {
            $where[] = '(s.title LIKE ? OR s.description LIKE ?)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        $stmt = $db->prepare(self::LIST_SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY s.updated_at DESC LIMIT 200');
        $stmt->execute($params);
        $this->success(['simulations' => array_map([$this, 'summary'], $stmt->fetchAll(PDO::FETCH_ASSOC))]);
    }

    /**
     * POST /teacher/simulations {title, subject, description, doc, template_key}
     */
    public function store(): void
    {
        if (!$tid = $this->boot()) return;
        $data = $this->input();
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $this->validationError(['title' => 'Give the simulation a name']);
            return;
        }
        try {
            $doc = SimulationDoc::validate($data['doc'] ?? ['schema' => 1]);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage(), 422);
            return;
        }
        $json = json_encode($doc);
        $templateKey = preg_match('/^[a-z0-9-]{1,60}$/', (string) ($data['template_key'] ?? '')) ? $data['template_key'] : null;
        [$subjectId, $subjectKey, $subjectDept] = $this->pickSubject($data['subject_id'] ?? null);
        [$ownerTeacher, $ownerAdmin] = $this->ownerValues();
        $db = $this->db(); // one handle: getInstance() runs SELECT 1, which clears lastInsertId
        $stmt = $db->prepare(
            "INSERT INTO simulations (teacher_id, admin_id, department_id, subject_id, title, description, subject, draft_doc, draft_hash, thumbnail, template_key, visibility)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $ownerTeacher, $ownerAdmin, $this->isAdmin() ? $subjectDept : $this->getActiveDepartmentId(), $subjectId, mb_substr($title, 0, 160), mb_substr(trim((string) ($data['description'] ?? '')), 0, 1000),
            $subjectKey !== 'other' ? $subjectKey : SimulationDoc::subject($data['subject'] ?? 'other'), $json, sha1($json), SimulationDoc::thumbnail($data['thumbnail'] ?? null), $templateKey,
            // the school's simulations are for the department's teachers from the start
            $this->isAdmin() ? 'department' : 'private',
        ]);
        $this->success(['id' => (int) $db->lastInsertId()], 'Simulation created');
    }

    /**
     * GET /teacher/simulations/{id} - the working copy (own) or the published version (a colleague's shared one)
     */
    public function show($id): void
    {
        if (!$tid = $this->boot()) return;
        $sim = $this->usable((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $db = $this->db();
        $mine = $this->isOwner($sim);
        $versions = [];
        $current = null;
        $stmt = $db->prepare("SELECT id, version_number, title, notes, doc_hash, published_at FROM simulation_versions WHERE simulation_id = ? ORDER BY version_number DESC");
        $stmt->execute([(int) $sim['id']]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $v) {
            if ((int) $v['id'] === (int) $sim['current_version_id']) {
                $current = $v;
            }
            $versions[] = ['id' => (int) $v['id'], 'version_number' => (int) $v['version_number'], 'title' => $v['title'], 'notes' => $v['notes'], 'published_at' => $v['published_at'], 'current' => (int) $v['id'] === (int) $sim['current_version_id']];
        }
        if ($mine) {
            $doc = json_decode((string) $sim['draft_doc'], true);
        } else {
            $q = $db->prepare("SELECT doc FROM simulation_versions WHERE id = ?");
            $q->execute([(int) $sim['current_version_id']]);
            $doc = json_decode((string) $q->fetchColumn(), true);
            $versions = array_values(array_filter($versions, fn($v) => $v['current']));
        }
        $this->success([
            'simulation' => [
                'id' => (int) $sim['id'],
                'title' => (string) $sim['title'],
                'description' => (string) $sim['description'],
                'subject' => (string) $sim['subject'],
                'subject_id' => $sim['subject_id'] !== null ? (int) $sim['subject_id'] : null,
                'visibility' => (string) $sim['visibility'],
                'status' => $sim['current_version_id'] ? 'published' : 'draft',
                'version_number' => $current ? (int) $current['version_number'] : null,
                'has_unpublished_changes' => $current ? $current['doc_hash'] !== $sim['draft_hash'] : true,
                'can_edit' => $mine,
                'template_key' => $sim['template_key'],
                'updated_at' => $sim['updated_at'],
            ],
            'doc' => $doc,
            'versions' => $versions,
            'placements' => $mine ? $this->placementRows((int) $sim['id'], $tid) : [],
        ]);
    }

    /**
     * PUT /teacher/simulations/{id} {title?, description?, subject?, visibility?, doc?, thumbnail?}
     */
    public function update($id): void
    {
        if (!$tid = $this->boot()) return;
        $sim = $this->own((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $data = $this->input();
        $sets = [];
        $params = [];
        if (array_key_exists('title', $data)) {
            $title = trim((string) $data['title']);
            if ($title === '') {
                $this->validationError(['title' => 'Give the simulation a name']);
                return;
            }
            $sets[] = 'title = ?';
            $params[] = mb_substr($title, 0, 160);
        }
        if (array_key_exists('description', $data)) {
            $sets[] = 'description = ?';
            $params[] = mb_substr(trim((string) $data['description']), 0, 1000);
        }
        if (array_key_exists('subject_id', $data)) {
            // only a subject of the teacher's department
            [$subjectId, $subjectKey, $subjectDept] = $this->pickSubject($data['subject_id']);
            $sets[] = 'subject_id = ?';
            $params[] = $subjectId;
            if ($this->isAdmin() && $subjectDept) {
                $sets[] = 'department_id = ?';
                $params[] = $subjectDept;
            }
            if ($subjectKey !== 'other') {
                $sets[] = 'subject = ?';
                $params[] = $subjectKey;
            }
        }
        if (array_key_exists('visibility', $data)) {
            $sets[] = 'visibility = ?';
            $params[] = $data['visibility'] === 'department' ? 'department' : 'private';
        }
        if (array_key_exists('doc', $data)) {
            try {
                $doc = SimulationDoc::validate($data['doc']);
            } catch (InvalidArgumentException $e) {
                $this->error($e->getMessage(), 422);
                return;
            }
            $json = json_encode($doc);
            $sets[] = 'draft_doc = ?';
            $params[] = $json;
            $sets[] = 'draft_hash = ?';
            $params[] = sha1($json);
        }
        if (array_key_exists('thumbnail', $data)) {
            $thumb = SimulationDoc::thumbnail($data['thumbnail']);
            if ($thumb !== null) {
                $sets[] = 'thumbnail = ?';
                $params[] = $thumb;
            }
        }
        if (!$sets) {
            $this->error('Nothing to save', 400);
            return;
        }
        $sets[] = 'updated_at = NOW()';
        $params[] = (int) $sim['id'];
        $this->db()->prepare('UPDATE simulations SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);

        $fresh = $this->own((int) $sim['id'], $tid);
        $hash = null;
        if ($fresh && $fresh['current_version_id']) {
            $q = $this->db()->prepare("SELECT doc_hash FROM simulation_versions WHERE id = ?");
            $q->execute([(int) $fresh['current_version_id']]);
            $hash = $q->fetchColumn();
        }
        $this->success([
            'updated_at' => $fresh['updated_at'] ?? null,
            'has_unpublished_changes' => $hash === null || $hash !== ($fresh['draft_hash'] ?? ''),
        ], 'Saved');
    }

    /**
     * DELETE /teacher/simulations/{id}?remove_placements=1
     * While it is on eNote pages it is not deleted unless it is taken off them too.
     */
    public function destroy($id): void
    {
        if (!$tid = $this->boot()) return;
        // an admin may delete any simulation (a teacher's too); a teacher only their own
        $sim = $this->isAdmin() ? $this->usable((int) $id, $tid) : $this->own((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $db = $this->db();
        $placements = array_values(array_filter($this->placementRows((int) $sim['id'], $tid, true), fn($p) => !$p['detached']));
        if ($placements && $this->query('remove_placements') !== '1') {
            $this->json([
                'success' => false,
                'code' => 'in_use',
                'message' => 'This simulation is on ' . count($placements) . ' eNote page' . (count($placements) === 1 ? '' : 's') . '. Take it off those pages first, or delete it and take it off them in one go.',
                'data' => ['placements' => $placements],
            ], 409);
            return;
        }
        foreach ($this->placementRows((int) $sim['id'], $tid, true) as $p) {
            if (!$p['page_missing']) {
                SimulationPlacements::editPage($db, $p['page_id'], fn($html) => SimulationPlacements::remove($html, $p['id']), $this->editor($tid));
            }
            $db->prepare("DELETE FROM enote_simulations WHERE id = ?")->execute([$p['id']]);
        }
        $db->prepare("UPDATE simulations SET deleted_at = NOW() WHERE id = ?")->execute([(int) $sim['id']]);
        $this->success([], 'Simulation deleted');
    }

    /**
     * POST /teacher/simulations/{id}/duplicate {title?} - "Save as": a new simulation of the teacher's
     * own (from the working copy of their own, or the published version of a colleague's)
     */
    public function duplicate($id): void
    {
        if (!$tid = $this->boot()) return;
        $sim = $this->usable((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $db = $this->db();
        $data = $this->input();
        $mine = $this->isOwner($sim);
        if (array_key_exists('doc', $data) && $mine) {
            try {
                $json = json_encode(SimulationDoc::validate($data['doc']));
            } catch (InvalidArgumentException $e) {
                $this->error($e->getMessage(), 422);
                return;
            }
        } elseif ($mine) {
            $json = (string) $sim['draft_doc'];
        } else {
            $q = $db->prepare("SELECT doc FROM simulation_versions WHERE id = ?");
            $q->execute([(int) $sim['current_version_id']]);
            $json = (string) $q->fetchColumn();
        }
        $title = trim((string) ($data['title'] ?? '')) ?: ('Copy of ' . $sim['title']);
        $db->prepare(
            "INSERT INTO simulations (teacher_id, admin_id, department_id, subject_id, title, description, subject, draft_doc, draft_hash, thumbnail, template_key, copied_from_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([...$this->ownerValues(), $this->isAdmin() ? $sim['department_id'] : $this->getActiveDepartmentId(), $this->isAdmin() ? $sim['subject_id'] : $this->pickSubject($sim['subject_id'])[0], mb_substr($title, 0, 160), $sim['description'], $sim['subject'], $json, sha1($json), $sim['thumbnail'], $sim['template_key'], (int) $sim['id']]);
        $this->success(['id' => (int) $db->lastInsertId()], 'Saved as a new simulation');
    }

    /**
     * POST /teacher/simulations/{id}/publish {notes?} - the working copy becomes the next version
     */
    public function publish($id): void
    {
        if (!$tid = $this->boot()) return;
        $sim = $this->own((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $db = $this->db();
        try {
            $json = json_encode(SimulationDoc::validate((string) $sim['draft_doc']));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage(), 422);
            return;
        }
        $hash = sha1($json);
        $q = $db->prepare("SELECT id, version_number, doc_hash FROM simulation_versions WHERE simulation_id = ? ORDER BY version_number DESC LIMIT 1");
        $q->execute([(int) $sim['id']]);
        $last = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($last && $last['doc_hash'] === $hash && (int) $last['id'] === (int) $sim['current_version_id']) {
            $this->error('Nothing has changed since version ' . (int) $last['version_number'] . ', so there is nothing new to publish.', 409);
            return;
        }
        $number = $last ? (int) $last['version_number'] + 1 : 1;
        $db->beginTransaction();
        try {
            $db->prepare("INSERT INTO simulation_versions (simulation_id, version_number, title, doc, doc_hash, notes, published_by) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([(int) $sim['id'], $number, $sim['title'], $json, $hash, mb_substr(trim((string) ($this->input('notes') ?? '')), 0, 500), $tid]);
            $vid = (int) $db->lastInsertId();
            $db->prepare("UPDATE simulations SET current_version_id = ?, draft_doc = ?, draft_hash = ?, updated_at = NOW() WHERE id = ?")->execute([$vid, $json, $hash, (int) $sim['id']]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('Simulation publish ' . $e->getMessage());
            $this->error('The simulation could not be published', 500);
            return;
        }
        $older = array_values(array_filter($this->placementRows((int) $sim['id'], $tid), fn($p) => $p['version_id'] !== $vid && !$p['page_missing']));
        $this->success([
            'version' => ['id' => $vid, 'version_number' => $number],
            'older_placements' => $older,
        ], 'Published as version ' . $number);
    }

    /** GET /teacher/simulations/{id}/versions/{vid} */
    public function version($id, $vid): void
    {
        if (!$tid = $this->boot()) return;
        $sim = $this->usable((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $mine = $this->isOwner($sim);
        if (!$mine && (int) $vid !== (int) $sim['current_version_id']) {
            $this->notFound('Version not found');
            return;
        }
        $q = $this->db()->prepare("SELECT id, version_number, title, notes, doc, published_at FROM simulation_versions WHERE id = ? AND simulation_id = ?");
        $q->execute([(int) $vid, (int) $sim['id']]);
        $v = $q->fetch(PDO::FETCH_ASSOC);
        if (!$v) {
            $this->notFound('Version not found');
            return;
        }
        $this->success(['version' => ['id' => (int) $v['id'], 'version_number' => (int) $v['version_number'], 'title' => $v['title'], 'notes' => $v['notes'], 'published_at' => $v['published_at']], 'doc' => json_decode((string) $v['doc'], true)]);
    }

    /** POST /teacher/simulations/{id}/versions/{vid}/restore - the working copy goes back to that version */
    public function restore($id, $vid): void
    {
        if (!$tid = $this->boot()) return;
        $sim = $this->own((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $q = $this->db()->prepare("SELECT doc, doc_hash, version_number FROM simulation_versions WHERE id = ? AND simulation_id = ?");
        $q->execute([(int) $vid, (int) $sim['id']]);
        $v = $q->fetch(PDO::FETCH_ASSOC);
        if (!$v) {
            $this->notFound('Version not found');
            return;
        }
        $this->db()->prepare("UPDATE simulations SET draft_doc = ?, draft_hash = ?, updated_at = NOW() WHERE id = ?")->execute([$v['doc'], $v['doc_hash'], (int) $sim['id']]);
        $this->success(['doc' => json_decode((string) $v['doc'], true)], 'Your working copy is now version ' . (int) $v['version_number']);
    }

    // ---------------------------------------------------------------- placements

    /** @return array<int, array<string, mixed>> */
    private function placementRows(int $simulationId, int $tid, bool $includeDetached = false): array
    {
        $stmt = $this->db()->prepare(
            "SELECT es.*, v.version_number, lv.version_number AS latest_version_number, et.title AS topic_title,
                    p.order_number, p.title AS page_title, (p.id IS NULL) AS page_missing,
                    COALESCE(et.class_group_name, CONCAT(c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT(' ', c.stream_name)))) AS class_label
             FROM enote_simulations es
             JOIN simulation_versions v ON v.id = es.version_id
             JOIN simulations s ON s.id = es.simulation_id
             LEFT JOIN simulation_versions lv ON lv.id = s.current_version_id
             JOIN enote_topics et ON et.id = es.topic_id AND et.deleted_at IS NULL
             LEFT JOIN enote_pages p ON p.id = es.page_id AND p.deleted_at IS NULL
             LEFT JOIN classes c ON c.id = et.class_id
             WHERE es.simulation_id = :sid AND " . $this->topicScope('et.', $tid) . "
             ORDER BY et.title, p.order_number"
        );
        $stmt->execute(['sid' => $simulationId, 'teacher_id' => $tid]);
        $rows = array_map([SimulationPlacements::class, 'present'], $stmt->fetchAll(PDO::FETCH_ASSOC));
        return $includeDetached ? $rows : array_values(array_filter($rows, fn($r) => !$r['detached']));
    }

    /** GET /teacher/simulations/{id}/placements */
    public function placements($id): void
    {
        if (!$tid = $this->boot()) return;
        $sim = $this->usable((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        $this->success(['placements' => $this->placementRows((int) $sim['id'], $tid)]);
    }

    /**
     * POST /teacher/simulations/{id}/placements {page_id, width, height, settings, append}
     * Places the simulation's published version on a page. append: the server adds it at the end
     * of the page's writing (from the Studio); otherwise the builder puts the returned figure where
     * the teacher's cursor is and saves the page itself.
     */
    public function addPlacement($id): void
    {
        if (!$tid = $this->boot()) return;
        $sim = $this->usable((int) $id, $tid);
        if (!$sim) {
            $this->notFound('Simulation not found');
            return;
        }
        if (!$sim['current_version_id']) {
            $this->error('Publish the simulation first: students see its published version.', 409);
            return;
        }
        $data = $this->input();
        $page = $this->editablePage((int) ($data['page_id'] ?? 0), $tid);
        if (!$page) {
            $this->notFound('Page not found, or it is not yours to change');
            return;
        }
        $height = max(200, min(900, (int) ($data['height'] ?? 380)));
        $width = max(30, min(100, (int) ($data['width'] ?? 100)));
        $settings = json_encode(SimulationPlacements::settings($data['settings'] ?? []));
        $db = $this->db();
        $db->prepare(
            "INSERT INTO enote_simulations (simulation_id, version_id, topic_id, page_id, width_pct, height_px, settings, inserted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([(int) $sim['id'], (int) $sim['current_version_id'], (int) $page['topic_id'], (int) $page['id'], $width, $height, $settings, $tid]);
        $pid = (int) $db->lastInsertId();
        $figure = SimulationPlacements::embedHtml($pid, $height, $width, (string) $sim['title']);
        if (!empty($data['append'])) {
            SimulationPlacements::editPage($db, (int) $page['id'], fn($html) => SimulationPlacements::append($html, $figure), $this->editor($tid));
            $db->prepare("UPDATE enote_simulations SET display_order = ? WHERE id = ?")->execute([max(1, count(SimulationPlacements::idsIn($figure))), $pid]);
        }
        $row = $this->placementById($pid);
        $this->success([
            'placement' => $row,
            'embed_html' => $figure,
            'embed_url' => '/tusome-sim/' . $pid . '?h=' . $height . '&w=' . $width . '&t=' . rawurlencode(mb_substr((string) $sim['title'], 0, 60)),
        ], !empty($data['append']) ? 'Added to page ' . (int) $page['order_number'] . ' of "' . html_entity_decode((string) $page['topic_title'], ENT_QUOTES, 'UTF-8') . '"' : 'Simulation placed');
    }

    private function placementById(int $pid): ?array
    {
        $stmt = $this->db()->prepare(
            "SELECT es.*, v.version_number, lv.version_number AS latest_version_number, s.title AS simulation_title, et.title AS topic_title, p.order_number, p.title AS page_title, (p.id IS NULL) AS page_missing
             FROM enote_simulations es
             JOIN simulation_versions v ON v.id = es.version_id
             JOIN simulations s ON s.id = es.simulation_id
             LEFT JOIN simulation_versions lv ON lv.id = s.current_version_id
             JOIN enote_topics et ON et.id = es.topic_id
             LEFT JOIN enote_pages p ON p.id = es.page_id AND p.deleted_at IS NULL
             WHERE es.id = ?"
        );
        $stmt->execute([$pid]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return $r ? SimulationPlacements::present($r) : null;
    }

    /**
     * PUT /teacher/simulations/placements/{pid} {width?, height?, settings?, version?: 'latest'|id, rewrite?}
     * rewrite: the server changes the size in the page's writing too (from the Studio; the builder
     * changes its own copy of the page and saves it).
     */
    public function updatePlacement($pid): void
    {
        if (!$tid = $this->boot()) return;
        $p = $this->editablePlacement((int) $pid, $tid);
        if (!$p) {
            $this->notFound('Placement not found');
            return;
        }
        $data = $this->input();
        $db = $this->db();
        $height = array_key_exists('height', $data) ? max(200, min(900, (int) $data['height'])) : (int) $p['height_px'];
        $width = array_key_exists('width', $data) ? max(30, min(100, (int) $data['width'])) : (int) $p['width_pct'];
        $settings = array_key_exists('settings', $data) ? json_encode(SimulationPlacements::settings($data['settings'])) : $p['settings'];
        $versionId = (int) $p['version_id'];
        if (array_key_exists('version', $data)) {
            if ($data['version'] === 'latest') {
                $versionId = (int) ($p['current_version_id'] ?: $versionId);
            } else {
                $q = $db->prepare("SELECT id FROM simulation_versions WHERE id = ? AND simulation_id = ?");
                $q->execute([(int) $data['version'], (int) $p['simulation_id']]);
                $versionId = (int) ($q->fetchColumn() ?: $versionId);
            }
        }
        $db->prepare("UPDATE enote_simulations SET width_pct = ?, height_px = ?, settings = ?, version_id = ? WHERE id = ?")
            ->execute([$width, $height, $settings, $versionId, (int) $p['id']]);
        if (!empty($data['rewrite']) && ($width !== (int) $p['width_pct'] || $height !== (int) $p['height_px'])) {
            SimulationPlacements::editPage($db, (int) $p['page_id'], fn($html) => SimulationPlacements::resize($html, (int) $p['id'], $height, $width, (string) $p['simulation_title']), $this->editor($tid));
        }
        $this->success(['placement' => $this->placementById((int) $p['id'])], 'Placement updated');
    }

    /** POST /teacher/simulations/placements/update-version {placement_ids: []} - to each one's latest version */
    public function updateVersions(): void
    {
        if (!$tid = $this->boot()) return;
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($this->input('placement_ids') ?? [])))));
        $done = 0;
        foreach ($ids as $pid) {
            $p = $this->editablePlacement($pid, $tid);
            if ($p && $p['current_version_id'] && (int) $p['current_version_id'] !== (int) $p['version_id']) {
                $this->db()->prepare("UPDATE enote_simulations SET version_id = ? WHERE id = ?")->execute([(int) $p['current_version_id'], $pid]);
                $done++;
            }
        }
        $this->success(['updated' => $done], $done === 1 ? '1 page now shows the latest version' : "{$done} pages now show the latest version");
    }

    /** POST /teacher/simulations/placements/{pid}/move {page_id} - to another page (of any eNote the teacher may edit) */
    public function movePlacement($pid): void
    {
        if (!$tid = $this->boot()) return;
        $p = $this->editablePlacement((int) $pid, $tid);
        if (!$p) {
            $this->notFound('Placement not found');
            return;
        }
        $target = $this->editablePage((int) ($this->input('page_id') ?? 0), $tid);
        if (!$target) {
            $this->notFound('Page not found, or it is not yours to change');
            return;
        }
        if ((int) $target['id'] === (int) $p['page_id']) {
            $this->error('It is already on that page', 409);
            return;
        }
        $db = $this->db();
        SimulationPlacements::editPage($db, (int) $p['page_id'], fn($html) => SimulationPlacements::remove($html, (int) $p['id']), $this->editor($tid));
        $figure = SimulationPlacements::embedHtml((int) $p['id'], (int) $p['height_px'], (int) $p['width_pct'], (string) $p['simulation_title']);
        SimulationPlacements::editPage($db, (int) $target['id'], fn($html) => SimulationPlacements::append($html, $figure), $this->editor($tid));
        $db->prepare("UPDATE enote_simulations SET page_id = ?, topic_id = ?, detached_at = NULL WHERE id = ?")->execute([(int) $target['id'], (int) $target['topic_id'], (int) $p['id']]);
        $this->success(['placement' => $this->placementById((int) $p['id'])], 'Moved to page ' . (int) $target['order_number']);
    }

    /**
     * DELETE /teacher/simulations/placements/{pid}?keep_content=1
     * Takes it off the page; the simulation itself stays. keep_content: the builder has already taken
     * it out of its copy of the page.
     */
    public function deletePlacement($pid): void
    {
        if (!$tid = $this->boot()) return;
        $p = $this->editablePlacement((int) $pid, $tid);
        if (!$p) {
            $this->notFound('Placement not found');
            return;
        }
        $db = $this->db();
        if ($this->query('keep_content') !== '1') {
            SimulationPlacements::editPage($db, (int) $p['page_id'], fn($html) => SimulationPlacements::remove($html, (int) $p['id']), $this->editor($tid));
        }
        $db->prepare("DELETE FROM enote_simulations WHERE id = ?")->execute([(int) $p['id']]);
        $this->success([], 'Taken off the page (the simulation itself is kept)');
    }

    // ---------------------------------------------------------------- choosing

    /**
     * GET /teacher/simulations/picker?q=&subject= - for "Insert Simulation" in the eNote builder:
     * the teacher's own (drafts flagged: they need publishing first) and the department's shared ones
     */
    public function picker(): void
    {
        if (!$tid = $this->boot()) return;
        if ($this->isAdmin()) {
            // an admin may place anyone's published simulation, and sees their own drafts
            $where = ["s.deleted_at IS NULL", "(s.admin_id = ? OR s.current_version_id IS NOT NULL OR ? = 0)"];
            $params = [$tid, 1];
        } else {
            $where = ["s.deleted_at IS NULL", "((s.teacher_id = ? AND " . $this->deptClause() . ") OR (s.visibility = 'department' AND s.department_id = ? AND s.current_version_id IS NOT NULL))"];
            $params = [$tid, (int) ($this->getActiveDepartmentId() ?? 0)];
        }
        if ($subjectId = (int) $this->query('subject_id', 0)) {
            $where[] = 'sj.id = ?';
            $params[] = $subjectId;
        }
        if ($q = trim((string) $this->query('q', ''))) {
            $where[] = 's.title LIKE ?';
            $params[] = '%' . $q . '%';
        }
        $stmt = $this->db()->prepare(self::LIST_SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY (s.' . $this->ownerCol() . ' <=> ' . (int) $tid . ') DESC, s.current_version_id IS NULL, s.updated_at DESC LIMIT 200');
        $stmt->execute($params);
        $this->success(['simulations' => array_map([$this, 'summary'], $stmt->fetchAll(PDO::FETCH_ASSOC))]);
    }

    /** GET /teacher/simulations/enotes - the eNotes this teacher may put a simulation in ("Add to eNote") */
    public function enotes(): void
    {
        if (!$tid = $this->boot()) return;
        $stmt = $this->db()->prepare(
            "SELECT et.id, et.title, et.status, et.total_pages, et.updated_at, s.name AS subject_name, CONCAT(tt.first_name, ' ', tt.last_name) AS owner_name,
                    COALESCE(et.class_group_name, CONCAT(c.name, IF(c.stream_name IS NULL OR c.stream_name = '', '', CONCAT(' ', c.stream_name)))) AS class_label,
                    (SELECT COUNT(*) FROM enote_pages p WHERE p.topic_id = et.id AND p.deleted_at IS NULL) AS pages
             FROM enote_topics et
             LEFT JOIN subjects s ON s.id = et.subject_id
             LEFT JOIN classes c ON c.id = et.class_id
             LEFT JOIN teachers tt ON tt.id = et.teacher_id
             WHERE et.deleted_at IS NULL AND " . $this->topicScope('et.', $tid) . "
             ORDER BY et.updated_at DESC LIMIT " . ($this->isAdmin() ? 3000 : 300)
        );
        $stmt->execute(['teacher_id' => $tid]);
        $rows = array_map(fn($r) => [
            'id' => (int) $r['id'],
            'title' => html_entity_decode((string) $r['title'], ENT_QUOTES, 'UTF-8'),
            'status' => $r['status'],
            'pages' => (int) $r['pages'],
            'subject_name' => $r['subject_name'],
            'class_label' => $r['class_label'],
            // (an admin chooses among every teacher's eNotes)
            'owner_name' => $this->isAdmin() ? trim((string) $r['owner_name']) : null,
            'updated_at' => $r['updated_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
        $this->success(['enotes' => $rows]);
    }

    /** GET /teacher/simulations/enotes/{topicId}/pages */
    public function enotePages($topicId): void
    {
        if (!$tid = $this->boot()) return;
        $db = $this->db();
        $stmt = $db->prepare("SELECT id, title FROM enote_topics et WHERE et.id = :id AND et.deleted_at IS NULL AND " . $this->topicScope('et.', $tid));
        $stmt->execute(['id' => (int) $topicId, 'teacher_id' => $tid]);
        if (!$stmt->fetch()) {
            $this->notFound('eNote not found');
            return;
        }
        $q = $db->prepare("SELECT id, order_number, title, content FROM enote_pages WHERE topic_id = ? AND deleted_at IS NULL ORDER BY order_number");
        $q->execute([(int) $topicId]);
        $pages = array_map(function ($p) {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string) $p['content'], ENT_QUOTES, 'UTF-8'))) ?? '');
            return [
                'id' => (int) $p['id'],
                'page_number' => (int) $p['order_number'],
                'title' => html_entity_decode((string) $p['title'], ENT_QUOTES, 'UTF-8'),
                'excerpt' => mb_substr($text, 0, 140),
                'simulations' => count(SimulationPlacements::idsIn((string) $p['content'])),
            ];
        }, $q->fetchAll(PDO::FETCH_ASSOC));
        $this->success(['pages' => $pages]);
    }

    /** GET /teacher/simulations/pages/{pageId} - what is placed on a page (the builder's Simulations panel) */
    public function pagePlacements($pageId): void
    {
        if (!$tid = $this->boot()) return;
        $db = $this->db();
        $stmt = $db->prepare(
            "SELECT ep.content FROM enote_pages ep JOIN enote_topics et ON et.id = ep.topic_id
             WHERE ep.id = :id AND ep.deleted_at IS NULL AND " . $this->topicScope('et.', $tid, true)
        );
        $stmt->execute(['id' => (int) $pageId, 'teacher_id' => $tid]);
        $content = $stmt->fetchColumn();
        if ($content === false) {
            $this->notFound('Page not found');
            return;
        }
        $ids = SimulationPlacements::idsIn((string) $content);
        $rows = [];
        foreach ($ids as $pid) {
            $r = $this->placementById($pid);
            if ($r) {
                $rows[] = $r;
            }
        }
        $this->success(['placements' => $rows]);
    }
}
