<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use PDO;

/**
 * Guide Phase 8, step 1: the four PDO behaviour pitfalls, checked on the real connection.
 */
final class PdoBehaviourTest extends DatabaseTestCase
{
    /**
     * Pitfall 1: native prepares return INT columns as PHP int (mysql_fetch_assoc() gave strings),
     * while DECIMAL columns are still strings. Code must not compare ids with === '1'.
     */
    public function testNativePreparesReturnIntegersForIntColumns(): void
    {
        $stmt = self::pdo()->prepare('SELECT id, tenant_id, total_due FROM invoices WHERE id = :id');
        $stmt->execute([':id' => 2]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->assertIsArray($row);
        $this->assertSame(2, $row['id']);
        $this->assertSame(1, $row['tenant_id']);
        $this->assertSame('32.70', $row['total_due'], 'DECIMAL keeps exact string form');
    }

    /**
     * Pitfall 2: rowCount() is 0 for an UPDATE that changes nothing, even though the row exists.
     */
    public function testRowCountIsZeroWhenUpdateChangesNothing(): void
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE invoices SET status = status WHERE id = :id AND tenant_id = :tenant_id');
            $stmt->execute([':id' => 2, ':tenant_id' => 1]);
            $this->assertSame(0, $stmt->rowCount(), 'Row exists but nothing changed');

            $exists = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE id = :id AND tenant_id = :tenant_id');
            $exists->execute([':id' => 2, ':tenant_id' => 1]);
            $this->assertSame(1, (int) $exists->fetchColumn());
        } finally {
            $pdo->rollBack();
        }
    }

    /**
     * Pitfall 3: the connection really runs in utf8mb4 (DSN charset).
     */
    public function testConnectionUsesUtf8mb4(): void
    {
        $this->assertSame('utf8mb4', self::pdo()->query('SELECT @@character_set_connection')->fetchColumn());
        $this->assertSame('utf8mb4', self::pdo()->query('SELECT @@character_set_client')->fetchColumn());
    }

    /**
     * Pitfall 4: every table written by the payment transaction is InnoDB (MyISAM ignores ROLLBACK).
     * The legacy schema had audit_logs on MyISAM.
     */
    public function testTransactionalTablesAreInnoDb(): void
    {
        $engines = self::pdo()->query(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('invoices', 'payments', 'audit_logs', 'patients')
             ORDER BY TABLE_NAME"
        )->fetchAll(PDO::FETCH_KEY_PAIR);

        $this->assertSame(
            ['audit_logs' => 'InnoDB', 'invoices' => 'InnoDB', 'patients' => 'InnoDB', 'payments' => 'InnoDB'],
            $engines
        );
    }
}
