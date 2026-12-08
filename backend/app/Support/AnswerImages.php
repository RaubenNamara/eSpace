<?php

declare(strict_types=1);

namespace eSpace\App\Support;

use eSpace\App\Services\AnswerFileRotation;

/**
 * A light copy of a learner's handed-in photo for showing on screen.
 *
 * Phone photos come in at about 4000 x 3000 pixels (2-5 MB). Shown at full size they take long to
 * download and, drawn under the marking layers, use a great deal of memory - a phone could take a
 * minute to show one. The copy is at most VIEW_SIZE pixels on its long side, WebP, and already
 * turned the way people see the photo (a phone's "show it this way" note is applied), so it looks
 * exactly like the original on screen and every mark (kept as fractions of the picture) sits in the
 * same place. The original stays as it was, for downloading.
 *
 * Copies are made the first time a photo is shown (file.php, ?v=view) and kept in backend/storage,
 * which the web cannot reach directly: they are only served after the access check on the
 * original. A copy is named after its original, which never changes content (a turned photo gets
 * a new name).
 */
class AnswerImages
{
    public const VIEW_SIZE = 1600;
    private const QUALITY = 82;
    /** larger photos are not shrunk here (decoding them could run past PHP's memory limit) */
    private const MAX_PIXELS = 36_000_000;

    private static function dir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/answer-images';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** "assignment_submissions/answer_....jpg" (a learner's photo), else null */
    private static function name(string $rel): ?string
    {
        if (!preg_match('#^assignment_submissions/([A-Za-z0-9][A-Za-z0-9._-]*)\.(jpe?g|png|webp)$#i', $rel, $m)) {
            return null;
        }
        return $m[1];
    }

    /**
     * The light copy of the photo at uploads/$rel, made if missing; null when there is nothing to
     * gain (not a photo, already small and upright) or it can't be made - show the original then.
     */
    public static function viewFile(string $rel, string $original): ?string
    {
        $name = self::name($rel);
        if ($name === null || !is_file($original)) {
            return null;
        }
        $copy = self::dir() . '/' . $name . '.webp';
        if (is_file($copy)) {
            return $copy;
        }

        $info = @getimagesize($original);
        if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $orientation = ($ext === 'jpg' || $ext === 'jpeg') ? AnswerFileRotation::jpegOrientation($original) : 1;
        if (max($info[0], $info[1]) <= self::VIEW_SIZE && $orientation === 1 && filesize($original) < 600 * 1024) {
            return null; // already light
        }

        $img = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($original),
            'png' => @imagecreatefrompng($original),
            'webp' => @imagecreatefromwebp($original),
            default => false,
        };
        if (!$img) {
            return null;
        }
        $img = AnswerFileRotation::applyOrientation($img, $orientation);
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::VIEW_SIZE / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));
        if ($scale < 1) {
            $small = imagecreatetruecolor($tw, $th);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
            $img = $small;
        }
        // written beside, then moved into place, so a half-written copy is never served
        $tmp = $copy . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (!@imagewebp($img, $tmp, self::QUALITY) || !@rename($tmp, $copy)) {
            @unlink($tmp);
            return null;
        }
        return $copy;
    }

    /** Remove the copy of a photo that is gone (turned or replaced) - $url is "/uploads/..." */
    public static function forget(string $url): void
    {
        $name = self::name(ltrim(preg_replace('#^/uploads/#', '', $url), '/'));
        if ($name !== null) {
            @unlink(self::dir() . '/' . $name . '.webp');
        }
    }
}
