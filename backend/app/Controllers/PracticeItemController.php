<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Services\AiEngine;
use eSpace\App\Services\NotificationService;
use eSpace\App\Services\PracticeService;
use eSpace\App\Support\Tenant;

/**
 * "Made by us": questions and short explanations students write for their class level. A teacher of
 * the subject's department approves them (or sends them back with a note); a teacher's own go live
 * at once. Approved questions feed the Daily 5 and the class challenge.
 *
 * GET    /student/made-by-us              mine, the published ones, and the subjects I can write for
 * POST   /student/made-by-us              { kind, subject_id, title, body, options, correct_option }  (or with id: send again)
 * DELETE /student/made-by-us/{id}
 * GET    /teacher/made-by-us?status=
 * POST   /teacher/made-by-us              the same fields, and class_name
 * PUT    /teacher/made-by-us/{id}/review  { status: approved|returned, note }
 * DELETE /teacher/made-by-us/{id}
 */
class PracticeItemController extends Controller
{
    private const MAX_WAITING = 10;

    private function db()
    {
        return \eSpace\Config\Database::getInstance();
    }

    /**
     * What was typed, checked. Public and static so it can be tested on its own.
     * @return array{0: array, 1: ?string} the fields, and what is wrong with them
     */
    public static function clean(array $in): array
    {
        $line = fn ($v) => is_scalar($v) ? trim((string) preg_replace('/[ \t]+/u', ' ', (string) $v)) : '';
        $kind = ($in['kind'] ?? '') === 'explanation' ? 'explanation' : 'question';
        $f = ['kind' => $kind, 'title' => $line($in['title'] ?? ''), 'body' => $line($in['body'] ?? '') ?: null, 'options' => null, 'correct_option' => null];
        if (mb_strlen($f['title']) < 5) {
            return [$f, $kind === 'question' ? 'Write the question first.' : 'Give your explanation a title.'];
        }
        if (mb_strlen($f['title']) > 400) {
            return [$f, 'That is too long - keep it under 400 letters.'];
        }
        if (mb_strlen((string) $f['body']) > 1500) {
            return [$f, 'The explanation is too long - keep it under 1500 letters.'];
        }
        if ($kind === 'explanation') {
            return [$f, mb_strlen((string) $f['body']) < 30 ? 'Explain it in a few sentences.' : null];
        }
        $options = array_map($line, array_values(is_array($in['options'] ?? null) ? $in['options'] : []));
        $right = (int) ($in['correct_option'] ?? 0);
        $rightText = $options[$right - 1] ?? '';
        $options = array_values(array_filter($options, fn ($o) => $o !== ''));
        if (count($options) < 2 || count($options) > 5) {
            return [$f, 'Give at least two answers to choose from.'];
        }
        if (max(array_map('mb_strlen', $options)) > 200) {
            return [$f, 'Keep each answer under 200 letters.'];
        }
        if (count(array_unique(array_map('mb_strtolower', $options))) < count($options)) {
            return [$f, 'Two of the answers are the same.'];
        }
        if ($rightText === '') {
            return [$f, 'Mark which answer is right.'];
        }
        $f['options'] = json_encode($options, JSON_UNESCAPED_UNICODE);
        $f['correct_option'] = array_search($rightText, $options, true) + 1;
        return [$f, null];
    }

    private static function row(array $r, bool $answers = true): array
    {
        $out = [
            'id' => (int) $r['id'],
            'kind' => $r['kind'],
            'title' => $r['title'],
            'subject_id' => (int) $r['subject_id'],
            'subject' => $r['subject_name'],
            'class_name' => $r['class_name'],
            'author' => $r['author'],
            'by_teacher' => $r['author_role'] === 'teacher',
            'status' => $r['status'],
            'note' => $r['teacher_note'],
            'created_at' => $r['created_at'],
        ];
        // a published question is answered on the page: its answer and reason stay on the server until then
        if ($answers || $r['kind'] === 'explanation') {
            $out['body'] = $r['body'];
        }
        if ($answers) {
            $out['options'] = json_decode((string) $r['options'], true) ?: [];
            $out['correct_option'] = (int) $r['correct_option'];
        }
        return $out;
    }

    private function select(string $where, array $params, bool $answers = true, int $limit = 200): array
    {
        $stmt = $this->db()->prepare(
            "SELECT p.*, s.name AS subject_name, " . PracticeService::authorSql() . " AS author
             FROM practice_items p INNER JOIN subjects s ON s.id = p.subject_id
             WHERE p.deleted_at IS NULL AND $where ORDER BY COALESCE(p.reviewed_at, p.created_at) DESC, p.id DESC LIMIT $limit"
        );
        $stmt->execute($params);
        return array_map(fn ($r) => self::row($r, $answers), $stmt->fetchAll());
    }

    /** The student's subjects, each with the class level they take it in */
    private function studentSubjects(int $studentId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT DISTINCT s.id, s.name, c.name AS class_name FROM student_department_enrollments sde
             INNER JOIN classes c ON c.id = sde.class_id
             INNER JOIN subjects s ON s.department_id = sde.department_id AND s.deleted_at IS NULL
             WHERE sde.student_id = ? AND sde.status = 'active' AND sde.deleted_at IS NULL ORDER BY s.name"
        );
        $stmt->execute([$studentId]);
        return array_map(fn ($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'class_name' => $r['class_name']], $stmt->fetchAll());
    }

    public function mine(): void
    {
        $sid = (int) $this->getCurrentUserId();
        $published = $this->select("p.status = 'approved' AND NOT (p.author_role = 'student' AND p.author_id = ?) AND " . PracticeService::itemClause(), [$sid, $sid], false, 100);
        $cards = array_column(PracticeService::cards($this->db(), array_map(fn ($p) => 'p' . $p['id'], array_filter($published, fn ($p) => $p['kind'] === 'question'))), null, 'key');
        $this->success([
            'mine' => $this->select("p.author_role = 'student' AND p.author_id = ?", [$sid]),
            'published' => array_map(fn ($p) => $p + ['card' => $cards['p' . $p['id']] ?? null], $published),
            'subjects' => $this->studentSubjects($sid),
        ]);
    }

    public function store(): void
    {
        $sid = (int) $this->getCurrentUserId();
        $id = (int) $this->input('id', 0);
        [$f, $wrong] = self::clean(['kind' => $this->input('kind'), 'title' => $this->input('title'), 'body' => $this->input('body'), 'options' => $this->input('options'), 'correct_option' => $this->input('correct_option')]);
        $subject = array_values(array_filter($this->studentSubjects($sid), fn ($s) => $s['id'] === (int) $this->input('subject_id', 0)))[0] ?? null;
        if (!$subject || $wrong) {
            $this->error($wrong ?? 'Choose one of your subjects.', 422);
            return;
        }
        $db = $this->db();
        if ($id) {
            // sending one again after the teacher's note
            $stmt = $db->prepare(
                "UPDATE practice_items SET kind = ?, subject_id = ?, class_name = ?, title = ?, body = ?, options = ?, correct_option = ?, status = 'pending', reviewed_at = NULL, reviewed_by = NULL
                 WHERE id = ? AND author_role = 'student' AND author_id = ? AND status <> 'approved' AND deleted_at IS NULL"
            );
            $stmt->execute([$f['kind'], $subject['id'], $subject['class_name'], $f['title'], $f['body'], $f['options'], $f['correct_option'], $id, $sid]);
            if (!$stmt->rowCount()) {
                $this->notFound('That one can no longer be changed');
                return;
            }
            $this->success(['id' => $id]);
            return;
        }
        $stmt = $db->prepare("SELECT COUNT(*) FROM practice_items WHERE author_role = 'student' AND author_id = ? AND status = 'pending' AND deleted_at IS NULL");
        $stmt->execute([$sid]);
        if ((int) $stmt->fetchColumn() >= self::MAX_WAITING) {
            $this->error('You have ' . self::MAX_WAITING . ' waiting for a teacher. Wait for some to be checked first.', 429);
            return;
        }
        $this->success(['id' => $this->insert($f, 'student', $sid, $subject['id'], $subject['class_name'], 'pending')]);
    }

    private function insert(array $f, string $role, int $authorId, int $subjectId, string $className, string $status): int
    {
        $this->db()->prepare(
            "INSERT INTO practice_items (kind, author_role, author_id, subject_id, class_name, title, body, options, correct_option, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([$f['kind'], $role, $authorId, $subjectId, $className, $f['title'], $f['body'], $f['options'], $f['correct_option'], $status]);
        return (int) $this->db()->lastInsertId();
    }

    public function deleteMine($id): void
    {
        $stmt = $this->db()->prepare("UPDATE practice_items SET deleted_at = NOW() WHERE id = ? AND author_role = 'student' AND author_id = ? AND deleted_at IS NULL");
        $stmt->execute([(int) $id, (int) $this->getCurrentUserId()]);
        $stmt->rowCount() ? $this->success(['id' => (int) $id]) : $this->notFound('Not found');
    }

    // ---- Teachers: the subjects of their departments ------------------------------------------

    /** @return array{0: string, 1: array} SQL for the subjects this teacher checks */
    private function teacherScope(): array
    {
        $ids = array_map('intval', $this->teacherDepartmentIds()) ?: [0];
        return ['s.department_id IN (' . PracticeService::in($ids) . ')', $ids];
    }

    public function forTeacher(): void
    {
        [$scope, $params] = $this->teacherScope();
        $status = in_array($this->query('status'), ['pending', 'approved', 'returned'], true) ? $this->query('status') : 'pending';
        $db = $this->db();
        $stmt = $db->prepare("SELECT p.status, COUNT(*) AS n FROM practice_items p INNER JOIN subjects s ON s.id = p.subject_id WHERE p.deleted_at IS NULL AND $scope GROUP BY p.status");
        $stmt->execute($params);
        $counts = array_map('intval', array_column($stmt->fetchAll(), 'n', 'status')) + ['pending' => 0, 'approved' => 0, 'returned' => 0];
        $stmt = $db->prepare("SELECT s.id, s.name FROM subjects s WHERE s.deleted_at IS NULL AND $scope ORDER BY s.name");
        $stmt->execute($params);
        $subjects = $stmt->fetchAll();
        $this->success([
            'items' => $this->select("p.status = ? AND $scope", array_merge([$status], $params)),
            'counts' => $counts,
            'subjects' => array_map(fn ($s) => ['id' => (int) $s['id'], 'name' => $s['name']], $subjects),
            'levels' => $db->query("SELECT DISTINCT name FROM classes WHERE deleted_at IS NULL ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN),
        ]);
    }

    public function storeByTeacher(): void
    {
        [$scope, $params] = $this->teacherScope();
        [$f, $wrong] = self::clean(['kind' => $this->input('kind'), 'title' => $this->input('title'), 'body' => $this->input('body'), 'options' => $this->input('options'), 'correct_option' => $this->input('correct_option')]);
        $db = $this->db();
        $stmt = $db->prepare("SELECT s.id FROM subjects s WHERE s.id = ? AND s.deleted_at IS NULL AND $scope");
        $stmt->execute(array_merge([(int) $this->input('subject_id', 0)], $params));
        $subjectId = (int) $stmt->fetchColumn();
        $stmt = $db->prepare("SELECT name FROM classes WHERE name = ? AND deleted_at IS NULL LIMIT 1");
        $stmt->execute([is_scalar($c = $this->input('class_name', '')) ? (string) $c : '']);
        $level = (string) $stmt->fetchColumn();
        if ($wrong || !$subjectId || $level === '') {
            $this->error($wrong ?? ($subjectId ? 'Choose the class.' : 'Choose one of your subjects.'), 422);
            return;
        }
        $id = $this->insert($f, 'teacher', (int) $this->getCurrentUserId(), $subjectId, $level, 'approved');
        $this->teachAi($id);
        $this->success(['id' => $id]);
    }

    public function review($id): void
    {
        [$scope, $params] = $this->teacherScope();
        $status = $this->input('status');
        $note = mb_substr(trim((string) (is_scalar($n = $this->input('note', '')) ? $n : '')), 0, 300);
        if (!in_array($status, ['approved', 'returned'], true) || ($status === 'returned' && $note === '')) {
            $this->error('Say what the student should change.', 422);
            return;
        }
        $db = $this->db();
        $stmt = $db->prepare("SELECT p.* FROM practice_items p INNER JOIN subjects s ON s.id = p.subject_id WHERE p.id = ? AND p.deleted_at IS NULL AND $scope");
        $stmt->execute(array_merge([(int) $id], $params));
        $item = $stmt->fetch();
        if (!$item) {
            $this->notFound('Not found');
            return;
        }
        $upd = $db->prepare("UPDATE practice_items SET status = ?, teacher_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'");
        $upd->execute([$status, $note ?: null, (int) $this->getCurrentUserId(), (int) $id]);
        if ($upd->rowCount() && $item['author_role'] === 'student') {
            $what = $item['kind'] === 'question' ? 'question' : 'explanation';
            (new NotificationService())->notify(
                (int) $item['author_id'],
                'student',
                'made_by_us',
                $status === 'approved' ? "Your {$what} is published" : "Your {$what} needs a change",
                $status === 'approved' ? 'Your classmates can now learn from it, with your name on it. Well done!' : $note
            );
        }
        if ($status === 'approved') {
            $this->teachAi((int) $id);
        }
        $this->success(['status' => $status]);
    }

    /** An approved question goes to the school's own AI as something to learn from (never who wrote it) */
    private function teachAi(int $id): void
    {
        if (!empty($_SESSION['demo']) || !AiEngine::isConfigured()) {
            return;
        }
        $stmt = $this->db()->prepare("SELECT p.kind, p.title, p.body, p.options, p.correct_option, p.class_name, s.name AS subject FROM practice_items p INNER JOIN subjects s ON s.id = p.subject_id WHERE p.id = ? AND p.status = 'approved'");
        $stmt->execute([$id]);
        $r = $stmt->fetch();
        if (!$r) {
            return;
        }
        $right = (json_decode((string) $r['options'], true) ?: [])[(int) $r['correct_option'] - 1] ?? '';
        $question = $r['kind'] === 'question' ? $r['title'] : "Explain: {$r['title']}";
        AiEngine::teach(Tenant::sessionCode() ?? Tenant::homeCode(), $id, "{$r['subject']} {$r['class_name']}", $question, trim(($right !== '' ? rtrim($right, '.') . '. ' : '') . $r['body']));
    }

    public function deleteByTeacher($id): void
    {
        [$scope, $params] = $this->teacherScope();
        $stmt = $this->db()->prepare("UPDATE practice_items p INNER JOIN subjects s ON s.id = p.subject_id SET p.deleted_at = NOW() WHERE p.id = ? AND p.deleted_at IS NULL AND $scope");
        $stmt->execute(array_merge([(int) $id], $params));
        $stmt->rowCount() ? $this->success(['id' => (int) $id]) : $this->notFound('Not found');
    }
}
