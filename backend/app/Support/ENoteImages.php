<?php

declare(strict_types=1);

namespace eSpace\App\Support;

use eSpace\Config\Config;

/**
 * Fast eNote pictures. For every picture in an eNote (an upload under uploads/enotes, or a picture a
 * teacher linked from another website, which is fetched once into uploads/enotes/web) this makes:
 *   - WebP copies at a few widths (WIDTHS, never wider than the picture), so a phone gets a small
 *     file and a big screen a sharp one - PNG photos and screenshots shrink by most of their size
 *   - a tiny blurred preview (a data: URI of ~300 bytes) shown in the picture's place at once
 *   - for an animated GIF: a looping MP4 (often a tenth of the GIF) and a still first frame, when
 *     ffmpeg is there (FFMPEG_PATH, ~/opt/ffmpeg/ffmpeg or on the PATH); otherwise the GIF itself
 * All of it is kept in uploads/enotes/fast next to a small .json of the picture's facts, made once
 * (on upload, by scripts/enote_images_prepare.php, or the first time a reader needs it).
 * The originals are never changed, and nothing in the eNote's saved content is rewritten.
 */
final class ENoteImages
{
    public const WIDTHS = [480, 960, 1600];
    private const PREVIEW_WIDTH = 16;
    private const WEBP_QUALITY = 80;
    private const REMOTE_MAX_BYTES = 15 * 1024 * 1024;
    /** a picture that failed to come from another website is tried again after this */
    private const REMOTE_RETRY_SECONDS = 86400;

    public static function enotesDir(): string
    {
        return dirname(__DIR__, 2) . '/public/uploads/enotes';
    }

    private static function fastDir(): string
    {
        $dir = self::enotesDir() . '/fast';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /** "enote_x.png" or "web/<sha1>.gif" - anything else is refused */
    public static function validRel(string $rel): bool
    {
        return (bool) preg_match('#^(web/)?[A-Za-z0-9][A-Za-z0-9._-]*\.(png|jpe?g|gif|webp)$#i', $rel)
            && !str_contains($rel, '..');
    }

    private static function flat(string $rel): string
    {
        return str_replace('/', '__', $rel);
    }

    /**
     * The picture's facts, made the first time: w, h, alpha, ph (the blurred preview), widths (the
     * WebP copies there are), video (an MP4 of an animated GIF). Null when the file isn't a picture
     * or there is no time left before $deadline (microtime) to make them.
     */
    public static function meta(string $rel, float $deadline = INF): ?array
    {
        if (!self::validRel($rel)) {
            return null;
        }
        $src = self::enotesDir() . '/' . $rel;
        if (!is_file($src)) {
            return null;
        }
        $json = self::fastDir() . '/' . self::flat($rel) . '.json';
        if (is_file($json) && filemtime($json) >= filemtime($src)) {
            $m = json_decode((string) file_get_contents($json), true);
            // facts from before 'anim' was kept: a moving picture taken for a still one is made again
            if (is_array($m) && (isset($m['anim']) || !empty($m['video']) || empty($m['widths']))) {
                return $m;
            }
            if (is_array($m) && !self::isAnimated($src)) {
                $m['anim'] = false;
                @file_put_contents($json, json_encode($m), LOCK_EX);
                return $m;
            }
        }
        if (microtime(true) > $deadline) {
            return null;
        }
        $m = self::make($rel, $src);
        if ($m) {
            @file_put_contents($json, json_encode($m), LOCK_EX);
        }
        return $m;
    }

    private static function make(string $rel, string $src): ?array
    {
        if (!extension_loaded('gd')) {
            return null;
        }
        @ini_set('memory_limit', '512M');
        $info = @getimagesize($src);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return null;
        }
        [$w, $h] = [(int) $info[0], (int) $info[1]];
        $mime = (string) ($info['mime'] ?? '');
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($src),
            'image/png' => @imagecreatefrompng($src),
            'image/gif' => @imagecreatefromgif($src), // its first frame
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
            default => false,
        };
        if (!$img) {
            return null;
        }
        if (!imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        imagealphablending($img, false);
        imagesavealpha($img, true);

        $base = self::fastDir() . '/' . self::flat($rel);
        $animated = $mime !== 'image/jpeg' && self::isAnimated($src);
        $meta = ['w' => $w, 'h' => $h, 'alpha' => $mime !== 'image/jpeg', 'ph' => self::preview($img, $w, $h), 'widths' => [], 'video' => false, 'anim' => $animated];

        if ($animated) {
            // the moving picture as a looping video, and its first frame to show until it plays
            if ($mime === 'image/gif' && self::gifToMp4($src, $base . '.mp4')) {
                $meta['video'] = true;
                imagewebp($img, $base . '.poster.webp', self::WEBP_QUALITY);
            }
        } elseif (function_exists('imagewebp')) {
            $widths = array_values(array_filter(self::WIDTHS, fn ($x) => $x < $w));
            $widths[] = min($w, max(self::WIDTHS));
            foreach (array_unique($widths) as $tw) {
                $out = $base . ".w{$tw}.webp";
                $ok = $tw === $w ? imagewebp($img, $out, self::WEBP_QUALITY) : self::scaledWebp($img, $w, $h, $tw, $out);
                if ($ok && is_file($out)) {
                    $meta['widths'][] = $tw;
                }
            }
            // a copy no smaller than the original isn't worth it (an already small JPEG)
            if (count($meta['widths']) === 1 && filesize($base . ".w{$meta['widths'][0]}.webp") >= filesize($src)) {
                @unlink($base . ".w{$meta['widths'][0]}.webp");
                $meta['widths'] = [];
            }
        }
        imagedestroy($img);
        return $meta;
    }

    private static function scaledWebp(\GdImage $img, int $w, int $h, int $tw, string $out): bool
    {
        $th = max(1, (int) round($h * $tw / $w));
        $dst = imagecreatetruecolor($tw, $th);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
        $ok = imagewebp($dst, $out, self::WEBP_QUALITY);
        imagedestroy($dst);
        return $ok;
    }

    /** the picture at 16 px wide, as a data: URI - stretched over the picture's place it's a soft blur */
    private static function preview(\GdImage $img, int $w, int $h): ?string
    {
        if (!function_exists('imagewebp')) {
            return null;
        }
        $pw = min(self::PREVIEW_WIDTH, $w);
        $ph = max(1, min(self::PREVIEW_WIDTH * 2, (int) round($h * $pw / $w)));
        $dst = imagecreatetruecolor($pw, $ph);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $pw, $ph, $w, $h);
        ob_start();
        imagewebp($dst, null, 40);
        $bytes = (string) ob_get_clean();
        imagedestroy($dst);
        return $bytes !== '' ? 'data:image/webp;base64,' . base64_encode($bytes) : null;
    }

    /**
     * Whether a picture moves: a GIF of more than one frame, or an animated WebP or PNG (what many
     * websites really give for a "GIF"). A copy of one would be its first frame, standing still.
     */
    public static function isAnimated(string $file): bool
    {
        $d = (string) @file_get_contents($file);
        if (str_starts_with($d, 'RIFF') && substr($d, 8, 4) === 'WEBP') {
            return substr($d, 12, 4) === 'VP8X' && (ord($d[20] ?? "\0") & 0x02) !== 0;
        }
        if (str_starts_with($d, "\x89PNG")) {
            $at = strpos($d, 'acTL');
            return $at !== false && $at < (strpos($d, 'IDAT') ?: 0);
        }
        return str_starts_with($d, 'GIF8') && self::gifFrames($d) > 1;
    }

    /** Frames in a GIF, counted block by block (stops at the second) */
    private static function gifFrames(string $d): int
    {
        $n = strlen($d);
        $palette = fn (int $flags): int => $flags & 0x80 ? 3 * (2 << ($flags & 7)) : 0;
        if ($n < 13) {
            return 0;
        }
        $i = 13 + $palette(ord($d[10]));
        $frames = 0;
        while ($i < $n && $frames < 2) {
            $block = ord($d[$i]);
            if ($block === 0x2C) { // a picture: its place, its colours, then its data
                if ($i + 10 >= $n) {
                    break;
                }
                $frames++;
                $i += 11 + $palette(ord($d[$i + 9]));
            } elseif ($block === 0x21) { // an extension (delay, loop, comment)
                $i += 2;
            } else {
                break; // the end
            }
            while ($i < $n && ($size = ord($d[$i])) > 0) {
                $i += $size + 1;
            }
            $i++;
        }
        return $frames;
    }

    public static function ffmpeg(): ?string
    {
        $configured = trim((string) Config::get('FFMPEG_PATH', ''));
        $candidates = array_filter([$configured, (getenv('HOME') ?: '') . '/opt/ffmpeg/ffmpeg']);
        foreach ($candidates as $c) {
            if (is_file($c) && (PHP_OS_FAMILY === 'Windows' || is_executable($c))) {
                return $c;
            }
        }
        if (PHP_OS_FAMILY !== 'Windows' && function_exists('shell_exec')) {
            $found = trim((string) @shell_exec('command -v ffmpeg 2>/dev/null'));
            if ($found !== '') {
                return $found;
            }
        }
        return null;
    }

    private static function gifToMp4(string $gif, string $mp4): bool
    {
        $ffmpeg = self::ffmpeg();
        if (!$ffmpeg || !function_exists('proc_open')) {
            return false;
        }
        // H.264 in a plain MP4 plays everywhere; even sides (yuv420p needs them), no sound
        $cmd = [$ffmpeg, '-y', '-loglevel', 'error', '-i', $gif, '-movflags', '+faststart', '-pix_fmt', 'yuv420p',
            '-vf', 'scale=trunc(iw/2)*2:trunc(ih/2)*2', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '28', '-an', $mp4];
        $p = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($p)) {
            return false;
        }
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($p);
        if ($code !== 0 || !is_file($mp4) || filesize($mp4) === 0) {
            error_log('[enote images] gif to mp4 failed: ' . substr((string) $err, 0, 300));
            @unlink($mp4);
            return false;
        }
        // a video no smaller than the GIF isn't worth it
        if (filesize($mp4) >= filesize($gif)) {
            @unlink($mp4);
            return false;
        }
        return true;
    }

    /**
     * The file a reader asks for with ?v=: "w960" (a WebP copy), "mp4" or "poster" (an animated
     * GIF's video and first frame). Made if missing. Null when there is no such copy.
     */
    public static function variantFile(string $rel, string $v): ?string
    {
        if (!preg_match('/^(w\d{2,4}|mp4|poster)$/', $v)) {
            return null;
        }
        $m = self::meta($rel);
        if (!$m) {
            return null;
        }
        $base = self::fastDir() . '/' . self::flat($rel);
        if ($v === 'mp4' || $v === 'poster') {
            $f = $base . ($v === 'mp4' ? '.mp4' : '.poster.webp');
            return !empty($m['video']) && is_file($f) ? $f : null;
        }
        $width = (int) substr($v, 1);
        $f = $base . ".w{$width}.webp";
        return in_array($width, $m['widths'] ?? [], true) && is_file($f) ? $f : null;
    }

    // --- pictures linked from other websites ------------------------------------------------------

    /**
     * A picture on another website, fetched once into uploads/enotes/web: "web/<sha1>.<ext>", or
     * null (not a picture, not public, too big, or failed lately). Only public http(s) addresses
     * are fetched, and each redirect is checked again, so it can't be pointed at the school's own
     * network.
     */
    public static function fetchRemote(string $url, float $deadline = INF): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5));
        if (!preg_match('#^https?://#i', $url) || strlen($url) > 2000) {
            return null;
        }
        $sha = sha1($url);
        $webDir = self::enotesDir() . '/web';
        foreach (['png', 'jpg', 'gif', 'webp'] as $e) {
            if (is_file("$webDir/$sha.$e")) {
                return "web/$sha.$e";
            }
        }
        $failMark = self::fastDir() . "/remote-failed-$sha";
        if (is_file($failMark) && time() - filemtime($failMark) < self::REMOTE_RETRY_SECONDS) {
            return null;
        }
        if (microtime(true) > $deadline || !function_exists('curl_init')) {
            return null;
        }
        $body = self::download($url);
        $type = $body !== null ? (@getimagesizefromstring($body)['mime'] ?? '') : '';
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'][$type] ?? null;
        if ($ext === null) {
            @touch($failMark);
            return null;
        }
        if (!is_dir($webDir)) {
            @mkdir($webDir, 0755, true);
        }
        file_put_contents("$webDir/$sha.$ext", $body, LOCK_EX);
        return "web/$sha.$ext";
    }

    private static function download(string $url): ?string
    {
        for ($hop = 0; $hop < 4; $hop++) {
            $parts = parse_url($url);
            $host = $parts['host'] ?? '';
            $scheme = strtolower($parts['scheme'] ?? '');
            if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
                return null;
            }
            $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
            $ip = self::publicIp($host);
            if ($ip === null) {
                return null;
            }
            $buf = '';
            $tooBig = false;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                // connect to the address that was checked, not a second lookup that could differ
                CURLOPT_RESOLVE => ["$host:$port:$ip"],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; TusomeImageFetch/1.0)',
                CURLOPT_HTTPHEADER => ['Accept: image/*'],
                CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf, &$tooBig) {
                    $buf .= $chunk;
                    if (strlen($buf) > self::REMOTE_MAX_BYTES) {
                        $tooBig = true;
                        return 0; // stop
                    }
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            if ($tooBig) {
                return null;
            }
            if ($code >= 300 && $code < 400 && $next !== '') {
                $url = $next;
                continue;
            }
            return $code === 200 && $buf !== '' ? $buf : null;
        }
        return null;
    }

    private static function publicIp(string $host): ?string
    {
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
        if (!$ips) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
        }
        return $ips[0];
    }

    /** "/uploads/enotes/x.png" (any prefix, any query) -> "x.png"; a web address -> fetched; else null */
    public static function relFor(string $src, float $deadline = INF): ?string
    {
        $src = trim(html_entity_decode($src, ENT_QUOTES | ENT_HTML5));
        if (preg_match('#/uploads/enotes/((?:web/)?[A-Za-z0-9][A-Za-z0-9._-]*)(?:[?\#].*)?$#', $src, $m)) {
            return self::validRel($m[1]) ? $m[1] : null;
        }
        if (preg_match('#^https?://#i', $src)) {
            // our own site's address of an upload was handled above; anything else is another site's
            return self::fetchRemote($src, $deadline);
        }
        return null;
    }
}
