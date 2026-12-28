<?php

declare(strict_types=1);

namespace eSpace\Config;

use PDO;
use PDOException;

/**
 * Database Connection Manager
 * 
 * Singleton pattern for managing database connections.
 * Provides PDO instance with secure configuration.
 */

class Database
{
    private static ?PDO $instance = null;
    private static array $config = [];
    /** When the main connection was last known to work (microtime) */
    private static float $lastUsed = 0.0;
    /** The read replica's connection for this request; false once it failed (the primary is used) */
    private static PDO|false|null $read = null;

    /**
     * A connection quiet for longer than this is checked (SELECT 1) before it is handed out, and
     * opened again if MySQL closed it ("MySQL server has gone away"). Only long-running scripts
     * get there: a web request never sits that long, so it no longer pays a round trip for a
     * check on every call (this was called about 220 places, and checked each time).
     */
    private const CHECK_AFTER_SECONDS = 30;

    /**
     * Get database instance (Singleton)
     * Reconnects if the connection has been lost (MySQL server has gone away)
     */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            self::connect();
        } elseif (microtime(true) - self::$lastUsed > self::CHECK_AFTER_SECONDS) {
            try {
                self::$instance->query('SELECT 1');
            } catch (\PDOException $e) {
                // Connection lost, reconnect
                self::$instance = null;
                self::connect();
            }
        }
        self::$lastUsed = microtime(true);

        return self::$instance;
    }

    /**
     * A connection for reading only, on this school's read replica when there is one
     * (DB_READ_HOST, see Config::readServer) - for heavy report pages that only read, and can show
     * data a few seconds old. Without a replica, or when it can't be reached, it is the main
     * connection, so callers never need to care. Never write through it.
     */
    public static function read(): PDO
    {
        if (self::$read instanceof PDO) {
            return self::$read;
        }
        if (self::$read === null) {
            $replica = Config::readServer(\eSpace\App\Support\Tenant::serverName());
            if ($replica !== null && !self::replicaResting($replica['host'])) {
                $database = \eSpace\App\Support\Tenant::databaseName();
                try {
                    // a replica that doesn't answer within 2 seconds is skipped, not waited on
                    self::$read = self::open($replica['host'], $replica['port'], $database, $replica['username'], $replica['password'], 2);
                    return self::$read;
                } catch (PDOException $e) {
                    // the replica is down: the primary is used, and the replica left alone a while
                    error_log('Read replica ' . $replica['host'] . ' could not be reached, using the primary: ' . $e->getMessage());
                    self::replicaResting($replica['host'], true);
                }
            }
            self::$read = false;
        }
        return self::getInstance();
    }

    /**
     * Establish database connection
     */
    private static function connect(): void
    {
        self::$config = Config::getDatabaseConfig();

        try {
            self::$instance = self::open(
                self::$config['host'],
                self::$config['port'],
                self::$config['database'],
                self::$config['username'],
                self::$config['password']
            );
            self::$lastUsed = microtime(true);
        } catch (PDOException $e) {
            if (Config::isDebug()) {
                throw new PDOException(
                    'Database Connection Failed: ' . $e->getMessage()
                );
            }
            throw new PDOException('Database Connection Failed');
        }
    }

    /**
     * A replica that failed is left alone for REPLICA_REST seconds, so every request in that time
     * goes straight to the primary instead of waiting on a dead server first. Kept in APCu, or a
     * small file in the temp folder where there is no APCu. $failed = true starts the rest.
     */
    private const REPLICA_REST = 30;

    private static function replicaResting(string $host, bool $failed = false): bool
    {
        $key = 'tusome-replica-down-' . md5($host);
        $apcu = function_exists('apcu_fetch') && filter_var(ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN);
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $key;
        if ($failed) {
            $apcu ? apcu_store($key, true, self::REPLICA_REST) : @touch($file);
            return true;
        }
        if ($apcu) {
            return apcu_fetch($key) === true;
        }
        return is_file($file) && time() - (int) @filemtime($file) < self::REPLICA_REST;
    }

    /** A connection set up the way Tusome expects (character set, SQL mode) */
    private static function open(string $host, int $port, string $database, string $username, string $password, ?int $timeout = null): PDO
    {
        $options = Config::pdoOptions();
        if ($timeout !== null) {
            $options[PDO::ATTR_TIMEOUT] = $timeout;
        }
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database),
            $username,
            $password,
            $options
        );

        // Set collation
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");

        // Pin the SQL mode so production behaves like local XAMPP. cPanel's MySQL enables
        // STRICT_TRANS_TABLES by default, which rejects the '' PDO binds for false/empty
        // values (e.g. shuffle_questions=false, open_at='') and turned every assignment
        // save into a 500 on the live server only.
        $pdo->exec("SET SESSION sql_mode = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");

        \eSpace\App\Support\Schema::remember($pdo, "{$host}:{$port}/{$database}");
        return $pdo;
    }

    /**
     * Close database connection
     */
    public static function close(): void
    {
        self::$instance = null;
        self::$read = null;
    }

    /**
     * Test database connection
     */
    public static function testConnection(): bool
    {
        try {
            self::getInstance();
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Begin transaction
     */
    public static function beginTransaction(): bool
    {
        return self::getInstance()->beginTransaction();
    }

    /**
     * Commit transaction
     */
    public static function commit(): bool
    {
        return self::getInstance()->commit();
    }

    /**
     * Rollback transaction
     */
    public static function rollback(): bool
    {
        return self::getInstance()->rollBack();
    }

    /**
     * Get last insert ID
     *
     * Deliberately does NOT go through getInstance() - its connection-health check runs a
     * `SELECT 1` on every call, and for PDO_MySQL that intervening query silently resets the
     * driver's tracked last-insert-id back to 0 (it reflects the most recent statement on the
     * connection, not specifically the most recent INSERT). Reading self::$instance directly
     * avoids that extra query so the real id from the INSERT just executed is returned. The
     * instance is always already connected here since an insert was just run through it.
     */
    public static function lastInsertId(): string|false
    {
        if (self::$instance === null) {
            self::connect();
        }

        return self::$instance->lastInsertId();
    }
}
