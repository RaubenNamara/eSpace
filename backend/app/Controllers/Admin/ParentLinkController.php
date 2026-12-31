<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Admin;

use eSpace\App\Controllers\Controller;
use eSpace\App\Services\ParentDigestService;
use eSpace\App\Services\ParentImport;
use eSpace\App\Support\ParentContact;
use eSpace\App\Support\Tenant;

/**
 * Parent links (super admin only - parents' numbers, and who hears from the school, are theirs to look
 * after): a parent or guardian gets a private, read-only link to their child's
 * weekly update - no account, no password - and, with an email address, the same update by email
 * every week. A link can be turned off at any time (revoked), which stops both.
 *
 * GET    /admin/parent-links?q=              the links, newest first
 * GET    /admin/parent-links/students?q=     students to add a link for
 * POST   /admin/parent-links                 { student_id, guardian_name, relationship?, guardian_email?, guardian_phone?, send_digest }
 * PUT    /admin/parent-links/{id}            the same fields
 * DELETE /admin/parent-links/{id}            revoke
 * POST   /admin/parent-links/import          { rows, confirm } - the school's Excel list
 * POST   /admin/parent-links/whatsapp        { ids, state, kind } - a message was opened in WhatsApp, or the number isn't on it
 * POST   /admin/parent-links/send            { site_url, kind, after } - emails now (weekly: each link at most once a day)
 */
class ParentLinkController extends Controller
{
    private function getDb()
    {
        return \eSpace\Config\Database::getInstance();
    }

    private function superAdmin(): bool
    {
        if ($this->getCurrentUserRole() === 'super_admin') {
            return true;
        }
        $this->forbidden('Only a super admin can look after parents');
        return false;
    }

    private function row(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'student_id' => (int) $r['student_id'],
            'student_name' => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')),
            'admission_number' => $r['admission_number'] ?? null,
            'class_label' => ($r['class_name'] ?? null) ? $r['class_name'] . ($r['stream_name'] ? '-' . $r['stream_name'] : '') : null,
            'token' => $r['token'],
            'guardian_name' => $r['guardian_name'],
            'relationship' => $r['relationship'],
            'guardian_email' => $r['guardian_email'],
            'guardian_phone' => $r['guardian_phone'],
            'send_digest' => (bool) $r['send_digest'],
            'created_at' => $r['created_at'],
            'revoked_at' => $r['revoked_at'],
            'last_viewed_at' => $r['last_viewed_at'],
            'last_digest_at' => $r['last_digest_at'],
            'whatsapp_number' => ParentContact::whatsapp($r['guardian_phone']),
            'not_on_whatsapp' => (bool) ($r['not_on_whatsapp'] ?? false),
            'last_whatsapp_at' => $r['last_whatsapp_at'] ?? null,
            // this week's update already went out, by either way
            'week_sent' => max((string) ($r['last_whatsapp_at'] ?? ''), (string) $r['last_digest_at']) > date('Y-m-d H:i:s', time() - 6 * 86400),
            'report_term_id' => isset($r['report_term_id']) ? (int) $r['report_term_id'] : null,
            'report_sent_at' => $r['report_sent_at'] ?? null,
        ];
    }

    public function index(): void
    {
        if (!$this->superAdmin()) {
            return;
        }
        $q = trim((string) $this->query('q', ''));
        $sql = "SELECT pl.*, st.first_name, st.last_name, st.admission_number, c.name AS class_name, c.stream_name
                FROM parent_links pl
                INNER JOIN students st ON st.id = pl.student_id
                LEFT JOIN classes c ON c.id = st.class_id
                WHERE 1 = 1";
        $params = [];
        if ($q !== '') {
            $sql .= " AND (CONCAT(st.first_name, ' ', st.last_name) LIKE ? OR st.admission_number LIKE ? OR pl.guardian_name LIKE ? OR pl.guardian_email LIKE ?)";
            $like = '%' . $q . '%';
            $params = [$like, $like, $like, $like];
        }
        $sql .= " ORDER BY pl.revoked_at IS NOT NULL, pl.created_at DESC LIMIT 10000";
        $db = $this->getDb();
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $this->success([
            'links' => array_map(fn($r) => $this->row($r), $stmt->fetchAll()),
            'school_name' => $db->query('SELECT school_name FROM school_settings ORDER BY id LIMIT 1')->fetchColumn() ?: null,
            // the school a parent's link must name (null at the home school)
            'school_code' => Tenant::sessionCode() === Tenant::homeCode() ? null : Tenant::sessionCode(),
            'report' => ParentDigestService::reportTerm($db),
        ]);
    }

    public function students(): void
    {
        if (!$this->superAdmin()) {
            return;
        }
        $q = trim((string) $this->query('q', ''));
        if (mb_strlen($q) < 2) {
            $this->success(['students' => []]);
            return;
        }
        $like = '%' . $q . '%';
        $stmt = $this->getDb()->prepare(
            "SELECT st.id, st.first_name, st.last_name, st.admission_number, c.name AS class_name, c.stream_name
             FROM students st LEFT JOIN classes c ON c.id = st.class_id
             WHERE st.deleted_at IS NULL AND (CONCAT(st.first_name, ' ', st.last_name) LIKE ? OR st.admission_number LIKE ? OR st.username LIKE ?)
             ORDER BY st.first_name, st.last_name LIMIT 12"
        );
        $stmt->execute([$like, $like, $like]);
        $this->success(['students' => array_map(fn($r) => [
            'id' => (int) $r['id'],
            'name' => trim($r['first_name'] . ' ' . $r['last_name']),
            'admission_number' => $r['admission_number'],
            'class_label' => $r['class_name'] ? $r['class_name'] . ($r['stream_name'] ? '-' . $r['stream_name'] : '') : null,
        ], $stmt->fetchAll())]);
    }

    /** @return array{0: ?array, 1: array} clean fields, errors */
    private function fields(): array
    {
        $clean = fn(string $k, int $max) => mb_substr(trim(strip_tags((string) $this->input($k, ''))), 0, $max);
        $f = [
            'guardian_name' => $clean('guardian_name', 120),
            'relationship' => $clean('relationship', 40) ?: null,
            'guardian_email' => $clean('guardian_email', 150) ?: null,
            'guardian_phone' => $clean('guardian_phone', 40) ?: null,
            'send_digest' => $this->input('send_digest', true) ? 1 : 0,
        ];
        $errors = [];
        if ($f['guardian_name'] === '') {
            $errors['guardian_name'] = 'Give the parent or guardian\'s name';
        }
        if ($f['guardian_email'] !== null && !filter_var($f['guardian_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['guardian_email'] = 'That email address doesn\'t look right';
        }
        if ($f['guardian_phone'] !== null && ParentContact::whatsapp($f['guardian_phone']) === null) {
            $errors['guardian_phone'] = 'That phone number doesn\'t look right';
        }
        return [$f, $errors];
    }

    private function one(int $id): ?array
    {
        $stmt = $this->getDb()->prepare(
            "SELECT pl.*, st.first_name, st.last_name, st.admission_number, c.name AS class_name, c.stream_name
             FROM parent_links pl INNER JOIN students st ON st.id = pl.student_id LEFT JOIN classes c ON c.id = st.class_id
             WHERE pl.id = ?"
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function store(): void
    {
        if (!$this->superAdmin()) {
            return;
        }
        $db = $this->getDb();
        $studentId = (int) $this->input('student_id', 0);
        $stmt = $db->prepare("SELECT id FROM students WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$studentId]);
        [$f, $errors] = $this->fields();
        if (!$stmt->fetchColumn()) {
            $errors['student_id'] = 'Choose the student';
        }
        if ($errors) {
            $this->validationError($errors);
            return;
        }
        $db->prepare(
            "INSERT INTO parent_links (student_id, token, guardian_name, relationship, guardian_email, guardian_phone, send_digest, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([$studentId, ParentDigestService::newToken(), $f['guardian_name'], $f['relationship'], $f['guardian_email'], $f['guardian_phone'], $f['send_digest'], $this->getCurrentUserId()]);
        $this->success(['link' => $this->row($this->one((int) $db->lastInsertId()))], 'Parent link created');
    }

    public function update(): void
    {
        if (!$this->superAdmin()) {
            return;
        }
        $id = (int) $this->routeParam('id');
        if (!$this->one($id)) {
            $this->notFound('Link not found');
            return;
        }
        [$f, $errors] = $this->fields();
        if ($errors) {
            $this->validationError($errors);
            return;
        }
        $this->getDb()->prepare(
            "UPDATE parent_links SET not_on_whatsapp = IF(COALESCE(guardian_phone, '') <> ?, 0, not_on_whatsapp),
                guardian_name = ?, relationship = ?, guardian_email = ?, guardian_phone = ?, send_digest = ? WHERE id = ?"
        )->execute([(string) $f['guardian_phone'], $f['guardian_name'], $f['relationship'], $f['guardian_email'], $f['guardian_phone'], $f['send_digest'], $id]);
        $this->success(['link' => $this->row($this->one($id))], 'Saved');
    }

    public function destroy(): void
    {
        if (!$this->superAdmin()) {
            return;
        }
        $id = (int) $this->routeParam('id');
        $this->getDb()->prepare("UPDATE parent_links SET revoked_at = NOW() WHERE id = ? AND revoked_at IS NULL")->execute([$id]);
        $this->success([], 'Link turned off');
    }

    /** The school's list of parents from Excel: { rows, confirm }. Without confirm, only what would happen. */
    public function import(): void
    {
        if (!$this->superAdmin()) {
            return;
        }
        $rows = $this->input('rows', []);
        if (!is_array($rows) || !$rows) {
            $this->error('There are no rows to import', 422);
            return;
        }
        if (count($rows) > ParentImport::MAX_ROWS) {
            $this->error('That list is too long. Import at most ' . number_format(ParentImport::MAX_ROWS) . ' rows at a time.', 422);
            return;
        }
        $db = $this->getDb();
        $plan = ParentImport::planFor($db, array_values($rows));
        $counts = array_count_values(array_column($plan, 'status')) + ['new' => 0, 'update' => 0, 'same' => 0, 'error' => 0];
        if ($this->input('confirm', false) === true) {
            $done = ParentImport::apply($db, $plan, $this->getCurrentUserId());
            $this->success(['counts' => $counts, 'done' => $done], 'Parents imported');
            return;
        }
        $this->success(['counts' => $counts, 'rows' => $plan]);
    }

    /**
     * What happened with a parent's WhatsApp message: { ids, state, kind: week|report, term_id? }.
     * WhatsApp itself is opened by the browser, so this only keeps the record.
     */
    public function whatsapp(): void
    {
        if (!$this->superAdmin()) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $this->input('ids', [])), fn ($i) => $i > 0)));
        $state = (string) $this->input('state', '');
        $report = $this->input('kind', 'week') === 'report';
        $termId = (int) $this->input('term_id', 0);
        if (!$ids || count($ids) > 50 || !in_array($state, ['sent', 'undo', 'not_on_whatsapp', 'on_whatsapp'], true) || ($report && $termId <= 0)) {
            $this->error('That could not be saved', 422);
            return;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        [$set, $params] = match (true) {
            $state === 'on_whatsapp' => ['not_on_whatsapp = 0', []],
            $report && $state === 'sent' => ['report_term_id = ?, report_sent_at = NOW()', [$termId]],
            !$report && $state === 'sent' => ['last_whatsapp_at = NOW()', []],
            $report => ['report_term_id = NULL, report_sent_at = NULL', []],
            default => ['last_whatsapp_at = NULL', []],
        };
        if ($state === 'not_on_whatsapp') {
            $set .= ', not_on_whatsapp = 1';
        }
        $this->getDb()->prepare("UPDATE parent_links SET $set WHERE id IN ($in) AND revoked_at IS NULL")->execute([...$params, ...$ids]);
        $this->success([], 'Saved');
    }

    /**
     * Emails now: { site_url, kind: week|report, term_id?, after? }. A batch at a time, so a big
     * school never runs out of time: the page asks again with `after` until `next` is null.
     */
    public function send(): void
    {
        if (!$this->superAdmin()) {
            return;
        }
        $siteUrl = (string) $this->input('site_url', '');
        if (!filter_var($siteUrl, FILTER_VALIDATE_URL)) {
            $this->error('Missing site address', 422);
            return;
        }
        $db = $this->getDb();
        $after = max(0, (int) $this->input('after', 0));
        if ($this->input('kind', 'week') === 'report') {
            $term = ParentDigestService::reportTerm($db);
            if (!$term || $term['id'] !== (int) $this->input('term_id', 0)) {
                $this->error('Those report cards are not ready for parents', 422);
                return;
            }
            $result = ParentDigestService::sendReportsDue($db, $term, $siteUrl, $after, self::BATCH);
        } else {
            $result = self::sendDue($db, $siteUrl, false, $after, self::BATCH);
        }
        $this->success($result, $result['sent'] . ' sent');
    }

    private const BATCH = 25;

    /**
     * Email every active link with an address that hasn't had one in the last 6 days (or today,
     * when it is the super admin's "send now")
     *
     * @return array{sent: int, failed: int, next: ?int} next: carry on after this link id
     */
    public static function sendDue($db, string $siteUrl, bool $weekly = true, int $after = 0, ?int $limit = null): array
    {
        $gap = $weekly ? 'INTERVAL 6 DAY' : 'INTERVAL 20 HOUR';
        $stmt = $db->prepare(
            "SELECT pl.* FROM parent_links pl INNER JOIN students st ON st.id = pl.student_id AND st.deleted_at IS NULL
             WHERE pl.revoked_at IS NULL AND pl.send_digest = 1 AND pl.guardian_email IS NOT NULL AND pl.guardian_email <> ''
               AND (pl.last_digest_at IS NULL OR pl.last_digest_at < DATE_SUB(NOW(), $gap)) AND pl.id > ?
             ORDER BY pl.id" . ($limit ? " LIMIT $limit" : '')
        );
        $stmt->execute([$after]);
        return ParentDigestService::sendEach($stmt->fetchAll(), $limit, fn (array $link) => ParentDigestService::send($db, $link, $siteUrl));
    }
}
