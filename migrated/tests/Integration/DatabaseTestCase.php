<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use App;
use MedCare\Database\ConnectionFactory;
use PDO;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Base class for tests against the medcare_php8_XX database configured in .env
 * (DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME; optional DB_NAME_TEST overrides DB_NAME).
 *
 * Tests are skipped (not failed) when the database is not configured or unreachable.
 * They expect the seed data from database/seed_php8_tables.sql and restore every row they change.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static ?PDO $pdo = null;

    public static function setUpBeforeClass(): void
    {
        $database = self::envValue('DB_NAME_TEST') ?: ConnectionFactory::databaseName();
        if ($database === '' || self::envValue('DB_USER') === '') {
            self::markTestSkipped('DB_USER / DB_NAME are not set - copy .env.example to .env to run integration tests.');
        }
        if (str_contains($database, 'legacy')) {
            self::markTestSkipped("DB_NAME '{$database}' is a legacy (MD5/utf8) database - point it at medcare_php8_XX.");
        }

        try {
            self::$pdo = ConnectionFactory::fromEnvironment($database);
        } catch (Throwable $e) {
            self::markTestSkipped('Database unreachable: ' . $e->getMessage());
        }

        db_set_connection(self::$pdo);
    }

    public static function tearDownAfterClass(): void
    {
        db_set_connection(null);
        self::$pdo = null;
    }

    protected static function pdo(): PDO
    {
        if (!self::$pdo instanceof PDO) {
            self::fail('No database connection.');
        }
        return self::$pdo;
    }

    /**
     * Instantiate a CakePHP model without letting CakePHP open its own datasource:
     * the models under test use app/Lib/LegacyDb.php (PDO), which is wired to self::$pdo.
     */
    protected static function model(string $name): object
    {
        App::uses($name, 'Model');
        return new $name(false, false);
    }

    private static function envValue(string $key): string
    {
        $value = getenv($key);
        return is_string($value) ? $value : '';
    }
}
