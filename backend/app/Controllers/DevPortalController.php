<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Services\SchoolProvisioner;
use eSpace\App\Support\IndependentStudentAccess;
use eSpace\App\Support\Maintenance;
use eSpace\App\Support\Tenant;
use eSpace\App\Utils\MimeType;

/**
 * The developer portal (tusome.ug/devportal) - for the Tusome team only, never a school.
 *
 * Its logins are the platform database's platform_admins (made with
 * backend/scripts/create_dev_admin.php), kept in the session apart from any school sign-in. From
 * here the team enrols schools (each gets its own database), pauses and resumes them, and turns
 * independent learners' requests into logins once they have paid. Every change is written to
 * platform_audit.
 */
class DevPortalController extends Controller
{
    private const DEFAULT_LOGIN_SLIDES = [
        '/images/login-school.jpg',
        '/images/login-students.webp',
        '/images/stmark-campus.webp',
    ];
    private const LOGIN_SLIDE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    private const MAX_LOGIN_SLIDE_SIZE = 8 * 1024 * 1024;
    private const MAX_LOGIN_SLIDES = 10;

    private ?\PDO $platform;

    public function __construct()
    {
        parent::__construct();
        $this->platform = Tenant::platform();
    }

    private function adminId(): ?int
    {
        return isset($_SESSION['dev_admin_id']) ? (int) $_SESSION['dev_admin_id'] : null;
    }

    /** Stops the request unless a team member is signed in to the portal */
    private function guard(): bool
    {
        if (!$this->platform) {
            $this->error('The platform database is not set up yet (database/platform/001_platform.sql).', 503);
            return false;
        }
        $admin = $this->signedInAdmin();
        if (!$admin) {
            $this->unauthorized();
            return false;
        }
        return true;
    }

    /** The signed-in team member (active), or null - signing the session out when there is none */
    private function signedInAdmin(): ?array
    {
        $id = $this->adminId();
        if ($id && $this->platform) {
            $stmt = $this->platform->prepare('SELECT id, name, email FROM platform_admins WHERE id = ? AND is_active = 1');
            $stmt->execute([$id]);
            if ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                return $row;
            }
        }
        unset($_SESSION['dev_admin_id']);
        return null;
    }

    private function audit(string $action, ?string $target = null, ?string $details = null): void
    {
        $this->platform?->prepare('INSERT INTO platform_audit (admin_id, action, target, details) VALUES (?, ?, ?, ?)')
            ->execute([$this->adminId(), $action, $target, $details !== null ? mb_substr($details, 0, 1000) : null]);
    }

    /** POST /api/devportal/login   { email, password } */
    public function login(): void
    {
        if (!$this->platform) {
            $this->error('The platform database is not set up yet.', 503);
            return;
        }
        $email = strtolower(trim((string) $this->input('email', '')));
        $wait = \eSpace\App\Support\LoginThrottle::waitFor('dev', $email);
        if ($wait > 0) {
            $this->error(\eSpace\App\Support\LoginThrottle::message($wait), 429);
            return;
        }
        $stmt = $this->platform->prepare('SELECT id, name, email, password FROM platform_admins WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $admin = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$admin || !password_verify((string) $this->input('password', ''), $admin['password'])) {
            \eSpace\App\Support\LoginThrottle::failed('dev', $email);
            $this->error('Wrong email or password', 401);
            return;
        }
        \eSpace\App\Support\LoginThrottle::succeeded('dev', $email);
        session_regenerate_id(true);
        $_SESSION['dev_admin_id'] = (int) $admin['id'];
        $this->platform->prepare('UPDATE platform_admins SET last_login_at = NOW() WHERE id = ?')->execute([$admin['id']]);
        $this->audit('login');
        $this->success(['admin' => $this->adminOut($admin)]);
    }

    private function adminOut(array $admin): array
    {
        return ['id' => (int) $admin['id'], 'name' => $admin['name'], 'email' => $admin['email']];
    }

    /**
     * GET /api/devportal/tusome-ai[?theme=dark|light] - opens Tusome AI's AI Dashboard (library,
     * training, models) for the signed-in team member, in the portal's frame. The pass says school
     * "devportal" and role "dev_admin", which no school sign-in can give, so only the team gets the
     * dashboard. Off (404) unless TUSOME_AI_SSO_SECRET and TUSOME_AI_URL are set, as for schools.
     */
    public function tusomeAi(): void
    {
        $secret = (string) \eSpace\Config\Config::get('TUSOME_AI_SSO_SECRET', '');
        $target = rtrim((string) \eSpace\Config\Config::get('TUSOME_AI_URL', ''), '/');
        if (strlen($secret) < 32 || $target === '') {
            $this->notFound('Not found');
            return;
        }
        header('Cache-Control: no-store');
        $params = ['embed' => '1', 'to' => 'dashboard'];
        if (in_array($this->query('theme', ''), ['dark', 'light'], true)) {
            $params['theme'] = $this->query('theme', '');
        }
        $landing = $target . '/sso?' . http_build_query($params);
        $admin = $this->platform ? $this->signedInAdmin() : null;
        if (!$admin) {
            header('Location: ' . $landing . '#error=signin', true, 302);
            exit;
        }
        \eSpace\App\Controllers\Integrations\TusomeAiController::sendWithPass(
            $landing, $secret, 'devportal', 'dev_admin', (int) $admin['id'], (string) ($admin['name'] ?: $admin['email'])
        );
    }

    /** GET /api/devportal/me */
    public function me(): void
    {
        $admin = $this->platform ? $this->signedInAdmin() : null;
        if (!$admin) {
            $this->unauthorized();
            return;
        }
        $this->success(['admin' => $this->adminOut($admin)]);
    }

    /**
     * GET /api/maintenance - public: whether Tusome is suspended for an update (Support\Maintenance).
     * The app asks this on start and while its "being updated" screen is up, to reopen by itself.
     */
    public function publicMaintenance(): void
    {
        $this->success(['maintenance' => Maintenance::publicState(Maintenance::current())]);
    }

    /** GET /api/devportal/maintenance - the switch's state, with who switched it on */
    public function maintenance(): void
    {
        if (!$this->guard()) {
            return;
        }
        $state = Maintenance::current();
        $this->success(['maintenance' => Maintenance::publicState($state) + ['started_by' => $state['started_by'] ?? null]]);
    }

    /**
     * POST /api/devportal/maintenance   { on: bool, message?: string, until?: ISO time }
     * Suspends every school and learner while the team updates the system, or opens Tusome again.
     */
    public function setMaintenance(): void
    {
        if (!$this->guard()) {
            return;
        }
        $admin = $this->signedInAdmin();
        $on = filter_var($this->input('on', false), FILTER_VALIDATE_BOOLEAN);
        try {
            if ($on) {
                $message = (string) $this->input('message', '');
                $until = trim((string) $this->input('until', ''));
                $untilTs = $until !== '' ? strtotime($until) : false;
                if ($until !== '' && ($untilTs === false || $untilTs <= time())) {
                    $this->error('The time you expect to be back must be in the future.', 422, ['until' => 'Must be in the future']);
                    return;
                }
                $state = Maintenance::start($message, $untilTs ? gmdate('c', $untilTs) : null, $admin['name'] ?? null);
                $this->audit('suspend_system', null, trim(($state['message'] ?: 'No message') . ($state['until'] ? ' · back by ' . $state['until'] : '')));
                $this->success(['maintenance' => Maintenance::publicState($state) + ['started_by' => $state['started_by']]], 'Tusome is suspended. Only the team can use it until you open it again.');
            } else {
                $was = Maintenance::current();
                Maintenance::stop();
                if ($was !== null) {
                    $this->audit('resume_system', null, $was['started_at'] ? 'Suspended since ' . $was['started_at'] : null);
                }
                $this->success(['maintenance' => Maintenance::publicState(null) + ['started_by' => null]], 'Tusome is open again.');
            }
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage(), 500);
        }
    }

    /** POST /api/devportal/logout - ends the portal sign-in only (a school sign-in in the same browser stays) */
    public function logout(): void
    {
        unset($_SESSION['dev_admin_id']);
        $this->success([], 'Signed out');
    }

    /** GET /api/devportal/schools - every school, with its learners, teachers and last sign-in */
    public function schools(): void
    {
        if (!$this->guard()) {
            return;
        }
        $rows = $this->platform->query(
            'SELECT id, code, name, kind, db_name, status, is_master, contact_name, contact_email, contact_phone, notes, created_at FROM schools ORDER BY is_master DESC, name'
        )->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as &$s) {
            try {
                $db = Tenant::connect($s['db_name']);
                $s['students'] = (int) $db->query('SELECT COUNT(*) FROM students WHERE deleted_at IS NULL')->fetchColumn();
                $s['teachers'] = (int) $db->query("SELECT COUNT(*) FROM teachers WHERE deleted_at IS NULL AND (employee_number IS NULL OR employee_number <> 'TUSOME-LIBRARY')")->fetchColumn();
                $s['last_login'] = $db->query('SELECT MAX(logged_in_at) FROM login_logs')->fetchColumn() ?: null;
                // shared content copied in so far (ContentLibrary), by kind
                try {
                    $s['content'] = $db->query('SELECT source_table, COUNT(DISTINCT source_id) FROM content_copies GROUP BY source_table')->fetchAll(\PDO::FETCH_KEY_PAIR);
                } catch (\PDOException $e) {
                    $s['content'] = null;
                }
                $s['reachable'] = true;
            } catch (\Throwable $e) {
                $s['students'] = $s['teachers'] = null;
                $s['last_login'] = null;
                $s['reachable'] = false;
            }
            $s['database'] = $s['db_name'] ?: '(home database)';
            unset($s['db_name']);
        }
        unset($s);
        $this->success(['schools' => $rows, 'home_code' => Tenant::homeCode()]);
    }

    /**
     * Enrol a school - its own database with every table, the starting settings and its first
     * administrator, whose password is shown once.
     * POST /api/devportal/schools   { code, name, kind, db_name?, admin_username, admin_email, contact_* , notes }
     */
    public function createSchool(): void
    {
        if (!$this->guard()) {
            return;
        }
        $clean = fn(string $k, int $max) => mb_substr(trim(strip_tags((string) $this->input($k, ''))), 0, $max);
        $code = strtolower($clean('code', 40));
        $name = $clean('name', 150);
        $kind = $this->input('kind') === 'independent' ? 'independent' : 'school';
        $dbName = $clean('db_name', 64) ?: 'tusome_' . str_replace('-', '_', $code);
        $adminUsername = $clean('admin_username', 50);
        $adminEmail = strtolower($clean('admin_email', 100));

        $errors = [];
        // the code is what follows the @ in every login at the school ("amos@kings")
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,38}$/', $code)) $errors['code'] = '2-40 lowercase letters, digits or dashes - it goes after the @ in every login';
        elseif ($code === Tenant::homeCode() || Tenant::find($code)) $errors['code'] = 'That code is taken';
        if ($name === '') $errors['name'] = 'Give the school\'s name';
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName)) $errors['db_name'] = 'Letters, digits and _ only';
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $adminUsername)) $errors['admin_username'] = '3-50 letters, digits, dots, dashes';
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) $errors['admin_email'] = 'A valid email';
        $taken = $this->platform->prepare('SELECT code FROM schools WHERE db_name = ?');
        $taken->execute([$dbName]);
        if ($dbName === \eSpace\Config\Config::get('DB_NAME') || $taken->fetch()) $errors['db_name'] = 'That database already belongs to a school';
        if ($errors) {
            $this->validationError($errors);
            return;
        }

        if ($problem = SchoolProvisioner::ensureDatabase($dbName)) {
            $this->error($problem, 422);
            return;
        }
        try {
            $home = Tenant::connect(null);
            $target = Tenant::connect($dbName);
            if ((int) $target->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'students'")->fetchColumn() > 0
                && (int) $target->query('SELECT COUNT(*) FROM students')->fetchColumn() > 0) {
                $this->error('That database already has students in it - use an empty database.', 422);
                return;
            }
            $tables = SchoolProvisioner::copySchema($home, $target);
            SchoolProvisioner::seed($home, $target, $name);
            $password = SchoolProvisioner::createAdmin($target, $adminUsername, $adminEmail);
        } catch (\Throwable $e) {
            error_log('Enrol school failed: ' . $e->getMessage());
            $this->error('Setting up the database failed: ' . $e->getMessage(), 500);
            return;
        }

        $this->platform->prepare(
            'INSERT INTO schools (code, name, kind, db_name, status, contact_name, contact_email, contact_phone, notes) VALUES (?, ?, ?, ?, \'active\', ?, ?, ?, ?)'
        )->execute([$code, $name, $kind, $dbName, $clean('contact_name', 120) ?: null, $clean('contact_email', 150) ?: null, $clean('contact_phone', 40) ?: null, $clean('notes', 1000) ?: null]);
        $newId = (int) $this->platform->lastInsertId();
        Tenant::forgetSchool($code);
        $this->audit('enrol_school', $code, "{$name} · database {$dbName} · {$tables} tables · admin {$adminUsername}");

        // Its tables are the home school's, so it has had the same database updates: the home
        // school's record of them, or - before that record exists - every update so far
        $updater = new \eSpace\App\Services\SchemaUpdater($this->platform);
        $homeId = (int) ($this->platform->query("SELECT id FROM schools WHERE code = " . $this->platform->quote(Tenant::homeCode()))->fetchColumn() ?: 0);
        if ($homeId && $updater->recorded($homeId)) {
            $updater->inherit($newId, $homeId);
        } else {
            $updater->baseline($newId, \eSpace\App\Services\SchemaUpdater::files());
        }

        // the shared content, straight away when asked
        $content = null;
        $contentError = null;
        if ($this->input('copy_content')) {
            try {
                $content = $this->copyContentInto($target, (string) $this->input('streams', 'A'));
                $this->audit('copy_content', $code, $this->describe($content));
            } catch (\Throwable $e) {
                error_log('Copy content failed: ' . $e->getMessage());
                $contentError = 'The school is enrolled, but copying the content failed: ' . $e->getMessage() . ' - try Copy content again.';
            }
        }

        $this->success([
            'code' => $code,
            // what the administrator types to log in: their username @ the school's code
            'admin' => ['login' => Tenant::loginFor($adminUsername, $code), 'password' => $password],
            'tables' => $tables,
            'content' => $content,
            'content_error' => $contentError,
        ], "{$name} is ready");
    }

    /**
     * Copy the master school's shared content into a school - the first time, or again to add
     * what is new at the master (nothing is copied twice). See ContentLibrary.
     * POST /api/devportal/schools/{id}/content   { streams: "A, B, C" }
     */
    public function copyContent($id): void
    {
        if (!$this->guard()) {
            return;
        }
        $stmt = $this->platform->prepare('SELECT * FROM schools WHERE id = ?');
        $stmt->execute([(int) $id]);
        $school = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$school) {
            $this->notFound('School not found');
            return;
        }
        if ((int) $school['is_master'] === 1 || $school['code'] === Tenant::homeCode()) {
            $this->error('This is the master school - its content is the one others copy.', 422);
            return;
        }
        try {
            $added = $this->copyContentInto(Tenant::connect($school['db_name']), (string) $this->input('streams', 'A'));
        } catch (\Throwable $e) {
            error_log('Copy content failed: ' . $e->getMessage());
            $this->error('Copying failed - nothing was changed: ' . $e->getMessage(), 500);
            return;
        }
        $this->audit('copy_content', $school['code'], $this->describe($added));
        $this->success(['added' => $added], $added ? 'Content copied' : 'Nothing new to copy');
    }

    private function copyContentInto(\PDO $target, string $streams): array
    {
        $master = $this->platform->query('SELECT db_name FROM schools WHERE is_master = 1 ORDER BY id LIMIT 1')->fetchColumn();
        $library = new \eSpace\App\Services\ContentLibrary(Tenant::connect($master ?: null), $target);
        return $library->copy(preg_split('/[\s,]+/', $streams) ?: ['A']);
    }

    private function describe(array $added): string
    {
        return $added ? implode(', ', array_map(fn($k, $n) => "{$n} {$k}", array_keys($added), $added)) : 'nothing new';
    }

    /** PUT /api/devportal/schools/{id}   { status?, name?, contact_*?, notes? } */
    public function updateSchool($id): void
    {
        if (!$this->guard()) {
            return;
        }
        $stmt = $this->platform->prepare('SELECT * FROM schools WHERE id = ?');
        $stmt->execute([(int) $id]);
        $school = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$school) {
            $this->notFound('School not found');
            return;
        }
        $fields = [];
        $params = [];
        $status = $this->input('status');
        if ($status !== null) {
            if (!in_array($status, ['active', 'suspended'], true)) {
                $this->validationError(['status' => 'Unknown status']);
                return;
            }
            if ($status === 'suspended' && ($school['code'] === Tenant::homeCode() || (int) $school['is_master'] === 1)) {
                $this->error('The home school can\'t be paused here.', 422);
                return;
            }
            $fields[] = 'status = ?';
            $params[] = $status;
        }
        foreach (['name' => 150, 'contact_name' => 120, 'contact_email' => 150, 'contact_phone' => 40, 'notes' => 1000] as $k => $max) {
            $v = $this->input($k);
            if ($v !== null) {
                $fields[] = "{$k} = ?";
                $params[] = mb_substr(trim(strip_tags((string) $v)), 0, $max) ?: null;
            }
        }
        if ($fields) {
            $params[] = (int) $id;
            $this->platform->prepare('UPDATE schools SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);
            // a paused school is signed out on its very next request, not up to 30 seconds later
            Tenant::forgetSchool($school['code']);
            $this->audit($status === 'suspended' ? 'pause_school' : ($status === 'active' ? 'resume_school' : 'edit_school'), $school['code']);
        }
        $this->success(['id' => (int) $id], 'Saved');
    }

    /** GET /api/devportal/learner-requests */
    public function learnerRequests(): void
    {
        if (!$this->guard()) {
            return;
        }
        $rows = $this->platform->query(
            "SELECT id, first_name, last_name, email, phone, level, gender, message, status, note, school_code, username, activated_at, created_at
             FROM learner_requests ORDER BY (status = 'new') DESC, (status = 'contacted') DESC, created_at DESC LIMIT 500"
        )->fetchAll(\PDO::FETCH_ASSOC);
        // the emails already sent to each, oldest first
        $this->ensureRepliesTable();
        $replies = [];
        if ($rows) {
            $in = implode(',', array_map(static fn ($r) => (int) $r['id'], $rows));
            foreach ($this->platform->query(
                "SELECT r.id, r.request_id, r.subject, r.message, r.created_at, a.name AS admin_name
                   FROM learner_request_replies r LEFT JOIN platform_admins a ON a.id = r.admin_id
                  WHERE r.request_id IN ({$in}) ORDER BY r.created_at, r.id"
            )->fetchAll(\PDO::FETCH_ASSOC) as $reply) {
                $replies[(int) $reply['request_id']][] = $reply;
            }
        }
        foreach ($rows as &$row) {
            $row['replies'] = $replies[(int) $row['id']] ?? [];
        }
        unset($row);
        $spaces = $this->platform->query("SELECT code, name FROM schools WHERE kind = 'independent' AND status = 'active' ORDER BY name")->fetchAll(\PDO::FETCH_ASSOC);
        $this->success(['requests' => $rows, 'spaces' => $spaces]);
    }

    /** learner_request_replies (database/platform/004), made here if that file hasn't been run */
    private function ensureRepliesTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $this->platform->exec(
            "CREATE TABLE IF NOT EXISTS learner_request_replies (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                request_id INT UNSIGNED NOT NULL,
                admin_id INT UNSIGNED NULL,
                subject VARCHAR(150) NOT NULL,
                message TEXT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_lrr_request (request_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done = true;
    }

    /**
     * Answer a learner's request by email, from the portal: sent to the address they gave on the
     * join form, with the team member's own address to reply to. Kept under the request; a new
     * request becomes "contacted".
     * POST /api/devportal/learner-requests/{id}/reply   { subject?, message }
     */
    public function replyToLearner($id): void
    {
        if (!$this->guard()) {
            return;
        }
        $stmt = $this->platform->prepare('SELECT id, first_name, email, status FROM learner_requests WHERE id = ?');
        $stmt->execute([(int) $id]);
        $req = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$req) {
            $this->notFound('Request not found');
            return;
        }
        if (empty($req['email']) || !filter_var($req['email'], FILTER_VALIDATE_EMAIL)) {
            $this->validationError(['email' => 'This learner gave no email address - call or WhatsApp them instead']);
            return;
        }
        $message = trim(strip_tags((string) $this->input('message', '')));
        if (mb_strlen($message) < 5) {
            $this->validationError(['message' => 'Write the message first']);
            return;
        }
        $message = mb_substr($message, 0, 5000);
        $subject = mb_substr(trim(strip_tags((string) $this->input('subject', ''))), 0, 150) ?: 'Your request to join Tusome';

        $admin = $this->signedInAdmin();
        $sent = \eSpace\App\Support\BrandedMail::send(
            (string) $req['email'],
            $subject,
            $message,
            $admin['email'] ?? null,
            'You get this because you asked to join Tusome on tusome.ug/join.'
        );
        if (!$sent) {
            $this->error('The email could not be sent from the server. Try again, or call or WhatsApp them.', 502);
            return;
        }

        $this->ensureRepliesTable();
        $this->platform->prepare('INSERT INTO learner_request_replies (request_id, admin_id, subject, message) VALUES (?, ?, ?, ?)')
            ->execute([(int) $req['id'], $this->adminId(), $subject, $message]);
        if ($req['status'] === 'new') {
            $this->platform->prepare("UPDATE learner_requests SET status = 'contacted' WHERE id = ?")->execute([(int) $req['id']]);
        }
        $this->audit('learner_request_emailed', '#' . (int) $req['id'], $subject);
        $this->success(['id' => (int) $req['id']], 'Email sent to ' . $req['email']);
    }

    /** PUT /api/devportal/learner-requests/{id}   { status, note? } - contacted / declined / back to new */
    public function updateLearnerRequest($id): void
    {
        if (!$this->guard()) {
            return;
        }
        $status = (string) $this->input('status', '');
        if (!in_array($status, ['new', 'contacted', 'declined'], true)) {
            $this->validationError(['status' => 'Use Activate to give a login']);
            return;
        }
        $stmt = $this->platform->prepare("UPDATE learner_requests SET status = ?, note = ? WHERE id = ? AND status <> 'activated'");
        $stmt->execute([$status, mb_substr(trim(strip_tags((string) $this->input('note', ''))), 0, 1000) ?: null, (int) $id]);
        $this->audit('learner_request_' . $status, '#' . (int) $id);
        $this->success(['id' => (int) $id, 'status' => $status], 'Saved');
    }

    /**
     * Paid: create the learner's login in an independent space, put them in their class and its
     * departments, and show the username and password once - to send to them.
     * POST /api/devportal/learner-requests/{id}/activate   { school_code }
     */
    public function activateLearner($id): void
    {
        if (!$this->guard()) {
            return;
        }
        $stmt = $this->platform->prepare('SELECT * FROM learner_requests WHERE id = ?');
        $stmt->execute([(int) $id]);
        $req = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$req) {
            $this->notFound('Request not found');
            return;
        }
        if ($req['status'] === 'activated') {
            $this->error('Already activated - the login is ' . $req['username'], 422);
            return;
        }
        $space = Tenant::find((string) $this->input('school_code', ''));
        if (!$space || $space['kind'] !== 'independent' || $space['status'] !== 'active') {
            $this->validationError(['school_code' => 'Choose an independent space (enrol one first, kind "Independent learners")']);
            return;
        }

        try {
            $db = Tenant::connect($space['db_name']);
            $db->beginTransaction();
            // username: first.last, then first.last2 ...
            $base = preg_replace('/[^a-z0-9]+/', '', strtolower($req['first_name'])) . '.' . preg_replace('/[^a-z0-9]+/', '', strtolower($req['last_name']));
            $base = trim($base, '.') ?: 'learner';
            $username = $base;
            $check = $db->prepare('SELECT 1 FROM students WHERE username = ?');
            for ($n = 2; ; $n++) {
                $check->execute([$username]);
                if (!$check->fetch()) break;
                $username = $base . $n;
            }
            $password = SchoolProvisioner::password(8);
            $class = $db->prepare('SELECT id FROM classes WHERE name = ? AND deleted_at IS NULL ORDER BY id LIMIT 1');
            $class->execute([$req['level']]);
            $classId = $class->fetchColumn() ?: null;

            $db->prepare(
                "INSERT INTO students (username, email, password, role, phone, is_active, admission_number, first_name, last_name, gender, class_id, created_at, updated_at)
                 VALUES (?, ?, ?, 'student', ?, 1, ?, ?, ?, ?, ?, NOW(), NOW())"
            )->execute([
                $username, $req['email'] ?: null, password_hash($password, PASSWORD_BCRYPT), $req['phone'] ?: null,
                'IND-' . str_pad((string) $req['id'], 5, '0', STR_PAD_LEFT), $req['first_name'], $req['last_name'], $req['gender'] ?: 'other', $classId,
            ]);
            $studentId = (int) $db->lastInsertId();

            // Their class's departments, so the content for their level shows
            $enrolled = 0;
            if ($classId) {
                $year = $db->query('SELECT name FROM academic_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1')->fetchColumn() ?: date('Y');
                $deps = $db->query('SELECT id FROM departments WHERE deleted_at IS NULL')->fetchAll(\PDO::FETCH_COLUMN);
                $ins = $db->prepare(
                    "INSERT INTO student_department_enrollments (student_id, department_id, academic_year, class_id, start_date, status, enrolled_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, CURDATE() - INTERVAL 1 YEAR, 'active', NOW(), NOW(), NOW())"
                );
                foreach ($deps as $dep) {
                    $ins->execute([$studentId, (int) $dep, $year, $classId]);
                    $enrolled++;
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            error_log('Activate learner failed: ' . $e->getMessage());
            $this->error('Creating the login failed: ' . $e->getMessage(), 500);
            return;
        }

        $this->platform->prepare(
            "UPDATE learner_requests SET status = 'activated', school_code = ?, student_id = ?, username = ?, activated_at = NOW() WHERE id = ?"
        )->execute([$space['code'], $studentId, Tenant::loginFor($username, $space['code']), (int) $id]);
        $this->audit('activate_learner', $space['code'], "{$req['first_name']} {$req['last_name']} · " . Tenant::loginFor($username, $space['code']));

        $this->success([
            'school_code' => $space['code'],
            'login' => Tenant::loginFor($username, $space['code']),
            // what they type after choosing "Learning on my own" on the login page
            'username' => $username,
            'is_default_space' => Tenant::independentCode() === $space['code'],
            'password' => $password,
            'class_found' => $classId !== null,
            'departments' => $enrolled,
        ], 'Login created');
    }

    /**
     * Create an independent learner directly from the portal, with access to shared content across
     * classes. Credentials are returned once for the operator to share with the learner.
     * POST /api/devportal/independent-students
     */
    public function createIndependentStudent(): void
    {
        if (!$this->guard()) {
            return;
        }

        $schoolCode = trim((string) $this->input('school_code', ''));
        $firstName = trim((string) $this->input('first_name', ''));
        $lastName = trim((string) $this->input('last_name', ''));
        $email = trim((string) $this->input('email', ''));
        $phone = trim((string) $this->input('phone', ''));
        $gender = strtolower(trim((string) $this->input('gender', 'other')));

        $errors = [];
        if ($firstName === '' || mb_strlen($firstName) > 50) {
            $errors['first_name'] = 'Enter a first name up to 50 characters';
        }
        if ($lastName === '' || mb_strlen($lastName) > 50) {
            $errors['last_name'] = 'Enter a last name up to 50 characters';
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)) {
            $errors['email'] = 'Enter a valid email address up to 100 characters';
        }
        if (strlen($phone) > 20) {
            $errors['phone'] = 'Phone number must be 20 characters or fewer';
        }
        if (!in_array($gender, ['male', 'female', 'other'], true)) {
            $errors['gender'] = 'Choose male, female, or other';
        }
        if ($errors) {
            $this->validationError($errors);
            return;
        }

        $space = Tenant::find($schoolCode);
        if (!$space || $space['kind'] !== 'independent' || $space['status'] !== 'active') {
            $this->validationError(['school_code' => 'Choose an active independent learners space']);
            return;
        }

        try {
            $db = Tenant::connect($space['db_name']);
            if (!IndependentStudentAccess::supportsAllClassesAccess($db)) {
                $this->error('Run database updates for this independent space before adding learners.', 409);
                return;
            }

            $this->copyContentInto($db, 'A');

            $db->beginTransaction();
            if ($email !== '') {
                $emailCheck = $db->prepare('SELECT 1 FROM students WHERE email = ? LIMIT 1');
                $emailCheck->execute([$email]);
                if ($emailCheck->fetchColumn()) {
                    $db->rollBack();
                    $this->validationError(['email' => 'This email is already in use in the selected space']);
                    return;
                }
            }

            $slug = static function (string $value): string {
                return preg_replace('/[^a-z0-9]+/', '', strtolower($value)) ?: '';
            };
            $base = trim($slug($firstName) . '.' . $slug($lastName), '.') ?: 'learner';
            $base = substr($base, 0, 50);
            $usernameCheck = $db->prepare('SELECT 1 FROM students WHERE username = ? LIMIT 1');
            for ($n = 1; ; $n++) {
                $suffix = $n === 1 ? '' : (string) $n;
                $username = substr($base, 0, 50 - strlen($suffix)) . $suffix;
                $usernameCheck->execute([$username]);
                if (!$usernameCheck->fetchColumn()) {
                    break;
                }
            }

            do {
                $admissionNumber = 'IND-' . strtoupper(bin2hex(random_bytes(5)));
                $admissionCheck = $db->prepare('SELECT 1 FROM students WHERE admission_number = ? LIMIT 1');
                $admissionCheck->execute([$admissionNumber]);
            } while ($admissionCheck->fetchColumn());

            $password = SchoolProvisioner::password(8);
            $db->prepare(
                "INSERT INTO students (username, email, password, role, phone, is_active, admission_number, first_name, last_name, gender, class_id, all_classes_access, created_at, updated_at)
                 VALUES (?, ?, ?, 'student', ?, 1, ?, ?, ?, ?, NULL, 1, NOW(), NOW())"
            )->execute([
                $username,
                $email !== '' ? $email : null,
                password_hash($password, PASSWORD_BCRYPT),
                $phone !== '' ? $phone : null,
                $admissionNumber,
                $firstName,
                $lastName,
                $gender,
            ]);
            $studentId = (int) $db->lastInsertId();

            $year = $db->query('SELECT name FROM academic_years WHERE is_current = 1 ORDER BY id DESC LIMIT 1')->fetchColumn() ?: date('Y');
            $departments = $db->query('SELECT id FROM departments WHERE deleted_at IS NULL')->fetchAll(\PDO::FETCH_COLUMN);
            $enrollment = $db->prepare(
                "INSERT INTO student_department_enrollments (student_id, department_id, academic_year, class_id, start_date, status, enrolled_at, created_at, updated_at)
                 VALUES (?, ?, ?, NULL, CURDATE(), 'active', NOW(), NOW(), NOW())"
            );
            foreach ($departments as $departmentId) {
                $enrollment->execute([$studentId, (int) $departmentId, $year]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Create independent student failed: ' . $e->getMessage());
            $this->error('Creating the learner failed: ' . $e->getMessage(), 500);
            return;
        }

        $login = Tenant::loginFor($username, $space['code']);
        $this->audit('create_independent_student', $space['code'], "{$firstName} {$lastName} · {$login}");
        $this->success([
            'student_id' => $studentId,
            'school_code' => $space['code'],
            'login' => $login,
            'username' => $username,
            'is_default_space' => Tenant::independentCode() === $space['code'],
            'password' => $password,
            'all_classes_access' => true,
        ], 'Independent learner created');
    }

    // ------------------------------------------------------------------ database updates

    /**
     * Every school's database updates: what it still needs, and any that stopped with an error.
     * GET /api/devportal/updates
     */
    public function updates(): void
    {
        if (!$this->guard()) {
            return;
        }
        $updater = new \eSpace\App\Services\SchemaUpdater($this->platform);
        $files = \eSpace\App\Services\SchemaUpdater::files();
        $out = [];
        foreach ($this->platform->query('SELECT id, code, name, status, is_master FROM schools ORDER BY is_master DESC, name')->fetchAll(\PDO::FETCH_ASSOC) as $s) {
            $recorded = $updater->recorded((int) $s['id']);
            $failed = [];
            foreach ($recorded as $file => $r) {
                if ($r['status'] === 'failed') $failed[$file] = $r['message'];
            }
            $out[] = [
                'id' => (int) $s['id'],
                'code' => $s['code'],
                'name' => $s['name'],
                'status' => $s['status'],
                'is_home' => $s['code'] === Tenant::homeCode(),
                // nothing recorded yet: the portal doesn't know what this database already has
                'unrecorded' => !$recorded,
                'pending' => $updater->pending((int) $s['id']),
                'failed' => $failed,
            ];
        }
        $this->success(['files' => count($files), 'latest' => end($files) ?: null, 'schools' => $out]);
    }

    /**
     * Run the pending updates - on one school, or on every school that has any, one at a time.
     * Each school stops at its first error.
     * POST /api/devportal/updates/run   { school_id? }
     */
    public function runUpdates(): void
    {
        if (!$this->guard()) {
            return;
        }
        @set_time_limit(600);
        $updater = new \eSpace\App\Services\SchemaUpdater($this->platform);
        $only = (int) $this->input('school_id', 0);
        $schools = $this->platform->query('SELECT id, code, name, db_name FROM schools ORDER BY is_master DESC, name')->fetchAll(\PDO::FETCH_ASSOC);
        $results = [];
        foreach ($schools as $s) {
            if ($only && (int) $s['id'] !== $only) continue;
            if (!$updater->recorded((int) $s['id'])) {
                // never run every update ever written on a database we know nothing about
                $results[] = ['code' => $s['code'], 'name' => $s['name'], 'applied' => [], 'failed' => null, 'skipped' => 'Tell the portal which updates this database already has first (Mark as already run).'];
                continue;
            }
            if (!$updater->pending((int) $s['id'])) continue;
            try {
                $r = $updater->run((int) $s['id'], Tenant::connect($s['db_name']));
            } catch (\Throwable $e) {
                $r = ['applied' => [], 'failed' => ['file' => '(connecting)', 'message' => $e->getMessage()]];
            }
            $results[] = ['code' => $s['code'], 'name' => $s['name']] + $r;
            $this->audit($r['failed'] ? 'update_failed' : 'update_school', $s['code'],
                count($r['applied']) . ' applied' . ($r['failed'] ? " · stopped at {$r['failed']['file']}: {$r['failed']['message']}" : ''));
        }
        $this->success(['results' => $results]);
    }

    /**
     * Mark updates as already in a school's database, without running them - St Mark's, whose
     * updates were run by hand before the portal kept count.
     * POST /api/devportal/updates/baseline   { school_id, files: string[] | "all" }
     */
    public function baselineUpdates(): void
    {
        if (!$this->guard()) {
            return;
        }
        $schoolId = (int) $this->input('school_id', 0);
        $stmt = $this->platform->prepare('SELECT code FROM schools WHERE id = ?');
        $stmt->execute([$schoolId]);
        $code = $stmt->fetchColumn();
        if (!$code) {
            $this->notFound('School not found');
            return;
        }
        $files = $this->input('files');
        $files = $files === 'all' ? \eSpace\App\Services\SchemaUpdater::files() : (is_array($files) ? array_map('strval', $files) : []);
        $n = (new \eSpace\App\Services\SchemaUpdater($this->platform))->baseline($schoolId, $files);
        $this->audit('mark_updates_run', $code, "{$n} marked as already run");
        $this->success(['marked' => $n], 'Marked');
    }

    /** GET /api/login-slides - the images shown on the public sign-in page */
    public function publicLoginSlides(): void
    {
        if (!$this->platform) {
            $this->success(['slides' => array_map(
                static fn(string $path, int $index): array => ['id' => $index + 1, 'image_path' => $path, 'position' => $index + 1],
                self::DEFAULT_LOGIN_SLIDES,
                array_keys(self::DEFAULT_LOGIN_SLIDES)
            )]);
            return;
        }

        $this->ensureLoginSlidesTable();
        $this->success(['slides' => $this->loginSlideRows()]);
    }

    /** GET /api/devportal/login-slides - list the global sign-in slideshow */
    public function loginSlides(): void
    {
        if (!$this->guard()) {
            return;
        }
        $this->ensureLoginSlidesTable();
        $this->success(['slides' => $this->loginSlideRows()]);
    }

    /** POST /api/devportal/login-slides - upload a new image */
    public function uploadLoginSlide(): void
    {
        if (!$this->guard()) {
            return;
        }
        $this->ensureLoginSlidesTable();

        if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
            $this->error('Choose an image to upload', 400);
            return;
        }
        $file = $_FILES['image'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            $this->error('The image could not be uploaded. Please try again.', 400);
            return;
        }
        if ((int) $file['size'] > self::MAX_LOGIN_SLIDE_SIZE) {
            $this->error('Each image must be 8MB or smaller', 400);
            return;
        }

        $mime = MimeType::detect((string) $file['tmp_name'], (string) ($file['name'] ?? ''));
        $dimensions = @getimagesize((string) $file['tmp_name']);
        if (!isset(self::LOGIN_SLIDE_MIMES[$mime]) || $dimensions === false) {
            $this->error('Use a valid JPEG, PNG, or WebP image', 400);
            return;
        }
        if ($dimensions[0] > 8000 || $dimensions[1] > 8000 || $dimensions[0] * $dimensions[1] > 30000000) {
            $this->error('The image dimensions are too large. Use an image under 30 megapixels.', 400);
            return;
        }

        $count = (int) $this->platform->query('SELECT COUNT(*) FROM login_slides')->fetchColumn();
        if ($count >= self::MAX_LOGIN_SLIDES) {
            $this->error('The slideshow can contain up to 10 images. Remove one before adding another.', 422);
            return;
        }

        $uploadDir = __DIR__ . '/../../public/uploads/login-slides/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            $this->serverError('Could not create the login image folder');
            return;
        }

        $extension = self::LOGIN_SLIDE_MIMES[$mime];
        $filename = 'slide_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $filepath = $uploadDir . $filename;
        if (!move_uploaded_file((string) $file['tmp_name'], $filepath)) {
            $this->serverError('Failed to save the login image');
            return;
        }

        $position = $count + 1;
        $imagePath = '/uploads/login-slides/' . $filename;
        $stmt = $this->platform->prepare('INSERT INTO login_slides (image_path, position, created_by) VALUES (?, ?, ?)');
        $stmt->execute([$imagePath, $position, $this->adminId()]);
        $id = (int) $this->platform->lastInsertId();
        $this->audit('upload_login_slide', (string) $id, $filename);
        $this->success(['slides' => $this->loginSlideRows()], 'Login image added');
    }

    /** POST /api/devportal/login-slides/reorder - save the displayed order */
    public function reorderLoginSlides(): void
    {
        if (!$this->guard()) {
            return;
        }
        $this->ensureLoginSlidesTable();

        $ids = $this->input('ids', []);
        if (!is_array($ids) || count($ids) > self::MAX_LOGIN_SLIDES) {
            $this->validationError(['ids' => 'Provide the ordered list of slideshow images']);
            return;
        }
        $ids = array_map(
            static fn($id): int => is_int($id) ? $id : (is_string($id) && ctype_digit($id) ? (int) $id : 0),
            $ids
        );
        if (in_array(0, $ids, true) || count(array_unique($ids)) !== count($ids)) {
            $this->validationError(['ids' => 'The slideshow order contains an invalid or repeated image']);
            return;
        }

        $existing = array_map('intval', $this->platform->query('SELECT id FROM login_slides')->fetchAll(\PDO::FETCH_COLUMN));
        $orderedExisting = $existing;
        $orderedIds = $ids;
        sort($orderedExisting);
        sort($orderedIds);
        if ($orderedIds !== $orderedExisting) {
            $this->validationError(['ids' => 'Refresh the slideshow and try again']);
            return;
        }

        $this->platform->beginTransaction();
        try {
            $stmt = $this->platform->prepare('UPDATE login_slides SET position = ? WHERE id = ?');
            foreach ($ids as $index => $id) {
                $stmt->execute([$index + 1, $id]);
            }
            $this->platform->commit();
        } catch (\Throwable $e) {
            if ($this->platform->inTransaction()) {
                $this->platform->rollBack();
            }
            throw $e;
        }

        $this->audit('reorder_login_slides', null, count($ids) . ' images');
        $this->success(['slides' => $this->loginSlideRows()], 'Login slideshow order saved');
    }

    /** DELETE /api/devportal/login-slides/{id} - remove an image */
    public function deleteLoginSlide($id): void
    {
        if (!$this->guard()) {
            return;
        }
        $this->ensureLoginSlidesTable();

        $stmt = $this->platform->prepare('SELECT id, image_path FROM login_slides WHERE id = ?');
        $stmt->execute([(int) $id]);
        $slide = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$slide) {
            $this->error('That login image no longer exists', 404);
            return;
        }

        if ((int) $this->platform->query('SELECT COUNT(*) FROM login_slides')->fetchColumn() <= 1) {
            $this->error('Keep at least one image in the login slideshow', 422);
            return;
        }

        $imagePath = (string) $slide['image_path'];
        if (preg_match('#^/uploads/login-slides/(slide_[a-f0-9]{32}\.(?:jpg|png|webp))$#', $imagePath, $matches)) {
            $filepath = __DIR__ . '/../../public/uploads/login-slides/' . $matches[1];
            if (is_file($filepath) && !unlink($filepath)) {
                $this->serverError('The image could not be removed from storage');
                return;
            }
        }

        $this->platform->prepare('DELETE FROM login_slides WHERE id = ?')->execute([(int) $id]);
        $this->audit('delete_login_slide', (string) $id, basename($imagePath));
        $this->success(['slides' => $this->loginSlideRows()], 'Login image removed');
    }

    /** Creates platform login slideshow storage on first use, including the original site photos. */
    private function ensureLoginSlidesTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $exists = $this->platform->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
        );
        $exists->execute(['login_slides']);
        $wasCreated = (int) $exists->fetchColumn() === 0;

        $this->platform->exec(
            "CREATE TABLE IF NOT EXISTS login_slides (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                image_path VARCHAR(255) NOT NULL,
                position SMALLINT UNSIGNED NOT NULL,
                created_by INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_login_slides_path (image_path),
                KEY idx_login_slides_order (position, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        if ($wasCreated) {
            $stmt = $this->platform->prepare('INSERT IGNORE INTO login_slides (image_path, position) VALUES (?, ?)');
            foreach (self::DEFAULT_LOGIN_SLIDES as $index => $path) {
                $stmt->execute([$path, $index + 1]);
            }
        }
        $done = true;
    }

    /** @return array<int, array{id:int, image_path:string, position:int}> */
    private function loginSlideRows(): array
    {
        $rows = $this->platform->query('SELECT id, image_path, position FROM login_slides ORDER BY position, id')->fetchAll(\PDO::FETCH_ASSOC);
        return array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'image_path' => (string) $row['image_path'],
            'position' => (int) $row['position'],
        ], $rows);
    }

    /** GET /api/devportal/audit - the latest 200 actions */
    public function audit_log(): void
    {
        if (!$this->guard()) {
            return;
        }
        $rows = $this->platform->query(
            'SELECT a.id, a.action, a.target, a.details, a.created_at, p.name AS admin_name
             FROM platform_audit a LEFT JOIN platform_admins p ON p.id = a.admin_id ORDER BY a.id DESC LIMIT 200'
        )->fetchAll(\PDO::FETCH_ASSOC);
        $this->success(['entries' => $rows]);
    }
}
