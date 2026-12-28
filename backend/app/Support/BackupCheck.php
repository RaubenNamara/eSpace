<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/** Checking database backups (scripts/verify_backups.php). */
final class BackupCheck
{
    /** The newest YYYY-MM-DD folder under $base, or null */
    public static function newestNight(string $base): ?string
    {
        $dirs = glob(rtrim($base, '/\\') . '/20[0-9][0-9]-[0-9][0-9]-[0-9][0-9]', GLOB_ONLYDIR) ?: [];
        sort($dirs);
        return $dirs ? (string) end($dirs) : null;
    }

    /**
     * A gzipped mysqldump is whole: it reads to the end without a gzip error and its last lines
     * have mysqldump's "-- Dump completed".
     *
     * @return array{ok: bool, message: string}
     */
    public static function gzipDump(string $file): array
    {
        if (filesize($file) < 1024) {
            return ['ok' => false, 'message' => 'the file is nearly empty'];
        }
        $h = @gzopen($file, 'rb');
        if (!$h) {
            return ['ok' => false, 'message' => 'not a gzip file'];
        }
        $tail = '';
        $bytes = 0;
        while (!gzeof($h)) {
            $chunk = gzread($h, 1 << 20);
            if ($chunk === false) {
                gzclose($h);
                return ['ok' => false, 'message' => 'the gzip data is broken'];
            }
            if ($chunk === '') {
                break;
            }
            $bytes += strlen($chunk);
            $tail = substr($tail . $chunk, -4096);
        }
        gzclose($h);
        if ($bytes === 0) {
            return ['ok' => false, 'message' => 'it holds nothing'];
        }
        if (!str_contains($tail, '-- Dump completed')) {
            return ['ok' => false, 'message' => 'the dump stops part-way (no "Dump completed" at the end)'];
        }
        return ['ok' => true, 'message' => 'whole'];
    }

    /**
     * Loads a gzipped dump into a scratch database with the mysql client (login in a private
     * option file, never on the command line) and counts its tables.
     *
     * @return array{ok: bool, message: string, tables: int}
     */
    public static function restore(string $file, string $database): array
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            return ['ok' => false, 'message' => 'a scratch database name has only letters, digits and _', 'tables' => 0];
        }
        $home = (string) \eSpace\Config\Config::get('DB_NAME');
        if ($database === $home || $database === (string) \eSpace\Config\Config::get('PLATFORM_DB_NAME')) {
            return ['ok' => false, 'message' => 'that is a live database, not a scratch one', 'tables' => 0];
        }
        $cnf = tempnam(sys_get_temp_dir(), 'tsm');
        chmod($cnf, 0600);
        file_put_contents($cnf, sprintf(
            "[client]\nhost=%s\nport=%s\nuser=%s\npassword=\"%s\"\n",
            \eSpace\Config\Config::get('DB_HOST') ?: 'localhost',
            \eSpace\Config\Config::get('DB_PORT') ?: '3306',
            \eSpace\Config\Config::get('DB_USER'),
            str_replace('"', '\\"', (string) \eSpace\Config\Config::get('DB_PASS'))
        ));
        try {
            $cmd = 'gzip -dc ' . escapeshellarg($file) . ' | mysql --defaults-extra-file=' . escapeshellarg($cnf) . ' ' . escapeshellarg($database) . ' 2>&1';
            exec($cmd, $output, $code);
            if ($code !== 0) {
                return ['ok' => false, 'message' => mb_substr(implode(' ', $output), 0, 200) ?: "mysql stopped ({$code})", 'tables' => 0];
            }
            $count = [];
            exec('mysql --defaults-extra-file=' . escapeshellarg($cnf) . ' -N -B -e ' . escapeshellarg("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$database}'") . ' 2>&1', $count, $code);
            $tables = (int) ($count[0] ?? 0);
            return $code === 0 && $tables > 0
                ? ['ok' => true, 'message' => 'restored', 'tables' => $tables]
                : ['ok' => false, 'message' => 'no tables after loading it', 'tables' => 0];
        } finally {
            @unlink($cnf);
        }
    }
}
