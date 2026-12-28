<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * A browser's own id: a random long-lived cookie, set at sign-in and when work is handed in. It
 * tells one device from another where an address cannot (a whole school often shares one
 * address). Used only by the exam fairness checks: one device handing in for several learners, or
 * a learner signed in on another device during an attempt. It carries nothing about the person.
 */
final class DeviceId
{
    public const COOKIE = 'tusome_device';

    public static function get(): string
    {
        $id = (string) ($_COOKIE[self::COOKIE] ?? '');
        if (preg_match('/^[a-f0-9]{32}$/', $id)) {
            return $id;
        }
        $id = bin2hex(random_bytes(16));
        $_COOKIE[self::COOKIE] = $id;
        if (!headers_sent()) {
            setcookie(self::COOKIE, $id, [
                'expires' => time() + 5 * 365 * 86400,
                'path' => '/',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
                    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        return $id;
    }
}
