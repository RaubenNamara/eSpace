<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Repositories\UserRepository;
use eSpace\App\Services\AuthService;
use eSpace\App\Middleware\CSRFMiddleware;
use eSpace\Config\Database;

/**
 * "Log in as": an admin (or the super admin) opens Tusome as one student, teacher or HOD, to see
 * exactly what they see, then comes back to their own account with "Back to admin".
 *
 * The admin's own session is kept aside in $_SESSION['impersonator'] while they are someone
 * else, and put back by stop(). No password is needed or changed. Nothing counts as the person
 * signing in: no student_logins row (report-card login counts), no login_logs row, no
 * last_login_at. Every start and stop is written to impersonation_logs (migration 186, also
 * created here on first use).
 */
class ImpersonationController extends Controller
{
    private const ROLES = ['student', 'teacher', 'hod'];

    /** POST /api/admin/impersonate {role, id} */
    public function start(): void
    {
        $adminRole = $this->getCurrentUserRole();
        $adminId = $this->getCurrentUserId();
        if (!in_array($adminRole, ['admin', 'super_admin'], true) || !$adminId) {
            $this->forbidden('Only an admin can log in as another user');
            return;
        }
        if (!empty($_SESSION['impersonator'])) {
            $this->error('Go back to your admin account first', 409);
            return;
        }
        if (!empty($_SESSION['demo'])) {
            $this->forbidden('Not available in the demo school');
            return;
        }

        $role = (string) $this->input('role');
        $id = (int) $this->input('id');
        if (!in_array($role, self::ROLES, true) || $id <= 0) {
            $this->validationError(['role' => 'Choose a student, teacher or HOD']);
            return;
        }

        $target = (new UserRepository())->findByIdAndRole($id, $role);
        if (!$target) {
            $this->notFound('That account was not found');
            return;
        }
        if (empty($target['is_active'])) {
            $this->error('That account is not active. Activate it first, then log in as them.', 422);
            return;
        }
        // the stored role is what the rest of the app trusts; make sure it matches the table
        $target['role'] = $role;

        // The admin's own session, kept aside for "Back to admin"
        $saved = $_SESSION;
        unset($saved['csrf_token'], $saved['impersonator']);

        // Start the person's session from a clean slate (the admin's department choice, etc. must
        // not leak into theirs); the school stays the same.
        $tenant = $_SESSION['tenant'] ?? null;
        session_regenerate_id(true);
        $_SESSION = [];
        if ($tenant !== null) {
            $_SESSION['tenant'] = $tenant;
        }
        $_SESSION['user_id'] = (int) $target['id'];
        $_SESSION['username'] = $target['username'];
        $_SESSION['email'] = $target['email'] ?? null;
        $_SESSION['role'] = $role;
        $_SESSION['logged_in_at'] = time();
        if ($role === 'hod' && !empty($target['teacher_id'])) {
            $_SESSION['teacher_id'] = (int) $target['teacher_id'];
        }
        // The admin is looking, not the teacher: never trap them on the change-password page
        if ($role === 'teacher') {
            $_SESSION['must_change_password'] = false;
        }
        $_SESSION['impersonator'] = [
            'id' => (int) $adminId,
            'role' => $adminRole,
            'username' => (string) ($saved['username'] ?? ''),
            'target_name' => self::displayName($target),
            'session' => $saved,
            'log_id' => $this->log((int) $adminId, $adminRole, (string) ($saved['username'] ?? ''), $role, $target),
        ];

        $userData = (new AuthService())->getUserData($target);
        if ($role === 'teacher') {
            $userData['must_change_password'] = false;
        }

        $this->success([
            'user' => $userData,
            'csrf_token' => CSRFMiddleware::generateToken(),
            'impersonator' => self::impersonatorInfo(),
        ], 'Logged in as ' . self::displayName($target));
    }

    /** POST /api/auth/stop-impersonating - back to the admin's own account */
    public function stop(): void
    {
        $imp = $_SESSION['impersonator'] ?? null;
        if (!is_array($imp) || !is_array($imp['session'] ?? null)) {
            $this->error('You are not logged in as anyone else', 400);
            return;
        }

        $tenant = $_SESSION['tenant'] ?? null;
        session_regenerate_id(true);
        $_SESSION = $imp['session'];
        if ($tenant !== null) {
            $_SESSION['tenant'] = $tenant;
        }

        if (!empty($imp['log_id'])) {
            try {
                Database::getInstance()->prepare('UPDATE impersonation_logs SET ended_at = NOW() WHERE id = ?')
                    ->execute([(int) $imp['log_id']]);
            } catch (\Throwable $e) {
                error_log('Impersonation end log failed: ' . $e->getMessage());
            }
        }

        // The admin, as the login page would have returned them
        $admin = (new UserRepository())->findByIdAndRole((int) $imp['id'], (string) $imp['role']);
        if (!$admin || empty($admin['is_active'])) {
            // the admin account was removed in the meantime: sign out completely
            $_SESSION = [];
            session_destroy();
            $this->unauthorized('Your admin account is no longer active');
            return;
        }

        $this->success([
            'user' => (new AuthService())->getUserData($admin),
            'csrf_token' => CSRFMiddleware::generateToken(),
        ], 'Back to your admin account');
    }

    /** Who is really signed in, for /auth/me and /auth/refresh; null when nobody is impersonating. */
    public static function impersonatorInfo(): ?array
    {
        $imp = $_SESSION['impersonator'] ?? null;
        if (!is_array($imp)) {
            return null;
        }
        return [
            'id' => (int) $imp['id'], 'role' => (string) $imp['role'], 'username' => (string) $imp['username'],
            // whose account the admin is in, by name, for the "Back to admin" bar
            'target_name' => (string) ($imp['target_name'] ?? ''),
        ];
    }

    private static function displayName(array $u): string
    {
        $name = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
        if ($name === '' && isset($u['name'])) {
            $name = trim((string) $u['name']);
        }
        return $name !== '' ? $name : (string) $u['username'];
    }

    private function log(int $adminId, string $adminRole, string $adminUsername, string $role, array $target): ?int
    {
        try {
            $db = Database::getInstance();
            $db->exec(
                "CREATE TABLE IF NOT EXISTS impersonation_logs (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    admin_id INT UNSIGNED NOT NULL,
                    admin_role VARCHAR(20) NOT NULL,
                    admin_username VARCHAR(100) NULL,
                    target_id INT UNSIGNED NOT NULL,
                    target_role VARCHAR(20) NOT NULL,
                    target_username VARCHAR(100) NULL,
                    target_name VARCHAR(200) NULL,
                    ip_address VARCHAR(45) NULL,
                    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    ended_at DATETIME NULL,
                    KEY idx_imp_admin (admin_id, admin_role),
                    KEY idx_imp_target (target_id, target_role)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            $db->prepare(
                'INSERT INTO impersonation_logs (admin_id, admin_role, admin_username, target_id, target_role, target_username, target_name, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $adminId, $adminRole, mb_substr($adminUsername, 0, 100),
                (int) $target['id'], $role, mb_substr((string) $target['username'], 0, 100),
                mb_substr(self::displayName($target), 0, 200), $this->getClientIp(),
            ]);
            // read the id straight away: Database::getInstance() may hand back a fresh connection later
            return (int) $db->lastInsertId() ?: null;
        } catch (\Throwable $e) {
            error_log('Impersonation log failed: ' . $e->getMessage());
            return null;
        }
    }
}
