<?php

declare(strict_types=1);

namespace eSpace\App\Controllers\Integrations;

use eSpace\App\Controllers\Controller;
use eSpace\App\Support\Tenant;
use eSpace\Config\Config;
use eSpace\Config\Database;

/**
 * Sign-in hand-off to Tusome AI (the school's separate AI service).
 *
 * GET /api/integrations/tusome-ai/sso[?embed=1][&to=tutor]
 *     A signed-in person opens this link; they are sent on to Tusome AI with a short-lived signed
 *     pass saying who they are: school code, role, id and name. Nothing else (no contacts, marks
 *     or password). Tusome AI checks the signature with the same secret, so the pass cannot be
 *     forged, and it expires after 2 minutes and works once.
 *
 * Off unless TUSOME_AI_SSO_SECRET (32+ characters) and TUSOME_AI_URL are set in backend/.env; then
 * a plain 404. The person is always sent to TUSOME_AI_URL, never to an address in the request, so
 * the link cannot be used to hand a pass to another site. Not while an admin is "logged in as"
 * someone: the pass would carry the other person's identity.
 */
class TusomeAiController extends Controller
{
    private const ROLES = ['student', 'teacher', 'hod', 'admin', 'super_admin'];

    public function sso(): void
    {
        $secret = (string) Config::get('TUSOME_AI_SSO_SECRET', '');
        $target = rtrim((string) Config::get('TUSOME_AI_URL', ''), '/');
        if (strlen($secret) < 32 || $target === '') {
            $this->notFound('Not found');
            return;
        }
        header('Cache-Control: no-store');
        // embed=1: opened inside Tusome's own page (frontend pages/TusomeAi.vue); Tusome AI then
        // hides its own header. Only this flag is passed on, never an address.
        // to=tutor opens the tutor panel beside Tusome's eNotes and eLibrary readers
        // (frontend components/tusomeAi/AiTutorDrawer.vue). Fixed values only, never an address.
        $params = [];
        if ($this->query('embed', '') === '1') {
            $params['embed'] = '1';
        }
        if ($this->query('to', '') === 'tutor') {
            $params['to'] = 'tutor';
        }
        // Tusome's light or dark theme, so Tusome AI opens in the same colours.
        if (in_array($this->query('theme', ''), ['dark', 'light'], true)) {
            $params['theme'] = $this->query('theme', '');
        }
        $landing = $target . '/sso' . ($params ? '?' . http_build_query($params) : '');
        if (!$this->isAuthenticated()) {
            // Not signed in to Tusome: Tusome AI explains and links back here.
            header('Location: ' . $landing . '#error=signin', true, 302);
            exit;
        }
        if (!empty($_SESSION['impersonator'])) {
            header('Location: ' . $landing . '#error=impersonating', true, 302);
            exit;
        }
        $role = (string) $this->getCurrentUserRole();
        $id = (int) $this->getCurrentUserId();
        // An HOD who is also a teacher and has switched Tusome to their teacher side (as=teacher):
        // Tusome AI meets them as that teacher (Hekima AI), with the linked teacher account. Only
        // the teacher account this HOD is linked to in the session, never another.
        if ($this->query("as", "") === "teacher" && $role === "hod" && !empty($_SESSION["teacher_id"])) {
            $role = "teacher";
            $id = (int) $_SESSION["teacher_id"];
        }
        if (!in_array($role, self::ROLES, true)) {
            header('Location: ' . $landing . '#error=role', true, 302);
            exit;
        }

        self::sendWithPass($landing, $secret, Tenant::sessionCode() ?? Tenant::homeCode(), $role, $id, $this->displayName($role, $id));
    }

    /**
     * Sends the browser to Tusome AI with a signed pass (2 minutes, one use). Also used by the
     * developer portal (DevPortalController::tusomeAi), whose passes say school "devportal" and role
     * "dev_admin": Tusome AI gives its AI Dashboard to those only, never to a school's admins.
     */
    public static function sendWithPass(string $landing, string $secret, string $school, string $role, int $id, string $name): void
    {
        $payload = [
            'v' => 1,
            'school' => $school,
            'role' => $role,
            'id' => $id,
            'name' => $name,
            'iat' => time(),
            'exp' => time() + 120,
            'nonce' => bin2hex(random_bytes(16)),
        ];
        $body = self::b64(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $sig = self::b64(hash_hmac('sha256', $body, $secret, true));
        // In the fragment (#), so the pass is not sent to any server or written to access logs.
        header('Location: ' . $landing . '#t=' . $body . '.' . $sig, true, 302);
        exit;
    }

    private function displayName(string $role, int $id): string
    {
        $table = ['student' => 'students', 'teacher' => 'teachers', 'hod' => 'hods'][$role] ?? null;
        $db = Database::getInstance();
        if ($table !== null) {
            $stmt = $db->prepare(
                "SELECT TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) AS n, username
                 FROM {$table} WHERE id = :id"
            );
        } else {
            $stmt = $db->prepare('SELECT username AS n, username FROM users WHERE id = :id');
        }
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        return (string) (($row['n'] ?? '') !== '' ? $row['n'] : ($row['username'] ?? 'Tusome user'));
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
