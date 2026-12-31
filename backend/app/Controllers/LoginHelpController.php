<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Services\WebPushService;

/**
 * "Message the super admin" on the login page: someone who can't sign in (forgot their password,
 * account locked, wrong class) writes to the school's super admin without an account.
 *
 * store() is public. The message lands in the super admin's Messages page, under "Login help"
 * (Admin\ChatInboxController::loginHelp), and every super admin is told in the bell and on their
 * phone. A login that includes a school ("amos@kings") goes to that school's database; any other
 * login to the home school's.
 */
class LoginHelpController extends Controller
{
    // At most this many messages from one person per hour. A whole school shares one internet
    // address, so the address itself only has a wide limit (RequestLimit, below).
    private const HOURLY_LIMIT = 3;

    /** Makes the table if migration 182 hasn't run */
    public static function ensureSchema(\PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS login_help_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            login VARCHAR(150) NULL,
            contact VARCHAR(150) NULL,
            message TEXT NOT NULL,
            user_id INT NULL,
            user_role VARCHAR(20) NULL,
            ip_address VARCHAR(45) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            handled_at DATETIME NULL,
            handled_by INT NULL,
            KEY idx_lhm_open (handled_at, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * POST /api/login-help   { name, login?, contact, message, website? }
     */
    public function store(): void
    {
        if ($wait = \eSpace\App\Support\RequestLimit::hit('login_help', 60)) {
            $this->error(\eSpace\App\Support\RequestLimit::message($wait), 429);
            return;
        }
        // `website` is a field people never see - only bots fill it in. Pretend it worked.
        if (trim((string) $this->input('website', '')) !== '') {
            $this->success([], 'Your message has been sent to the super admin.');
            return;
        }

        $clean = fn(string $key, int $max) => mb_substr(trim(strip_tags((string) $this->input($key, ''))), 0, $max);
        $name = $clean('name', 120);
        $login = $clean('login', 150);
        $contact = $clean('contact', 150);
        $message = $clean('message', 2000);

        $errors = [];
        if (mb_strlen($name) < 2) $errors['name'] = 'Please write your name';
        if (mb_strlen($message) < 5) $errors['message'] = 'Please write your message';
        // a phone number or an email, so the super admin can reach someone who can't sign in
        $isEmail = filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
        $isPhone = strlen((string) preg_replace('/\D/', '', $contact)) >= 9 && !preg_match('/[A-Za-z]/', $contact);
        if (!$isEmail && !$isPhone) $errors['contact'] = 'Please give a phone number or an email address so the super admin can reach you.';
        if ($errors) {
            $this->validationError($errors);
            return;
        }

        // The school the login names, if any (otherwise the home school)
        [$username, $schoolCode] = \eSpace\App\Support\Tenant::splitLogin($login);
        if ($schoolCode !== '' && !\eSpace\App\Support\Tenant::useForRequest($schoolCode)) {
            $this->validationError(['login' => 'There is no school with that code. Check the code with your school.']);
            return;
        }
        $db = \eSpace\Config\Database::getInstance();
        self::ensureSchema($db);

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $stmt = $db->prepare("SELECT COUNT(*) FROM login_help_messages WHERE ip_address = :ip
             AND (contact = :contact OR (login IS NOT NULL AND login = :login)) AND created_at > (NOW() - INTERVAL 1 HOUR)");
        $stmt->execute(['ip' => $ip, 'contact' => $contact, 'login' => $login]);
        if ((int) $stmt->fetchColumn() >= self::HOURLY_LIMIT) {
            $this->error('The super admin already has your messages - please wait for a reply.', 429);
            return;
        }

        // The account the login belongs to, so the super admin can answer them in Tusome
        $userId = null;
        $userRole = null;
        if ($username !== '') {
            $lookups = [
                'student' => "SELECT id FROM students WHERE (username = :a OR email = :b OR admission_number = :c OR lin = :d) AND deleted_at IS NULL LIMIT 1",
                'teacher' => "SELECT id FROM teachers WHERE (username = :a OR email = :b OR employee_number = :c OR employee_number = :d) AND deleted_at IS NULL LIMIT 1",
            ];
            foreach ($lookups as $role => $sql) {
                try {
                    $find = $db->prepare($sql);
                    $find->execute(['a' => $username, 'b' => $username, 'c' => $username, 'd' => $username]);
                    $found = $find->fetchColumn();
                } catch (\Throwable $e) {
                    $found = false;
                }
                if ($found) {
                    $userId = (int) $found;
                    $userRole = $role;
                    break;
                }
            }
        }

        $db->prepare(
            "INSERT INTO login_help_messages (name, login, contact, message, user_id, user_role, ip_address)
             VALUES (:name, :login, :contact, :message, :uid, :role, :ip)"
        )->execute([
            'name' => $name,
            'login' => $login ?: null,
            'contact' => $contact,
            'message' => $message,
            'uid' => $userId,
            'role' => $userRole,
            'ip' => $ip,
        ]);
        $id = (int) $db->lastInsertId();

        // Every super admin: the bell and a phone notification (the message itself stays in Messages)
        $title = 'Login help';
        $body = "{$name} can't sign in and wrote to you";
        $admins = $db->query(
            "SELECT id FROM users WHERE role = 'super_admin' AND deleted_at IS NULL AND (is_active = 1 OR is_active IS NULL)"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $notify = $db->prepare(
            "INSERT INTO notifications (user_id, user_role, type, title, message, data) VALUES (?, 'super_admin', 'login_help', ?, ?, ?)"
        );
        foreach ($admins as $adminId) {
            try {
                $notify->execute([(int) $adminId, $title, $body, json_encode(['login_help_id' => $id])]);
                WebPushService::queue((int) $adminId, 'super_admin', $title, $body, '/admin/messages?tab=login-help', 'login-help-' . $id);
            } catch (\Throwable $e) {
                error_log('LoginHelp: could not notify super admin ' . $adminId . ': ' . $e->getMessage());
            }
        }

        $this->success(['id' => $id], 'Your message has been sent to the super admin.');
    }
}
