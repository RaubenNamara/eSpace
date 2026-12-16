<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\App\Repositories\UserRepository;
use eSpace\App\Services\Service;
use eSpace\Config\Config;

/**
 * Authentication Service
 * 
 * Handles authentication business logic including login, logout, password management.
 */

class AuthService extends Service
{
    private UserRepository $userRepository;
    private int $maxLoginAttempts = 5;
    private int $lockoutTime = 900; // 15 minutes
    /** a real Argon2id hash of a random string, checked when no account matches (see login) */
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=3$WDdsSGhUQWFBYVlkc2pxeg$bxL5nfQcrP6+L0twuJmTekq6SN/E0N2tXqFBPvkCMrE';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->userRepository = new UserRepository();
    }

    /**
     * Authenticate user
     */
    public function login(string $identifier, string $password): array
    {
        // Find user
        $user = $this->userRepository->findByUsernameOrEmail($identifier);
        // an admission number typed another way: "25_17888", "25 17888", "2517888" for "25-17888"
        // (the sign-in page puts the dash in itself), and the other way round for the few learners
        // whose username is the number with no dash
        if (!$user && preg_match('/^(\d{2})[\s_\-\/.]*(\d{3,})$/', trim($identifier), $m)) {
            foreach (array_unique([$m[1] . '-' . $m[2], $m[1] . $m[2]]) as $alt) {
                if ($alt !== $identifier && ($user = $this->userRepository->findByUsernameOrEmail($alt))) {
                    break;
                }
            }
        }

        // (after finding the account: failures against a password that has since been reset or
        // changed no longer count - an admin's reset lets the person straight back in)
        if ($this->isLockedOut($identifier, $user)) {
            return [
                'success' => false,
                'message' => 'Too many failed attempts. Please try again in 15 minutes.'
            ];
        }

        if (!$user) {
            // the same slow password check as a real account, so the time taken doesn't tell
            // whether an account exists (nothing typed is written to the log: people sometimes
            // type their password into the username box)
            password_verify($password, self::DUMMY_HASH);
            $this->recordFailedAttempt($identifier, null);
            return [
                'success' => false,
                'message' => 'Invalid credentials'
            ];
        }


        // Verify password
        $passwordMatch = $this->verifyPassword($password, $user['password']);

        if (!$passwordMatch) {
            $this->recordFailedAttempt($identifier, $user);
            return [
                'success' => false,
                'message' => 'Invalid credentials'
            ];
        }

        // Only now say an account is suspended: before the password was checked, anyone could
        // find out which accounts are suspended. Checked on the account that was actually found:
        // ids repeat across the role tables, so looking the id up again could read someone else's flag
        $active = array_key_exists('is_active', $user)
            ? (bool) $user['is_active']
            : $this->userRepository->isActive((int) $user['id'], $user['table_name'] ?? null);
        if (!$active) {
            return [
                'success' => false,
                'message' => 'Your account is suspended. Please contact the administrator.'
            ];
        }

        // Clear failed attempts
        $this->clearFailedAttempts($identifier);

        // Update last login
        $this->userRepository->updateLastLogin($user['id'], $this->getClientIp());

        // Create session
        $this->createSession($user);
        // the current term follows the calendar (see TermService)
        TermService::syncCurrent();

        return [
            'success' => true,
            'message' => 'Login successful',
            'user' => $this->getUserData($user)
        ];
    }

    /**
     * Sign a website visitor into one of the demo school's accounts - no password: the demo
     * accounts' passwords are unguessable and the demo buttons are the only way in. Only for the
     * demo school (DemoController enters it first); marks the session as a demo visit, which
     * DemoGuard uses to keep visitors from changing what the next one would see.
     */
    public function startDemoSession(string $username, ?string $until = null): ?array
    {
        $school = DemoSchool::school();
        if (!$school || \eSpace\App\Support\Tenant::sessionCode() !== $school['code']) {
            return null;
        }
        $user = $this->userRepository->findByUsernameOrEmail($username);
        if (!$user) {
            return null;
        }
        $this->createSession($user);
        $_SESSION['demo'] = true;
        // the visit ends with the demo link (DemoGuard signs it out after this)
        $_SESSION['demo_until'] = $until ? strtotime($until) : null;
        TermService::syncCurrent();
        return $this->getUserData($user);
    }

    /**
     * Logout user
     */
    public function logout(): void
    {
        // Destroy session
        session_unset();
        session_destroy();

        // Clear session cookie
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
    }

    /**
     * Register new user
     */
    public function register(array $data): array
    {
        // Validate data
        $rules = [
            'username' => ['required', 'string', 'min:3'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:student,teacher,hod,admin']
        ];

        $errors = $this->validate($data, $rules);

        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $errors
            ];
        }

        // Check if username exists
        if ($this->userRepository->findByUsername($data['username'])) {
            return [
                'success' => false,
                'message' => 'Username already exists'
            ];
        }

        // Check if email exists
        if ($this->userRepository->findByEmail($data['email'])) {
            return [
                'success' => false,
                'message' => 'Email already exists'
            ];
        }

        // Hash password
        $data['password'] = $this->hashPassword($data['password']);

        // Create user
        $userId = $this->userRepository->create($data);

        if (!$userId) {
            return [
                'success' => false,
                'message' => 'Failed to create user'
            ];
        }

        $user = $this->userRepository->findById($userId);

        return [
            'success' => true,
            'message' => 'Registration successful',
            'user' => $this->getUserData($user)
        ];
    }

    /**
     * Change password
     *
     * $role, when known (the authenticated /auth/password endpoint always has it from the
     * session), targets the exact table that role's row lives in for both the current-password
     * check and the update - not the id-only "try every table" fallback, which can silently
     * match the wrong person when ids collide across role tables (this app has confirmed
     * collisions, e.g. a student and an admin sharing id 1). Students get a lower minimum length
     * (5) than staff roles (8).
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword, ?string $role = null, ?string $newPasswordConfirmation = null): array
    {
        $user = $role ? $this->userRepository->findByIdAndRole($userId, $role) : $this->userRepository->findById($userId);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'User not found'
            ];
        }

        // Verify current password
        if (!$this->verifyPassword($currentPassword, $user['password'])) {
            return [
                'success' => false,
                'message' => 'Current password is incorrect'
            ];
        }

        // Only checked when the caller actually sends a confirmation field - existing callers
        // that don't (e.g. the generic Settings page) are unaffected.
        if ($newPasswordConfirmation !== null && $newPassword !== $newPasswordConfirmation) {
            return [
                'success' => false,
                'message' => 'New password and confirmation do not match'
            ];
        }

        // Validate new password
        $minLength = $role === 'student' ? 5 : 8;
        $errors = $this->validate(['password' => $newPassword], ['password' => ['required', 'string', "min:{$minLength}"]]);

        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $errors
            ];
        }

        // Must actually be a new password - most relevant for a teacher moving off a temporary
        // default one, but reasonable to require of everyone.
        if ($this->verifyPassword($newPassword, $user['password'])) {
            return [
                'success' => false,
                'message' => 'New password must be different from your current password'
            ];
        }

        // Hash new password
        $hashedPassword = $this->hashPassword($newPassword);

        // Update password
        $updated = $role
            ? $this->userRepository->updatePasswordForRole($userId, $role, $hashedPassword)
            : $this->userRepository->updatePassword($userId, $hashedPassword);

        if (!$updated) {
            return [
                'success' => false,
                'message' => 'Failed to update password'
            ];
        }

        // A teacher who just changed their (possibly temporary) password no longer needs to be
        // forced through the change-password screen - clear both the persisted flag and this
        // session's mirror of it (see MustChangePasswordMiddleware) so they can use the rest of
        // the teacher module immediately, without logging out and back in.
        if ($role === 'teacher') {
            $db = \eSpace\Config\Database::getInstance();
            $db->prepare("UPDATE teachers SET must_change_password = 0 WHERE id = :id")->execute(['id' => $userId]);
            $_SESSION['must_change_password'] = false;
        }

        return [
            'success' => true,
            'message' => 'Password updated successfully'
        ];
    }

    /**
     * Request password reset
     */
    public function requestPasswordReset(string $email): array
    {
        $user = $this->userRepository->findByEmail($email);

        if (!$user) {
            // Don't reveal if email exists
            return [
                'success' => true,
                'message' => 'If the email exists, a reset link has been sent'
            ];
        }

        // Generate reset token
        $token = $this->generateToken();
        $expiresAt = date('Y-m-d H:i:s', time() + 3600); // 1 hour

        // Store token (would normally save to database)
        // For now, we'll use session
        $_SESSION['password_reset_token'] = $token;
        $_SESSION['password_reset_email'] = $email;
        $_SESSION['password_reset_expires'] = $expiresAt;

        // The token is never returned to the caller: that would let anyone take over an account
        return [
            'success' => true,
            'message' => 'If the email exists, a reset link has been sent'
        ];
    }

    /**
     * Reset password
     */
    public function resetPassword(string $token, string $newPassword): array
    {
        // Validate token
        if (!isset($_SESSION['password_reset_token']) || 
            $_SESSION['password_reset_token'] !== $token ||
            strtotime($_SESSION['password_reset_expires']) < time()) {
            return [
                'success' => false,
                'message' => 'Invalid or expired reset token'
            ];
        }

        $email = $_SESSION['password_reset_email'];
        $user = $this->userRepository->findByEmail($email);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'User not found'
            ];
        }

        // Validate new password
        $errors = $this->validate(['password' => $newPassword], ['password' => ['required', 'string', 'min:8']]);

        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $errors
            ];
        }

        // Hash new password
        $hashedPassword = $this->hashPassword($newPassword);

        // Update password
        if (!$this->userRepository->updatePassword($user['id'], $hashedPassword)) {
            return [
                'success' => false,
                'message' => 'Failed to update password'
            ];
        }

        // Clear reset token
        unset($_SESSION['password_reset_token']);
        unset($_SESSION['password_reset_email']);
        unset($_SESSION['password_reset_expires']);

        return [
            'success' => true,
            'message' => 'Password reset successful'
        ];
    }

    /**
     * Create session
     */
    private function createSession(array $user): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // a new session id at login, so one planted beforehand is worthless
        session_regenerate_id(true);

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['logged_in_at'] = time();

        // Dual-role bridge for HODs assigned from an existing teacher account: carries their
        // linked teachers.id through the session so Controller::hasRole()/getTeacherId() can
        // resolve teacher-only access and data scoping without a second login.
        if ($user['role'] === 'hod' && !empty($user['teacher_id'])) {
            $_SESSION['teacher_id'] = $user['teacher_id'];
        }

        // Mirrored into the session so MustChangePasswordMiddleware can gate every /teacher
        // route without a DB lookup per request - see teachers.must_change_password.
        if ($user['role'] === 'teacher') {
            $_SESSION['must_change_password'] = !empty($user['must_change_password']);
        }
    }

    /**
     * Get user data for response
     */
    public function getUserData(array $user): array
    {
        $userData = [
            'id' => $user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'role' => $user['role'],
            'profile_photo' => $user['profile_photo'] ?? null,
            'phone' => $user['phone'] ?? null,
            'is_active' => $user['is_active'],
            'email_verified_at' => $user['email_verified_at'] ?? null
        ];
        
        // Add student-specific fields
        if ($user['role'] === 'student') {
            $userData['first_name'] = $user['first_name'] ?? null;
            $userData['last_name'] = $user['last_name'] ?? null;
            $userData['admission_number'] = $user['admission_number'] ?? null;
            $userData['is_content_only'] = !empty($user['is_content_only']);
            $userData['all_classes_access'] = !empty($user['all_classes_access']);
            $userData['can_use_chat'] = array_key_exists('can_use_chat', $user) ? (bool) $user['can_use_chat'] : true;
            $userData['can_view_classmates'] = array_key_exists('can_view_classmates', $user) ? (bool) $user['can_view_classmates'] : true;
        }
        
        // Add teacher_id for HODs who are also teachers
        if ($user['role'] === 'hod' && isset($user['teacher_id'])) {
            $userData['teacher_id'] = $user['teacher_id'];
        }

        // Lets the frontend redirect straight to /teacher/change-password on login instead of
        // waiting for the first blocked API call - see MustChangePasswordMiddleware.
        if ($user['role'] === 'teacher') {
            $userData['must_change_password'] = !empty($user['must_change_password']);
        }

        return $userData;
    }

    // Failed logins, counted in the database per account and per address: a count kept in the
    // visitor's own session is gone the moment they drop their cookie. [limit, key]
    private function throttleKeys(string $identifier): array
    {
        $who = mb_strtolower(trim($identifier));
        // REMOTE_ADDR, not a forwarded header: a caller writes those themselves
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return [
            [$this->maxLoginAttempts, hash('sha256', "user-ip|{$who}|{$ip}")],
            [20, hash('sha256', "user|{$who}")],
            // high: a whole school shares one address
            [500, hash('sha256', "ip|{$ip}")],
        ];
    }

    private function throttleDb(): \PDO
    {
        $db = \eSpace\Config\Database::getInstance();
        static $ready = false;
        if (!$ready) {
            $db->exec(
                'CREATE TABLE IF NOT EXISTS login_throttle (
                    throttle_key CHAR(64) NOT NULL PRIMARY KEY,
                    attempts INT UNSIGNED NOT NULL DEFAULT 0,
                    last_at DATETIME NOT NULL,
                    pw CHAR(16) NULL
                ) ENGINE=InnoDB'
            );
            // pw: which password the failures were against (added later)
            if (!$db->query("SHOW COLUMNS FROM login_throttle LIKE 'pw'")->fetch()) {
                $db->exec('ALTER TABLE login_throttle ADD COLUMN pw CHAR(16) NULL');
            }
            $ready = true;
        }
        return $db;
    }

    /**
     * A short fingerprint of the account's current password hash (never the hash itself), so the
     * failure counts can tell when the password has been reset or changed since. '' = no account.
     */
    private function passwordPrint(?array $user): string
    {
        return $user && !empty($user['password']) ? substr(hash('sha256', (string) $user['password']), 0, 16) : '';
    }

    private function isLockedOut(string $identifier, ?array $user): bool
    {
        try {
            $db = $this->throttleDb();
            $stmt = $db->prepare('SELECT attempts, pw FROM login_throttle WHERE throttle_key = ? AND last_at > NOW() - INTERVAL ' . $this->lockoutTime . ' SECOND');
            $print = $this->passwordPrint($user);
            foreach ($this->throttleKeys($identifier) as $i => [$limit, $key]) {
                $stmt->execute([$key]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!$row) {
                    continue;
                }
                // the account's counts were against an older password: it has been reset since
                if ($i < 2 && $row['pw'] !== null && $row['pw'] !== $print) {
                    continue;
                }
                if ((int) $row['attempts'] >= $limit) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            // a problem counting must not stop people signing in
            error_log('Login throttle: ' . $e->getMessage());
        }
        return false;
    }

    private function recordFailedAttempt(string $identifier, ?array $user): void
    {
        try {
            // a count against an older password starts again from 1 (attempts is worked out
            // before pw is overwritten: MySQL applies the assignments in order)
            $stmt = $this->throttleDb()->prepare(
                'INSERT INTO login_throttle (throttle_key, attempts, last_at, pw) VALUES (?, 1, NOW(), ?)
                 ON DUPLICATE KEY UPDATE attempts = IF(last_at < NOW() - INTERVAL ' . $this->lockoutTime . ' SECOND OR NOT (pw <=> VALUES(pw)), 1, attempts + 1),
                                         last_at = NOW(), pw = VALUES(pw)'
            );
            $print = $this->passwordPrint($user);
            foreach ($this->throttleKeys($identifier) as $i => [, $key]) {
                // the address's count is for every account, so no password on it
                $stmt->execute([$key, $i < 2 ? $print : null]);
            }
        } catch (\Throwable $e) {
            error_log('Login throttle: ' . $e->getMessage());
        }
    }

    // A right password clears the account's counts; the address's stays
    private function clearFailedAttempts(string $identifier): void
    {
        try {
            $stmt = $this->throttleDb()->prepare('DELETE FROM login_throttle WHERE throttle_key = ?');
            foreach (array_slice($this->throttleKeys($identifier), 0, 2) as [, $key]) {
                $stmt->execute([$key]);
            }
        } catch (\Throwable $e) {
            error_log('Login throttle: ' . $e->getMessage());
        }
    }

    /**
     * Get client IP
     */
    private function getClientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        
        if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($ips[0]);
        } elseif (isset($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        }

        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}
