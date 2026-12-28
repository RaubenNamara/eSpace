<?php

declare(strict_types=1);

namespace eSpace\Config;

use PDO;

/**
 * Application Configuration
 * 
 * Centralized configuration management for the eSpace application.
 * Loads environment variables and provides configuration access.
 */

class Config
{
    private static array $config = [];
    private static bool $loaded = false;

    /**
     * Load configuration from environment file
     */
    public static function load(): void
    {
        if (self::$loaded) {
            return;
        }

        $envFile = __DIR__ . '/../.env';
        
        if (file_exists($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            
            foreach ($lines as $line) {
                // Skip comments
                if (str_starts_with(trim($line), '#')) {
                    continue;
                }

                // Parse key=value pairs
                if (strpos($line, '=') !== false) {
                    list($key, $value) = explode('=', $line, 2);
                    self::$config[trim($key)] = trim($value);
                }
            }
        }

        // Set default values for required config
        self::$config = array_merge([
            'DB_HOST' => 'localhost',
            'DB_PORT' => '3306',
            'DB_NAME' => 'espace',
            'DB_USER' => 'root',
            'DB_PASS' => '',
            'REDIS_HOST' => '127.0.0.1',
            'REDIS_PORT' => '6379',
            'REDIS_PASSWORD' => '',
            'REDIS_DB' => '0',
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://localhost/eSpace/backend/public',
            'APP_NAME' => 'Tusome',
            'FRONTEND_URL' => 'http://localhost:3000',
            'SESSION_LIFETIME' => '7200',
            'CSRF_TOKEN_NAME' => 'csrf_token',
            'STORAGE_PATH' => __DIR__ . '/../storage',
            'UPLOADS_PATH' => __DIR__ . '/../uploads',
            'MAX_UPLOAD_SIZE' => '52428800',
            'BBB_SERVER_URL' => '',
            'BBB_SECRET' => '',
            'ELEVENLABS_API_KEY' => '',
            'GEMINI_API_KEY' => '',
        ], self::$config);

        self::$loaded = true;
    }

    /**
     * Get configuration value
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();
        
        return self::$config[$key] ?? $default;
    }

    /**
     * Set configuration value (runtime only)
     */
    public static function set(string $key, mixed $value): void
    {
        self::load();
        self::$config[$key] = $value;
    }

    /**
     * Check if application is in debug mode
     */
    public static function isDebug(): bool
    {
        return self::get('APP_DEBUG') === 'true';
    }

    /**
     * Get database configuration
     */
    public static function getDatabaseConfig(bool $forThisSchool = true): array
    {
        self::load();

        // the server the database is on: the default one (DB_HOST...), or the school's own
        // (schools.db_server in the platform database, see databaseServer())
        $server = self::databaseServer($forThisSchool ? \eSpace\App\Support\Tenant::serverName() : null);

        return [
            'host' => $server['host'],
            'port' => $server['port'],
            // the signed-in school's own database (see Tenant); the home DB_NAME otherwise
            'database' => $forThisSchool ? \eSpace\App\Support\Tenant::databaseName() : self::get('DB_NAME'),
            'username' => $server['username'],
            'password' => $server['password'],
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'options' => self::pdoOptions(),
        ];
    }

    /**
     * Options for every PDO Tusome opens. DB_PERSISTENT=true keeps each PHP worker's connections
     * open between requests (PDO's own pooling, the only kind there is without a pooler such as
     * ProxySQL): no new MySQL login per request. Off unless set - see docs/database-scaling.md.
     */
    public static function pdoOptions(): array
    {
        self::load();
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (filter_var(self::get('DB_PERSISTENT', false), FILTER_VALIDATE_BOOLEAN)) {
            $options[PDO::ATTR_PERSISTENT] = true;
        }
        return $options;
    }

    /**
     * A database server's address and login. No name (or an unknown one): the default server,
     * DB_HOST / DB_PORT / DB_USER / DB_PASS. A name such as "east" reads DB_SERVER_EAST_HOST,
     * _PORT, _USER and _PASS, each falling back to the default's - so a school whose database
     * lives on another server names it in schools.db_server, and its login stays in .env.
     *
     * @return array{name: ?string, host: string, port: int, username: string, password: string}
     */
    public static function databaseServer(?string $name): array
    {
        self::load();
        $default = [
            'name' => null,
            'host' => (string) self::get('DB_HOST'),
            'port' => (int) self::get('DB_PORT', 3306),
            'username' => (string) self::get('DB_USER'),
            'password' => (string) self::get('DB_PASS'),
        ];
        $key = self::serverKey($name);
        if ($key === null || (string) self::get("DB_SERVER_{$key}_HOST", '') === '') {
            return $default;
        }
        return [
            'name' => $name,
            'host' => (string) self::get("DB_SERVER_{$key}_HOST"),
            'port' => (int) self::filled("DB_SERVER_{$key}_PORT", $default['port']),
            'username' => (string) self::filled("DB_SERVER_{$key}_USER", $default['username']),
            'password' => (string) self::filled("DB_SERVER_{$key}_PASS", $default['password']),
        ];
    }

    /**
     * The read replica of a server, or null when it has none: DB_READ_HOST (and _PORT, _USER,
     * _PASS) for the default server, DB_SERVER_<NAME>_READ_HOST for a named one. Login details
     * not given are the primary's.
     *
     * @return ?array{host: string, port: int, username: string, password: string}
     */
    public static function readServer(?string $name): ?array
    {
        self::load();
        $primary = self::databaseServer($name);
        $prefix = $primary['name'] === null ? 'DB_READ' : 'DB_SERVER_' . self::serverKey($primary['name']) . '_READ';
        $host = (string) self::filled("{$prefix}_HOST", '');
        if ($host === '') {
            return null;
        }
        return [
            'host' => $host,
            'port' => (int) self::filled("{$prefix}_PORT", $primary['port']),
            'username' => (string) self::filled("{$prefix}_USER", $primary['username']),
            'password' => (string) self::filled("{$prefix}_PASS", $primary['password']),
        ];
    }

    /** A setting, or $default when it is missing or empty ("DB_READ_USER=" means "not given") */
    private static function filled(string $key, mixed $default): mixed
    {
        $v = self::get($key);
        return $v === null || $v === '' ? $default : $v;
    }

    /** "east-1" -> "EAST_1"; null for no name or one that can't be an .env key */
    private static function serverKey(?string $name): ?string
    {
        $name = strtoupper(trim((string) $name));
        if ($name === '' || !preg_match('/^[A-Z0-9][A-Z0-9_-]{0,38}$/', $name)) {
            return null;
        }
        return str_replace('-', '_', $name);
    }

    /**
     * Get BigBlueButton configuration
     */
    public static function getBBBConfig(): array
    {
        self::load();

        return [
            'server_url' => rtrim(self::get('BBB_SERVER_URL'), '/'),
            'secret' => self::get('BBB_SECRET'),
        ];
    }

    /**
     * Get ElevenLabs configuration
     */
    public static function getElevenLabsConfig(): array
    {
        self::load();

        return [
            'api_key' => self::get('ELEVENLABS_API_KEY'),
        ];
    }

    /**
     * Get Gemini configuration
     */
    public static function getGeminiConfig(): array
    {
        self::load();

        return [
            'api_key' => self::get('GEMINI_API_KEY'),
        ];
    }

    /**
     * Get Redis configuration
     */
    public static function getRedisConfig(): array
    {
        self::load();
        
        return [
            'host' => self::get('REDIS_HOST'),
            'port' => (int) self::get('REDIS_PORT'),
            'password' => self::get('REDIS_PASSWORD') ?: null,
            'database' => (int) self::get('REDIS_DB'),
        ];
    }

    /**
     * Get storage path
     */
    public static function getStoragePath(string $path = ''): string
    {
        $basePath = self::get('STORAGE_PATH');
        return $basePath . ($path ? DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR) : '');
    }

    /**
     * Get uploads path
     */
    public static function getUploadsPath(string $path = ''): string
    {
        $basePath = self::get('UPLOADS_PATH');
        return $basePath . ($path ? DIRECTORY_SEPARATOR . ltrim($path, DIRECTORY_SEPARATOR) : '');
    }

    /**
     * Get maximum upload size in bytes
     */
    public static function getMaxUploadSize(): int
    {
        return (int) self::get('MAX_UPLOAD_SIZE');
    }
}
