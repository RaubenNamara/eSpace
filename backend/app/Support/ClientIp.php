<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * The visitor's IP address, for sign-in logs and the login limits.
 *
 * Only REMOTE_ADDR: X-Forwarded-For and Client-IP are headers the caller writes, so anyone could
 * claim any address (and dodge the per-address limits, or put a stranger's address in the log).
 * Live sits behind Cloudflare and the server already puts the visitor's real address in
 * REMOTE_ADDR (the access logs show visitors' addresses, not Cloudflare's) - see docs/security.md.
 */
final class ClientIp
{
    public static function get(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}
