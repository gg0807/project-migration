<?php
/**
 * MedCare CRM - Database access layer (PHP 8.3, PDO).
 *
 * Migrated from the removed mysql_* extension (removed in PHP 7.0).
 * The legacy function names are kept so callers keep the same contract
 * (db_query() returns false on failure), but every query is now a native
 * PDO prepared statement with bound parameters.
 *
 * db_escape() was removed on purpose: SQL must never be built by string
 * interpolation (docs/coding-standards.md #2). Any leftover caller fails loudly.
 */

use MedCare\Database\ConnectionFactory;

$db_conn = null;
$db_last_statement = null;

/**
 * Returns the shared PDO connection, connecting on first use.
 */
function db_connect(): PDO
{
    global $db_conn;
    if ($db_conn instanceof PDO) {
        return $db_conn;
    }

    try {
        $db_conn = ConnectionFactory::create(
            (string) DB_HOST,
            (int) DB_PORT,
            (string) DB_NAME,
            (string) DB_USER,
            (string) DB_PASS
        );
    } catch (InvalidArgumentException $e) {
        // DB_HOST / DB_NAME missing: .env not created or not filled in.
        error_log('[DB ERROR] Database not configured: ' . $e->getMessage());
        die('Database is not configured: create .env in the project root (copy .env.example) '
            . 'and set DB_HOST, DB_PORT, DB_USER, DB_PASS and DB_NAME.');
    } catch (PDOException $e) {
        // Details go to the PHP error log only; never echo DB errors to the browser.
        error_log('[DB ERROR] Connection failed: ' . $e->getMessage());
        die('Database connection failed.');
    }

    return $db_conn;
}

/**
 * Alias that reads better in transactional code.
 */
function db_connection(): PDO
{
    return db_connect();
}

/**
 * Replace (or clear) the shared connection - used by PHPUnit integration tests.
 */
function db_set_connection(?PDO $pdo): void
{
    global $db_conn, $db_last_statement;
    $db_conn = $pdo;
    $db_last_statement = null;
}

/**
 * Prepare and execute a statement with bound parameters.
 *
 * @param array<int|string, mixed> $params
 * @return PDOStatement|false false on failure (legacy contract)
 */
function db_query(string $sql, array $params = []): PDOStatement|false
{
    global $db_last_statement;
    $pdo = db_connect();

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $db_last_statement = $stmt;
        return $stmt;
    } catch (PDOException $e) {
        // SQL text only (placeholders), never the bound values: they may contain PII.
        error_log('[DB ERROR] ' . $e->getMessage() . ' | SQL: ' . $sql);
        $db_last_statement = null;
        return false;
    }
}

/**
 * @return array<int, array<string, mixed>>
 */
function db_fetch_all(PDOStatement|false $result): array
{
    if (!$result) {
        return array();
    }
    return $result->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * @return array<string, mixed>|null
 */
function db_fetch_one(PDOStatement|false $result): ?array
{
    if (!$result) {
        return null;
    }
    $row = $result->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function db_last_insert_id(): int
{
    return (int) db_connect()->lastInsertId();
}

/**
 * Rows affected by the last db_query() call (-1 if it failed, like mysql_affected_rows()).
 * Note: an UPDATE that changes no values reports 0 under PDO MySQL.
 */
function db_affected_rows(): int
{
    global $db_last_statement;
    return $db_last_statement instanceof PDOStatement ? $db_last_statement->rowCount() : -1;
}
