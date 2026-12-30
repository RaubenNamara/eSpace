<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * "Is someone ringing me?" - asked every few seconds by every open Tusome tab where calls are on,
 * so it must cost next to nothing. While a call rings, a small file named by the callee's secret
 * key exists in storage/rings; public/index.php answers GET /api/ring?k=<key> from that alone,
 * before the session, the database or the autoloader. The answer is only yes or no: who is calling
 * is told by /api/calls/state, which checks the sign-in as usual.
 *
 * This file must stay usable on its own (no other class).
 */
final class RingFlag
{
    /** a flag older than this is a leftover */
    private const LIFE = 60;

    private static function dir(): string
    {
        return dirname(__DIR__, 2) . '/storage/rings';
    }

    private static function file(string $key): ?string
    {
        return preg_match('/^[a-f0-9]{40}$/', $key) ? self::dir() . '/' . $key : null;
    }

    public static function isRinging(string $key): bool
    {
        $f = self::file($key);
        return $f !== null && is_file($f) && time() - (int) @filemtime($f) < self::LIFE;
    }

    public static function set(string $key): void
    {
        $f = self::file($key);
        if ($f === null) {
            return;
        }
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0755, true);
        }
        @touch($f);
        clearstatcache(true, $f);
    }

    public static function clear(string $key): void
    {
        $f = self::file($key);
        if ($f !== null && is_file($f)) {
            @unlink($f);
        }
    }
}
