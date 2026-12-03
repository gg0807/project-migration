<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use InvalidArgumentException;
use MedCare\Service\BillingService;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Guide Phase 8 (MED-103): BillingService atomicity, validation guards, tenant scoping and PCI redaction.
 *
 * Uses seed invoice INV-2026-0002 (id 2, tenant 1, total_due 32.70, amount_paid 15.00, partial).
 * The invoice row is restored and created payments / audit rows are deleted after every test.
 */
final class BillingServiceTest extends DatabaseTestCase
{
    private const TENANT          = 1;
    private const OTHER_TENANT    = 2;
    private const INVOICE_ID      = 2; // INV-2026-0002
    private const PAID_INVOICE_ID = 1; // INV-2026-0001
    private const USER_ID         = 3; // rec_maya (tenant 1)

    /** @var array<string, mixed> */
    private array $originalInvoice = [];
    private int $maxPaymentId = 0;
    private int $maxAuditId = 0;

    /** @var list<array{string, string, array<string, mixed>}> */
    private array $logged = [];

    protected function setUp(): void
    {
        $row = $this->invoiceRow();
        if ($row['amount_paid'] !== '15.00' || $row['status'] !== 'partial') {
            $this->markTestSkipped('Seed invoice INV-2026-0002 is not in its seed state (15.00 paid, partial) - reload database/seed_php8_tables.sql.');
        }
        $this->originalInvoice = $row;
        $this->maxPaymentId    = (int) self::pdo()->query('SELECT COALESCE(MAX(id), 0) FROM payments')->fetchColumn();
        $this->maxAuditId      = (int) self::pdo()->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
        $this->logged          = [];
    }

    protected function tearDown(): void
    {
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

    /**
     * Service with a spy logger (records what would be written to app.log).
     */
    private function service(): BillingService
    {
        return new BillingService(self::pdo(), function (string $level, string $message, array $context): void {
            $this->logged[] = [$level, $message, $context];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceRow(int $id = self::INVOICE_ID): array
    {
        $stmt = self::pdo()->prepare('SELECT amount_paid, status, paid_at FROM invoices WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($row);
        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function newPayments(): array
    {
        $stmt = self::pdo()->prepare('SELECT tenant_id, invoice_id, amount, payment_method, reference_no, recorded_by FROM payments WHERE id > :id ORDER BY id');
        $stmt->execute([':id' => $this->maxPaymentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function newAuditRows(): array
    {
        $stmt = self::pdo()->prepare('SELECT tenant_id, user_id, action, entity_type, entity_id, details, ip_address FROM audit_logs WHERE id > :id ORDER BY id');
        $stmt->execute([':id' => $this->maxAuditId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function assertNothingWritten(): void
    {
        $this->assertSame([], $this->newPayments(), 'No orphaned payments');
        $this->assertSame([], $this->newAuditRows(), 'No audit rows');
        $this->assertEquals($this->originalInvoice, $this->invoiceRow(), 'Invoice untouched');
        $this->assertSame([], $this->logged, 'Nothing logged');
    }

    public function testPayingTheRemainingBalanceMarksTheInvoicePaidAndWritesPaymentAndAudit(): void
    {
        $result = $this->service()->recordPayment(self::TENANT, self::INVOICE_ID, 17.70, 'card', self::USER_ID, '4111 1111 1111 4242', '203.0.113.7');

        $this->assertSame('paid', $result['status']);
        $this->assertEqualsWithDelta(32.70, $result['new_paid'], 0.001);
        $this->assertMatchesRegularExpression('/^PAY-\d{14}-\d{3}$/', $result['reference_no']);
        $this->assertGreaterThan($this->maxPaymentId, $result['payment_id']);

        $invoice = $this->invoiceRow();
        $this->assertSame('paid', $invoice['status']);
        $this->assertSame('32.70', $invoice['amount_paid']);
        $this->assertNotNull($invoice['paid_at']);

        $this->assertSame([[
            'tenant_id'      => self::TENANT,
            'invoice_id'     => self::INVOICE_ID,
            'amount'         => '17.70',
            'payment_method' => 'card',
            'reference_no'   => $result['reference_no'],
            'recorded_by'    => self::USER_ID,
        ]], $this->newPayments());

        $audit = $this->newAuditRows();
        $this->assertCount(1, $audit);
        $this->assertSame('RECORD_PAYMENT', $audit[0]['action']);
        $this->assertSame(self::INVOICE_ID, $audit[0]['entity_id']);
        $this->assertSame('203.0.113.7', $audit[0]['ip_address']);
        $this->assertSame('Payment ' . $result['reference_no'] . ' of 17.70 via card; invoice status paid', $audit[0]['details']);

        $this->assertSame([['info', 'Payment recorded', [
            'invoice_id' => self::INVOICE_ID,
            'amount'     => 17.7,
            'method'     => 'card',
            'card_last4' => '4242',
        ]]], $this->logged);
    }

    public function testPartialPaymentKeepsStatusPartial(): void
    {
        $result = $this->service()->recordPayment(self::TENANT, self::INVOICE_ID, 5.00, 'cash', self::USER_ID);

        $this->assertSame('partial', $result['status']);
        $this->assertEqualsWithDelta(20.00, $result['new_paid'], 0.001);
        $this->assertSame('partial', $this->invoiceRow()['status']);
        $this->assertNull($this->invoiceRow()['paid_at']);
    }

    /**
     * @return array<string, array{float, string}>
     */
    public static function rejectedAmountProvider(): array
    {
        return [
            'zero'                      => [0.00, 'Payment amount must be greater than zero'],
            'negative'                  => [-50.00, 'Payment amount must be greater than zero'],
            'one cent over the balance' => [17.71, 'Payment exceeds the remaining balance of $17.70'],
            'far over the balance'      => [999.00, 'Payment exceeds the remaining balance of $17.70'],
        ];
    }

    #[DataProvider('rejectedAmountProvider')]
    public function testRejectedAmountsThrowAndWriteNothing(float $amount, string $message): void
    {
        try {
            $this->service()->recordPayment(self::TENANT, self::INVOICE_ID, $amount, 'cash', self::USER_ID);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());
        }

        $this->assertFalse(self::pdo()->inTransaction(), 'Transaction closed');
        $this->assertNothingWritten();
    }

    public function testAlreadyPaidInvoiceIsRejected(): void
    {
        $before = $this->invoiceRow(self::PAID_INVOICE_ID);

        $this->expectExceptionObject(new InvalidArgumentException('Payment exceeds the remaining balance of $0.00'));
        try {
            $this->service()->recordPayment(self::TENANT, self::PAID_INVOICE_ID, 1.00, 'cash', self::USER_ID);
        } finally {
            $this->assertSame([], $this->newPayments());
            $this->assertEquals($before, $this->invoiceRow(self::PAID_INVOICE_ID));
        }
    }

    public function testAnotherTenantsInvoiceIsNotFound(): void
    {
        try {
            $this->service()->recordPayment(self::OTHER_TENANT, self::INVOICE_ID, 5.00, 'cash', 4);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invoice not found', $e->getMessage());
        }

        $this->assertNothingWritten();
    }

    public function testForeignKeyFailureMidTransactionRollsEverythingBack(): void
    {
        // recorded_by 999999 does not exist: the payments INSERT fails on fk_pay_user.
        try {
            $this->service()->recordPayment(self::TENANT, self::INVOICE_ID, 5.00, 'cash', 999999);
            $this->fail('Expected PDOException');
        } catch (PDOException $e) {
            $this->assertStringContainsString('foreign key', strtolower($e->getMessage()));
        }

        $this->assertFalse(self::pdo()->inTransaction(), 'Transaction rolled back');
        $this->assertNothingWritten();
    }

    public function testRealLoggerWritesOnlyCardLast4ToAppLog(): void
    {
        $before = is_file(LOG_FILE) ? (int) filesize(LOG_FILE) : 0;

        (new BillingService(self::pdo(), log_crm_event(...)))
            ->recordPayment(self::TENANT, self::INVOICE_ID, 5.00, 'card', self::USER_ID, '4111 1111 1111 4242');

        clearstatcache();
        $written = (string) file_get_contents(LOG_FILE, false, null, $before);
        $this->assertStringContainsString('Payment recorded', $written);
        $this->assertStringContainsString('"card_last4":"4242"', $written);
        $this->assertStringNotContainsString('4111', $written);
    }

    public function testAppLogContainsNoRawCardNumbers(): void
    {
        if (!is_file(LOG_FILE)) {
            $this->markTestSkipped('No app.log yet');
        }

        // 13-19 digit runs, optionally separated by spaces or dashes (PAN shapes)
        $this->assertSame(0, preg_match('/\b(?:\d[ -]?){12,18}\d\b/', (string) file_get_contents(LOG_FILE)));
    }

    public function testListInvoicesIsTenantScopedAndSortedByTotalDueDescending(): void
    {
        $rows = $this->service()->listInvoices(self::TENANT);

        $this->assertNotEmpty($rows);
        $totals = array_map(static fn (array $row): float => (float) $row['total_due'], $rows);
        $sorted = $totals;
        rsort($sorted);
        $this->assertSame($sorted, $totals);
        foreach ($rows as $row) {
            $this->assertSame(self::TENANT, $row['tenant_id']);
        }
        $this->assertNotContains('INV-2026-0004', array_column($rows, 'invoice_no'), 'Harborview invoice must not leak');
    }

    public function testListInvoicesStatusFilter(): void
    {
        $this->assertSame(['INV-2026-0002'], array_column($this->service()->listInvoices(self::TENANT, 'partial'), 'invoice_no'));
        $this->assertSame($this->service()->listInvoices(self::TENANT), $this->service()->listInvoices(self::TENANT, ''));
        $this->assertSame([], $this->service()->listInvoices(self::TENANT, "partial' OR '1'='1"));
    }
}
