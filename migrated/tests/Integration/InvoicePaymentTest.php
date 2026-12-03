<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use Invoice;
use MedCare\Database\ConnectionFactory;
use PDO;
use PDOException;
use PDOStatement;

/**
 * Invoice::listInvoices() / recordPayment() on PHP 8.3 + PDO:
 * tenant scoping, unchanged status rule, transactional rollback, PCI-safe logging and the
 * MED-103 rules (reject <= 0 and overpayment, audit_logs row in the same transaction).
 *
 * Uses seed invoice INV-2026-0002 (id 2, tenant 1, total_due 32.70, amount_paid 15.00, partial).
 * The original invoice row is restored and created payments are deleted after every test.
 */
final class InvoicePaymentTest extends DatabaseTestCase
{
    private const TENANT     = 1;
    private const INVOICE_ID = 2;
    private const USER_ID    = 3; // rec_maya (tenant 1)

    private const PAID_INVOICE_ID = 1; // INV-2026-0001, fully paid

    /** @var array<string, mixed> */
    private array $originalInvoice = [];
    private int $maxPaymentId = 0;
    private int $maxAuditId = 0;

    protected function setUp(): void
    {
        $row = self::pdo()->query('SELECT amount_paid, status, paid_at FROM invoices WHERE id = ' . self::INVOICE_ID)->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $row['amount_paid'] !== '15.00' || $row['status'] !== 'partial') {
            $this->markTestSkipped('Seed invoice INV-2026-0002 is not in its seed state (15.00 paid, partial) - reload database/seed_php8_tables.sql.');
        }
        $this->originalInvoice = $row;
        $this->maxPaymentId    = (int) self::pdo()->query('SELECT COALESCE(MAX(id), 0) FROM payments')->fetchColumn();
        $this->maxAuditId      = (int) self::pdo()->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
    }

    protected function tearDown(): void
    {
        db_set_connection(self::pdo());
        self::pdo()->prepare("DELETE FROM audit_logs WHERE id > :id AND action = 'RECORD_PAYMENT' AND entity_type = 'invoice'")
            ->execute([':id' => $this->maxAuditId]);
        self::pdo()->prepare('DELETE FROM payments WHERE id > :id AND invoice_id IN (:invoice_id, :paid_invoice_id)')
            ->execute([':id' => $this->maxPaymentId, ':invoice_id' => self::INVOICE_ID, ':paid_invoice_id' => self::PAID_INVOICE_ID]);
        self::pdo()->prepare('UPDATE invoices SET amount_paid = :amount_paid, status = :status, paid_at = :paid_at WHERE id = :id')
            ->execute([
                ':amount_paid' => $this->originalInvoice['amount_paid'],
                ':status'      => $this->originalInvoice['status'],
                ':paid_at'     => $this->originalInvoice['paid_at'],
                ':id'          => self::INVOICE_ID,
            ]);
    }

    private function invoices(): Invoice
    {
        /** @var Invoice $model */
        $model = self::model('Invoice');
        return $model;
    }

    private function newPaymentCount(): int
    {
        $stmt = self::pdo()->prepare('SELECT COUNT(*) FROM payments WHERE id > :id');
        $stmt->execute([':id' => $this->maxPaymentId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function newAuditRows(): array
    {
        $stmt = self::pdo()->prepare('SELECT tenant_id, user_id, action, entity_type, entity_id, details, ip_address FROM audit_logs WHERE id > :id ORDER BY id');
        $stmt->execute([':id' => $this->maxAuditId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>
     */
    private function currentInvoice(): array
    {
        return self::pdo()->query('SELECT amount_paid, status, paid_at FROM invoices WHERE id = ' . self::INVOICE_ID)->fetch(PDO::FETCH_ASSOC);
    }

    public function testListInvoicesIsTenantScopedAndSortedByTotalDueDescending(): void
    {
        $rows = $this->invoices()->listInvoices(self::TENANT);

        $this->assertNotEmpty($rows);
        $totals = [];
        foreach ($rows as $row) {
            $this->assertSame(self::TENANT, (int) $row['tenant_id']);
            $totals[] = (float) $row['total_due'];
        }
        $sorted = $totals;
        rsort($sorted);
        $this->assertSame($sorted, $totals);
        $this->assertNotContains('INV-2026-0004', array_column($rows, 'invoice_no'), 'Harborview invoice must not leak');
    }

    public function testListInvoicesStatusFilterUsesBoundParameter(): void
    {
        $this->assertSame(['INV-2026-0002'], array_column($this->invoices()->listInvoices(self::TENANT, 'partial'), 'invoice_no'));
        $this->assertSame([], $this->invoices()->listInvoices(self::TENANT, "partial' OR '1'='1"));
    }

    public function testPartialPaymentKeepsStatusPartial(): void
    {
        $result = $this->invoices()->recordPayment(self::TENANT, self::INVOICE_ID, '5.00', 'cash', self::USER_ID);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertSame('partial', $result['status']);
        $this->assertEqualsWithDelta(20.0, $result['new_paid'], 0.001);
        $this->assertMatchesRegularExpression('/^PAY-\d{14}-\d{3}$/', $result['reference_no']);
        $this->assertSame(1, $this->newPaymentCount());
        $this->assertSame('partial', $this->currentInvoice()['status']);
        $this->assertNull($this->currentInvoice()['paid_at']);
    }

    public function testSuccessfulPaymentWritesAnAuditRowWithoutCardData(): void
    {
        $result = $this->invoices()->recordPayment(self::TENANT, self::INVOICE_ID, '5.00', 'card', self::USER_ID, '4111 1111 1111 4242', '203.0.113.7');

        $audit = $this->newAuditRows();
        $this->assertCount(1, $audit);
        $this->assertSame(self::TENANT, (int) $audit[0]['tenant_id']);
        $this->assertSame(self::USER_ID, (int) $audit[0]['user_id']);
        $this->assertSame('RECORD_PAYMENT', $audit[0]['action']);
        $this->assertSame('invoice', $audit[0]['entity_type']);
        $this->assertSame(self::INVOICE_ID, (int) $audit[0]['entity_id']);
        $this->assertSame('203.0.113.7', $audit[0]['ip_address']);
        $this->assertStringContainsString($result['reference_no'], $audit[0]['details']);
        $this->assertStringContainsString('5.00', $audit[0]['details']);
        $this->assertStringNotContainsString('4111', $audit[0]['details']);
        $this->assertStringNotContainsString('4242', $audit[0]['details']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rejectedAmountProvider(): array
    {
        return [
            'zero'                         => ['0.00', 'Payment amount must be greater than zero'],
            'negative'                     => ['-50.00', 'Payment amount must be greater than zero'],
            'not a number'                 => ['abc', 'Payment amount must be greater than zero'],
            'one cent over the balance'    => ['17.71', 'Payment exceeds the remaining balance of $17.70'],
            'far over the balance'         => ['999.00', 'Payment exceeds the remaining balance of $17.70'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rejectedAmountProvider')]
    public function testInvalidAmountsAreRejectedWithoutWritingAnything(string $amount, string $error): void
    {
        $result = $this->invoices()->recordPayment(self::TENANT, self::INVOICE_ID, $amount, 'cash', self::USER_ID);

        $this->assertSame(['error' => $error], $result);
        $this->assertSame(0, $this->newPaymentCount());
        $this->assertSame([], $this->newAuditRows());
        $this->assertEquals($this->originalInvoice, $this->currentInvoice());
    }

    public function testAlreadyPaidInvoiceRejectsFurtherPayments(): void
    {
        $result = $this->invoices()->recordPayment(self::TENANT, self::PAID_INVOICE_ID, '1.00', 'cash', self::USER_ID);

        $this->assertSame(['error' => 'Payment exceeds the remaining balance of $0.00'], $result);
        $this->assertSame(0, $this->newPaymentCount());
        $this->assertSame([], $this->newAuditRows());
    }

    public function testPayingTheRemainingBalanceMarksInvoicePaid(): void
    {
        $result = $this->invoices()->recordPayment(self::TENANT, self::INVOICE_ID, '17.70', 'cash', self::USER_ID);

        $this->assertSame('paid', $result['status']);
        $invoice = $this->currentInvoice();
        $this->assertSame('paid', $invoice['status']);
        $this->assertEqualsWithDelta(32.70, (float) $invoice['amount_paid'], 0.001);
        $this->assertNotNull($invoice['paid_at']);
    }

    public function testOtherTenantsInvoiceIsNotFound(): void
    {
        $result = $this->invoices()->recordPayment(2, self::INVOICE_ID, '5.00', 'cash', 4);

        $this->assertSame(['error' => 'Invoice not found'], $result);
        $this->assertSame(0, $this->newPaymentCount());
    }

    public function testForeignKeyFailureLeavesNoOrphanPayment(): void
    {
        $result = $this->invoices()->recordPayment(self::TENANT, self::INVOICE_ID, '5.00', 'cash', 999999);

        $this->assertSame(['error' => 'Failed to record payment'], $result);
        $this->assertSame(0, $this->newPaymentCount());
        $this->assertSame([], $this->newAuditRows());
        $this->assertEquals($this->originalInvoice, $this->currentInvoice());
    }

    public function testFailureAfterPaymentInsertRollsBackThePayment(): void
    {
        // MED-103: the legacy code left an orphaned payment when the invoice UPDATE failed.
        $database = getenv('DB_NAME_TEST') ?: ConnectionFactory::databaseName();
        $failing  = new class (
            ConnectionFactory::buildDsn((string) getenv('DB_HOST'), (int) getenv('DB_PORT'), $database),
            (string) getenv('DB_USER'),
            (string) getenv('DB_PASS'),
            ConnectionFactory::defaultOptions()
        ) extends PDO {
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                if (str_starts_with($query, 'UPDATE invoices')) {
                    throw new PDOException('Simulated failure while updating the invoice');
                }
                return parent::prepare($query, $options);
            }
        };
        db_set_connection($failing);

        $result = $this->invoices()->recordPayment(self::TENANT, self::INVOICE_ID, '5.00', 'cash', self::USER_ID);

        $this->assertSame(['error' => 'Failed to record payment'], $result);
        $this->assertSame(0, $this->newPaymentCount(), 'Payment insert must be rolled back');
        $this->assertSame([], $this->newAuditRows());
        $this->assertEquals($this->originalInvoice, $this->currentInvoice());
    }

    public function testCardNumberNeverReachesTheLogFile(): void
    {
        $before = is_file(LOG_FILE) ? (int) filesize(LOG_FILE) : 0;

        $this->invoices()->recordPayment(self::TENANT, self::INVOICE_ID, '5.00', 'card', self::USER_ID, '4111 1111 1111 4242');

        clearstatcache();
        $written = (string) file_get_contents(LOG_FILE, false, null, $before);
        $this->assertStringContainsString('"card_last4":"4242"', $written);
        $this->assertStringNotContainsString('4111', $written);
        $this->assertStringNotContainsString('card_input', $written);
    }

    public function testCountBillableItemsKeepsLegacyNullBehaviour(): void
    {
        $this->assertSame(0, $this->invoices()->countBillableItems(null));
        $this->assertSame(2, $this->invoices()->countBillableItems(['a', 'b']));
    }
}
