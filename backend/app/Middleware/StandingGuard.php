<?php

declare(strict_types=1);

namespace eSpace\App\Middleware;

use eSpace\App\Services\PromotionService;

/**
 * A grayed learner (finished S.4 or S.6, or left the school: students.standing) still signs in
 * and reads everything from their years here, but changes nothing: no handing in, no chat, no
 * notes. Run before every request (public/index.php). Signing in and out, and changing their own
 * password, still work. Only writes are checked, and the standing is read fresh each time, so an
 * admin putting a learner back in a class takes effect at once.
 */
final class StandingGuard
{
    private const ALLOWED = [
        '#^/api/auth/#',
    ];

    /** The message to stop the request with, or null to let it through */
    public static function check(): ?string
    {
        if (($_SESSION['role'] ?? null) !== 'student' || empty($_SESSION['user_id'])) {
            return null;
        }
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return null;
        }
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $at = strpos($path, '/api/');
        $path = $at === false ? $path : substr($path, $at);
        foreach (self::ALLOWED as $re) {
            if (preg_match($re, $path)) {
                return null;
            }
        }
        try {
            $db = \eSpace\Config\Database::getInstance();
            if (!PromotionService::hasStanding($db)) {
                return null;
            }
            $stmt = $db->prepare('SELECT standing FROM students WHERE id = ?');
            $stmt->execute([(int) $_SESSION['user_id']]);
            $standing = (string) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return null;
        }
        return self::messageFor($standing);
    }

    public static function messageFor(string $standing): ?string
    {
        return match ($standing) {
            'completed_o' => 'You have finished S.4, so your account is read-only. You can still open all your work. Once the school puts you in S.5, you can hand in work again.',
            'completed_a' => 'You have finished S.6, so your account is read-only. You can still open all your work from your years here.',
            'left' => 'Your account is read-only because the school has you as having left. You can still open all your work from your time here.',
            default => null,
        };
    }
}
