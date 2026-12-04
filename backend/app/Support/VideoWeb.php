<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * A light web copy of every uploaded video, so it starts playing at once instead of after a long
 * download. Phone recordings are often full HD at a high bitrate (and .mov), more than the school's
 * connection can stream; the copy is H.264 MP4, at most 720 pixels high, about 1.5 Mbps, with its
 * index at the front, plus a cover picture. uploads/videos/web/<name>.mp4 and .jpg sit beside the
 * original, which is kept. public/file.php serves the copy at the original's address once it
 * exists, so no link anywhere changes.
 *
 * Made in the background after an upload (queue()), and for videos already there by
 *   php app/Cli/video-web.php all
 * Needs ffmpeg (FFMPEG_PATH, ~/opt/ffmpeg/ffmpeg or on the PATH); without it nothing changes.
 */
final class VideoWeb
{
    private const EXTENSIONS = ['mp4', 'mov', 'webm', 'ogv', 'm4v'];

    /** the folder of uploaded videos */
    public static function dir(): string
    {
        return dirname(__DIR__, 2) . '/public/uploads/videos';
    }

    /** where a video's web copy goes (whether or not it exists yet) */
    public static function copyPath(string $original): string
    {
        return dirname($original) . '/web/' . pathinfo($original, PATHINFO_FILENAME) . '.mp4';
    }

    /** where a video's cover picture goes */
    public static function posterPath(string $original): string
    {
        return dirname($original) . '/web/' . pathinfo($original, PATHINFO_FILENAME) . '.jpg';
    }

    /** the web copy to send instead of the original, or null to send the original */
    public static function readyCopy(string $original): ?string
    {
        $copy = self::copyPath($original);
        return is_file($copy) && filesize($copy) > 0 ? $copy : null;
    }

    public static function isVideo(string $file): bool
    {
        return in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * Make the copy and the cover now (slow: seconds to minutes). Returns true when the copy is
     * there afterwards. A copy that would not be smaller than an already web-ready MP4 is not kept.
     */
    public static function make(string $original): bool
    {
        $ffmpeg = ENoteImages::ffmpeg();
        if (!$ffmpeg || !function_exists('proc_open') || !is_file($original) || !self::isVideo($original)) {
            return false;
        }
        $copy = self::copyPath($original);
        if (is_file($copy) && filesize($copy) > 0) {
            return true;
        }
        @mkdir(dirname($copy), 0755, true);

        // the cover: a frame two seconds in (or the first, for a very short clip)
        $poster = self::posterPath($original);
        if (!is_file($poster)) {
            self::run([$ffmpeg, '-y', '-loglevel', 'error', '-ss', '2', '-i', $original, '-frames:v', '1', '-vf', 'scale=-2:min(480\,ih)', '-q:v', '4', $poster])
                || self::run([$ffmpeg, '-y', '-loglevel', 'error', '-i', $original, '-frames:v', '1', '-vf', 'scale=-2:min(480\,ih)', '-q:v', '4', $poster]);
        }

        // written beside, then moved in, so a half-made copy is never served
        $tmp = $copy . '.' . getmypid() . '.part.mp4';
        $ok = self::run([
            $ffmpeg, '-y', '-loglevel', 'error', '-i', $original,
            '-map', '0:v:0', '-map', '0:a:0?',
            '-vf', 'scale=-2:min(720\,ih),format=yuv420p',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '27', '-maxrate', '1500k', '-bufsize', '3000k',
            '-profile:v', 'main', '-c:a', 'aac', '-b:a', '96k', '-ac', '2',
            '-movflags', '+faststart', $tmp,
        ]);
        if (!$ok || !is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            return false;
        }
        // an MP4 that was already small: keep the original (served as it is)
        if (strtolower(pathinfo($original, PATHINFO_EXTENSION)) === 'mp4' && filesize($tmp) >= filesize($original)) {
            @unlink($tmp);
            return false;
        }
        return @rename($tmp, $copy);
    }

    /** Make the copy in the background, so the upload answers at once (Linux; elsewhere nothing) */
    public static function queue(string $original): void
    {
        if (PHP_OS_FAMILY === 'Windows' || !function_exists('exec') || !ENoteImages::ffmpeg()) {
            return;
        }
        $php = PHP_BINDIR . '/php';
        if (!is_executable($php)) {
            $php = 'php';
        }
        $cli = dirname(__DIR__) . '/Cli/video-web.php';
        @exec('nohup nice -n 15 ' . escapeshellarg($php) . ' ' . escapeshellarg($cli) . ' ' . escapeshellarg($original) . ' > /dev/null 2>&1 &');
    }

    /** @param list<string> $cmd */
    private static function run(array $cmd): bool
    {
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
        if ($code !== 0) {
            error_log('[video web] ffmpeg failed: ' . substr((string) $err, 0, 300));
            return false;
        }
        return true;
    }
}
