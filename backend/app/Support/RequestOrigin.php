<?php

declare(strict_types=1);

namespace eSpace\App\Support;

use eSpace\Config\Config;

/**
 * Cross-site request forgery guard: a request that changes something (POST, PUT, PATCH, DELETE)
 * must come from Tusome's own pages.
 *
 * The session cookie is SameSite=Strict on live, which stops other websites - but "same site"
 * includes every *.tusome.ug address (ai.tusome.ug runs on another server, by other people), and
 * on localhost the cookie is only Lax. Browsers put an Origin header on every such request, so it
 * says where the page that sent it lives; one from anywhere else is turned away. A request with no
 * Origin and no Referer is not from a web page (a script, curl, Student Voice's server) and has no
 * cookie riding along by accident, so it goes on to the normal sign-in checks.
 */
final class RequestOrigin
{
    private const CHANGES = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** null when the request may go on, otherwise why it was stopped */
    public static function check(): ?string
    {
        $allowed = array_filter([
            (string) Config::get('FRONTEND_URL', ''),
            (string) Config::get('APP_URL', ''),
        ]);
        $ok = self::allowed(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : null,
            isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : null,
            (string) ($_SERVER['HTTP_HOST'] ?? ''),
            $allowed,
            Config::get('APP_ENV') !== 'production'
        );
        return $ok ? null : 'This request came from another website, so it was stopped. Open Tusome directly and try again.';
    }

    /**
     * @param string[] $allowed other addresses Tusome's pages are served from (FRONTEND_URL, APP_URL)
     * @param bool $local also accept any localhost address (development: Vite runs on its own port)
     */
    public static function allowed(string $method, ?string $origin, ?string $referer, string $host, array $allowed, bool $local = false): bool
    {
        if (!in_array(strtoupper($method), self::CHANGES, true)) {
            return true;
        }
        // Origin first; very old browsers and some same-origin form posts only send a Referer
        $from = $origin !== null && $origin !== '' ? $origin : ($referer !== null && $referer !== '' ? $referer : null);
        if ($from === null) {
            return true;
        }
        // "null": a sandboxed frame, a file:// page or a redirect chain - never one of ours
        $where = self::hostOf($from);
        if ($where === null) {
            return false;
        }
        if ($host !== '' && $where === strtolower($host)) {
            return true;
        }
        foreach ($allowed as $url) {
            if (self::hostOf($url) === $where) {
                return true;
            }
        }
        return $local && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $where) === 1;
    }

    /** "https://tusome.ug/x" -> "tusome.ug", "http://localhost:3000" -> "localhost:3000" */
    private static function hostOf(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower($parts['host']);
        return isset($parts['port']) ? $host . ':' . $parts['port'] : $host;
    }
}
