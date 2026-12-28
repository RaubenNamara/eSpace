<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/** Reading a PHP error log for the watchdog (scripts/watchdog.php): what is new, what is serious. */
final class LogWatch
{
    /** read at most this much new log per run, so a flood cannot exhaust memory */
    private const MAX_BYTES = 4 * 1024 * 1024;

    /**
     * Lines added since $offset. The first run ($offset -1) starts at the end, so old errors do not
     * raise an alert; a log that was rotated (new inode, or shorter than before) is read from the start.
     *
     * @return array{lines: string[], offset: int, inode: int}
     */
    public static function readNew(string $file, int $offset, int $inode): array
    {
        clearstatcache(true, $file);
        $size = (int) @filesize($file);
        $nowInode = (int) @fileinode($file);
        if ($offset < 0) {
            return ['lines' => [], 'offset' => $size, 'inode' => $nowInode];
        }
        if (($inode && $nowInode && $inode !== $nowInode) || $size < $offset) {
            $offset = 0;
        }
        if ($size - $offset > self::MAX_BYTES) {
            $offset = $size - self::MAX_BYTES;
        }
        $h = @fopen($file, 'rb');
        if (!$h) {
            return ['lines' => [], 'offset' => $offset, 'inode' => $nowInode];
        }
        fseek($h, $offset);
        $chunk = (string) stream_get_contents($h);
        fclose($h);
        // keep a half-written last line for the next run
        $end = strrpos($chunk, "\n");
        if ($end === false) {
            return ['lines' => [], 'offset' => $offset, 'inode' => $nowInode];
        }
        $lines = explode("\n", substr($chunk, 0, $end));
        return ['lines' => array_values(array_filter($lines, fn ($l) => trim($l) !== '')), 'offset' => $offset + $end + 1, 'inode' => $nowInode];
    }

    /** @param string[] $lines @return string[] */
    public static function serious(array $lines): array
    {
        return array_values(array_filter($lines, fn ($l) => (bool) preg_match('/PHP (Fatal error|Parse error)|Uncaught |Allowed memory size|Maximum execution time/', $l)));
    }

    /**
     * The commonest messages, with dates, numbers and paths' line numbers taken out so the same
     * error counts once.
     *
     * @param string[] $lines
     * @return array<string, int>
     */
    public static function commonest(array $lines, int $n): array
    {
        $counts = [];
        foreach ($lines as $l) {
            $key = preg_replace('/^\[[^\]]*\]\s*/', '', $l);
            $key = preg_replace('/:\d+\b/', ':N', (string) $key);
            $key = mb_substr(trim((string) $key), 0, 160);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        arsort($counts);
        return array_slice($counts, 0, $n, true);
    }
}
