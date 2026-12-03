<?php

declare(strict_types=1);

namespace MedCare\Database;

use InvalidArgumentException;
use PDO;

/**
 * Builds PDO connections for MedCare CRM (replaces the removed mysql_* extension).
 *
 * Standards (docs/coding-standards.md #2):
 *  - PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION
 *  - PDO::ATTR_EMULATE_PREPARES => false (native prepared statements)
 *  - DSN always carries ;charset=utf8mb4
 */
final class ConnectionFactory
{
    /**
     * Same session sql_mode the legacy LegacyDb::db_connect() applied, kept for behaviour parity.
     * Flagged for the database workstream (strict mode should be enabled after the data audit).
     */
    public const SESSION_SQL_MODE = 'NO_ENGINE_SUBSTITUTION';

    public const DEFAULT_PORT = 3306;

    /**
     * @return array<int, mixed>
     */
    public static function defaultOptions(): array
    {
        return [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode = '" . self::SESSION_SQL_MODE . "'",
        ];
    }

    public static function buildDsn(string $host, int $port, string $database): string
    {
        if ($host === '') {
            throw new InvalidArgumentException('Database host must not be empty.');
        }
        if ($database === '') {
            throw new InvalidArgumentException('Database name must not be empty.');
        }
        if ($port <= 0) {
            $port = self::DEFAULT_PORT;
        }

        return sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);
    }

    public static function create(string $host, int $port, string $database, string $user, string $password): PDO
    {
        return new PDO(self::buildDsn($host, $port, $database), $user, $password, self::defaultOptions());
    }

    /**
     * Database the migrated (PHP 8.3) app uses: DB_NAME_MIGRATED when set, otherwise DB_NAME.
     *
     * Same convention as the legacy docker-compose.yml, which sets DB_NAME from DB_NAME_MIGRATED
     * for the PHP 8.3 container. This lets one shared .env serve both apps: DB_NAME stays the
     * legacy (MD5) database, DB_NAME_MIGRATED the medcare_php8_XX (bcrypt) database.
     */
    public static function databaseName(): string
    {
        return self::env('DB_NAME_MIGRATED') !== '' ? self::env('DB_NAME_MIGRATED') : self::env('DB_NAME');
    }

    /**
     * Connects using DB_HOST, DB_PORT, DB_USER, DB_PASS and databaseName() from the environment.
     */
    public static function fromEnvironment(?string $databaseOverride = null): PDO
    {
        $database = $databaseOverride !== null && $databaseOverride !== ''
            ? $databaseOverride
            : self::databaseName();

        return self::create(
            self::env('DB_HOST', '127.0.0.1'),
            (int) self::env('DB_PORT', (string) self::DEFAULT_PORT),
            $database,
            self::env('DB_USER'),
            self::env('DB_PASS')
        );
    }

    private static function env(string $key, string $default = ''): string
    {
        $value = getenv($key);
        if ($value === false || $value === '') {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
