<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * Recordings of voice calls, kept for 30 days and then deleted (Services\CallService decides who
 * may add to one or listen to one).
 *
 * They are the voices of children, so a file is never readable as it lies on the disk: each part
 * the browser sends is encrypted (AES-256-GCM) with a key made from the server's own secret, and
 * tied to its school, call and place in the recording. They are kept outside the public folder.
 * If APP_KEY changes, recordings made before can no longer be played.
 */
final class CallRecording
{
    public const DAYS = 30;
    /** one call: about 5 hours */
    public const MAX_BYTES = 60 * 1024 * 1024;
    public const MAX_PART = 2 * 1024 * 1024;

    public function __construct(private string $school, private string $secret, private ?string $root = null)
    {
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2) . '/storage/call-recordings';
    }

    private function file(int $callId): string
    {
        return ($this->root ?? self::root()) . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $this->school) . "/{$callId}.rec";
    }

    private function key(): string
    {
        return hash_hmac('sha256', 'call-recordings', $this->secret, true);
    }

    public function exists(int $callId): bool
    {
        return is_file($this->file($callId));
    }

    /** Delete it now. True when it is gone (also when there was none). */
    public function delete(int $callId): bool
    {
        $file = $this->file($callId);
        return !is_file($file) || @unlink($file);
    }

    /** Add the next part to the end. False when it could not be written. */
    public function append(int $callId, int $part, string $sound): bool
    {
        $file = $this->file($callId);
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0700, true) && !is_dir(dirname($file))) {
            return false;
        }
        $iv = random_bytes(12);
        $tag = '';
        $sealed = openssl_encrypt($sound, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, "{$this->school}|{$callId}|{$part}", 16);
        if ($sealed === false) {
            return false;
        }
        $frame = pack('N', strlen($sealed)) . $iv . $tag . $sealed;
        // the first part starts the file again, so a rebuilt school's reused call number never adds to an old one
        return @file_put_contents($file, $frame, ($part === 0 ? 0 : FILE_APPEND) | LOCK_EX) === strlen($frame);
    }

    /** The whole recording, or null when there is none or it can't be opened */
    public function read(int $callId): ?string
    {
        $data = $this->exists($callId) ? file_get_contents($this->file($callId)) : false;
        if ($data === false) {
            return null;
        }
        $out = '';
        for ($at = 0, $part = 0; $at + 32 <= strlen($data); $part++) {
            $size = unpack('N', substr($data, $at, 4))[1];
            $sound = openssl_decrypt(
                substr($data, $at + 32, $size), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA,
                substr($data, $at + 4, 12), substr($data, $at + 16, 16), "{$this->school}|{$callId}|{$part}"
            );
            if ($sound === false) {
                break; // a damaged end: what came before it still plays
            }
            $out .= $sound;
            $at += 32 + $size;
        }
        return $out === '' ? null : $out;
    }

    /**
     * Delete every school's recordings older than 30 days. Asked for by every Tusome that opens
     * and by the watchdog, and done at most once an hour, so it needs no job of its own.
     *
     * @return int how many were deleted
     */
    public static function purge(bool $now = false, ?string $root = null): int
    {
        $root ??= self::root();
        $marker = $root . '/.purged';
        if (!is_dir($root) || (!$now && is_file($marker) && filemtime($marker) > time() - 3600)) {
            return 0;
        }
        @touch($marker);
        $gone = 0;
        foreach (glob($root . '/*/*.rec') ?: [] as $file) {
            // last written when its call ended
            if (filemtime($file) < time() - self::DAYS * 86400 && @unlink($file)) {
                $gone++;
            }
        }
        return $gone;
    }
}
