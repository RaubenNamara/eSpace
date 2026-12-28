<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * "Has this database got table X / column Y yet?" - asked by code that works both before and
 * after a database update. Asking MySQL (SHOW TABLES / SHOW COLUMNS) every request costs a round
 * trip each time, and a page could ask the same thing several times.
 *
 * Only a "yes" is kept: for the rest of the request, and between requests through APCu when the
 * server has it. A table or column that exists usually stays; when SchemaUpdater changes a database it calls
 * changed(), which drops everything kept for it. A "no" is asked
 * again every time, so the moment an update - or code that adds a missing column itself
 * (if (!hasColumn) ALTER TABLE) - adds it, the very next question sees it.
 */
final class Schema
{
    /** How long a shared "yes" is kept (seconds) */
    private const TTL = 86400;

    /** @var \WeakMap<\PDO, string>|null which database each connection is on, for the shared keys */
    private static ?\WeakMap $names = null;
    /** @var array<string, true> this request's "yes" answers, by database */
    private static array $seen = [];
    /** @var \WeakMap<\PDO, array<string, true>>|null the same for connections of unknown database */
    private static ?\WeakMap $seenOn = null;

    /** Note which database a connection is on (Database and Tenant call this when they connect) */
    public static function remember(\PDO $db, string $name): void
    {
        self::$names ??= new \WeakMap();
        self::$names[$db] = $name;
    }

    public static function hasTable(\PDO $db, string $table): bool
    {
        return self::ask($db, "t:{$table}", fn() => (bool) $db->query('SHOW TABLES LIKE ' . $db->quote($table))->fetchColumn());
    }

    public static function hasColumn(\PDO $db, string $table, string $column): bool
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return false;
        }
        return self::ask($db, "c:{$table}.{$column}", fn() => (bool) $db->query("SHOW COLUMNS FROM `{$table}` LIKE " . $db->quote($column))->fetch());
    }

    /** Forget this request's answers (tests; after this request changed the database's tables) */
    public static function forget(): void
    {
        self::$seen = [];
        self::$seenOn = null;
    }

    /**
     * This connection's database just had its tables changed (SchemaUpdater ran a migration, which
     * may also drop or rename): every answer kept for it, here and in APCu, is dropped.
     */
    public static function changed(\PDO $db): void
    {
        self::forget();
        $name = self::$names[$db] ?? null;
        if ($name !== null && self::shared()) {
            // the shared answers' keys carry a generation; a new one leaves the old answers unread
            apcu_store('tusome-schema-gen|' . $name, self::generation($name) + 1);
        }
    }

    private static function shared(): bool
    {
        return function_exists('apcu_fetch') && filter_var(ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN);
    }

    private static function generation(string $name): int
    {
        return (int) (apcu_fetch('tusome-schema-gen|' . $name) ?: 0);
    }

    private static function ask(\PDO $db, string $what, callable $check): bool
    {
        $name = self::$names[$db] ?? null;
        if ($name === null) {
            // a connection whose database we don't know: remembered for that connection only
            self::$seenOn ??= new \WeakMap();
            if (isset(self::$seenOn[$db][$what])) {
                return true;
            }
            if (!$check()) {
                return false;
            }
            $known = self::$seenOn[$db] ?? [];
            $known[$what] = true;
            self::$seenOn[$db] = $known;
            return true;
        }
        $key = $name . '|' . $what;
        if (isset(self::$seen[$key])) {
            return true;
        }
        $shared = self::shared();
        $sharedKey = $shared ? 'tusome-schema|' . self::generation($name) . '|' . $key : '';
        if ($shared && apcu_fetch($sharedKey) === true) {
            return self::$seen[$key] = true;
        }
        if (!$check()) {
            return false;
        }
        if ($shared) {
            apcu_store($sharedKey, true, self::TTL);
        }
        return self::$seen[$key] = true;
    }
}
