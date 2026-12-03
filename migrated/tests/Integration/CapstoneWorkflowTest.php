<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use MedCare\Repository\PdoPatientRepository;
use MedCare\Repository\PdoReportRepository;
use MedCare\Service\BillingService;
use MedCare\Service\PatientSearchService;
use MedCare\Service\RevenueReportService;
use PDO;

/**
 * Guide Phase 11 (MED-105): the extracted services working together on the medcare_php8_XX seed data.
 *
 * Seed (tenant 1, Sunrise): INV-2026-0001 paid 56.68/56.68, INV-2026-0002 partial 32.70/15.00,
 * INV-2026-0003 unpaid 98.37/0.00, all for Dr. Kevin Lim. Tenant 2 (Harborview): INV-2026-0004
 * paid 65.40/65.40 for Dr. Priya Patel.
 *
 * Every row a test changes is restored (payments / audit rows deleted, INV-2026-0002 reset);
 * the void/unassigned test runs inside a transaction that is rolled back.
 */
final class CapstoneWorkflowTest extends DatabaseTestCase
{
    private const SUNRISE    = 1;
    private const HARBOR     = 2;
    private const INVOICE_ID = 2; // INV-2026-0002
    private const USER_ID    = 3; // rec_maya (tenant 1)

    /** @var array<string, mixed> */
    private array $originalInvoice = [];
    private int $maxPaymentId = 0;
    private int $maxAuditId = 0;

    protected function setUp(): void
    {
        $row = $this->invoiceRow();
        if ($row['amount_paid'] !== '15.00' || $row['status'] !== 'partial') {
            $this->markTestSkipped('Seed invoice INV-2026-0002 is not in its seed state (15.00 paid, partial) - reload database/seed_php8_tables.sql.');
        }
        $this->originalInvoice = $row;
        $this->maxPaymentId    = (int) self::pdo()->query('SELECT COALESCE(MAX(id), 0) FROM payments')->fetchColumn();
        $this->maxAuditId      = (int) self::pdo()->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
    }

    protected function tearDown(): void
    {
        if (self::pdo()->inTransaction()) {
            self::pdo()->rollBack();
        }
        self::pdo()->prepare("DELETE FROM audit_logs WHERE id > :id AND action = 'RECORD_PAYMENT' AND entity_type = 'invoice'")
            ->execute([':id' => $this->maxAuditId]);
        self::pdo()->prepare('DELETE FROM payments WHERE id > :id AND invoice_id = :invoice_id')
            ->execute([':id' => $this->maxPaymentId, ':invoice_id' => self::INVOICE_ID]);
        self::pdo()->prepare('UPDATE invoices SET amount_paid = :amount_paid, status = :status, paid_at = :paid_at WHERE id = :id')
            ->execute([
                ':amount_paid' => $this->originalInvoice['amount_paid'],
                ':status'      => $this->originalInvoice['status'],
                ':paid_at'     => $this->originalInvoice['paid_at'],
                ':id'          => self::INVOICE_ID,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceRow(): array
    {
        $row = self::pdo()->query('SELECT amount_paid, status, paid_at FROM invoices WHERE id = ' . self::INVOICE_ID)->fetch(PDO::FETCH_ASSOC);
        $this->assertIsArray($row);
        return $row;
    }

    private function reports(): RevenueReportService
    {
        return new RevenueReportService(new PdoReportRepository(self::pdo()));
    }

    public function testSunriseReportMatchesTheSeedData(): void
    {
        $report = $this->reports()->buildDoctorSummary(self::SUNRISE);

        $this->assertCount(1, $report['doctors']);
        $doctor = $report['doctors'][0];
        $this->assertSame('Dr. Kevin Lim', $doctor['doctor']);
        $this->assertEqualsCanonicalizing(['INV-2026-0001', 'INV-2026-0002', 'INV-2026-0003'], $doctor['invoices']);
        $this->assertSame('INV-2026-0003', $doctor['invoices'][0], 'Newest issued_date first');
        $this->assertEqualsWithDelta(187.75, $doctor['billed'], 0.001);
        $this->assertEqualsWithDelta(71.68, $doctor['collected'], 0.001);
        $this->assertEqualsWithDelta(187.75, $report['grand_total'], 0.001);
        $this->assertEqualsWithDelta(71.68, $report['collected_total'], 0.001);
        $this->assertEqualsWithDelta(116.07, $report['outstanding_total'], 0.001);
    }

    public function testReportsNeverMixClinics(): void
    {
        $harbor = $this->reports()->buildDoctorSummary(self::HARBOR);

        $this->assertSame(['Dr. Priya Patel'], array_column($harbor['doctors'], 'doctor'));
        $this->assertSame(['INV-2026-0004'], $harbor['doctors'][0]['invoices']);
        $this->assertEqualsWithDelta(65.40, $harbor['grand_total'], 0.001);

        $sunriseInvoices = array_merge(...array_column($this->reports()->buildDoctorSummary(self::SUNRISE)['doctors'], 'invoices'));
        $this->assertNotContains('INV-2026-0004', $sunriseInvoices);
    }

    public function testDateRangeFilter(): void
    {
        $oneDay = $this->reports()->buildDoctorSummary(self::SUNRISE, '2026-10-12', '2026-10-12');
        $this->assertSame(['INV-2026-0003'], $oneDay['doctors'][0]['invoices']);
        $this->assertEqualsWithDelta(98.37, $oneDay['grand_total'], 0.001);

        // Legacy rule: a range applies only when both ends are given.
        $fromOnly = $this->reports()->buildDoctorSummary(self::SUNRISE, '2026-10-12', '');
        $this->assertEqualsWithDelta(187.75, $fromOnly['grand_total'], 0.001);

        // from > to keeps the legacy result (empty report) - open question Q3 in MIGRATION_NOTES.md.
        $reversed = $this->reports()->buildDoctorSummary(self::SUNRISE, '2026-10-31', '2026-10-01');
        $this->assertSame([], $reversed['doctors']);
        $this->assertSame(0.0, $reversed['grand_total']);
    }

    public function testDateRangeIsBoundNotInterpolated(): void
    {
        // MySQL may truncate the payload to the date 2026-01-01 (non-strict sql_mode), so the filter can
        // still match Sunrise rows. What must never happen is the OR escaping the tenant condition.
        $report   = $this->reports()->buildDoctorSummary(self::SUNRISE, "2026-01-01' OR '1'='1", '2026-12-31');
        $invoices = array_merge(...array_column($report['doctors'], 'invoices'));

        $this->assertNotContains('INV-2026-0004', $invoices, 'Harborview invoice must not leak');
        $this->assertLessThanOrEqual(187.75 + 0.001, $report['grand_total']);
    }

    public function testVoidAndUnassignedInvoicesOnRealData(): void
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();

        $insert = $pdo->prepare(
            'INSERT INTO invoices (tenant_id, invoice_no, patient_id, appointment_id, subtotal, total_due, amount_paid, status, issued_date) '
            . 'VALUES (:tenant_id, :invoice_no, :patient_id, NULL, :total, :total_due, :paid, :status, :issued)'
        );
        $insert->execute([':tenant_id' => self::SUNRISE, ':invoice_no' => 'INV-TEST-VOID', ':patient_id' => 1,
            ':total' => 500, ':total_due' => 500, ':paid' => 0, ':status' => 'void', ':issued' => '2026-10-13']);
        $insert->execute([':tenant_id' => self::SUNRISE, ':invoice_no' => 'INV-TEST-UNASSIGNED', ':patient_id' => 1,
            ':total' => 12.34, ':total_due' => 12.34, ':paid' => 2, ':status' => 'unpaid', ':issued' => '2026-10-13']);

        $report = $this->reports()->buildDoctorSummary(self::SUNRISE);
        $pdo->rollBack();

        $this->assertSame(['Dr. Kevin Lim', 'Unassigned'], array_column($report['doctors'], 'doctor'));
        $this->assertSame(['INV-TEST-UNASSIGNED'], $report['doctors'][1]['invoices']);
        $this->assertNotContains('INV-TEST-VOID', array_merge(...array_column($report['doctors'], 'invoices')));
        $this->assertEqualsWithDelta(187.75 + 12.34, $report['grand_total'], 0.001);
        $this->assertEqualsWithDelta(71.68 + 2.00, $report['collected_total'], 0.001);
    }

    public function testCsvExportOfRealData(): void
    {
        $service = $this->reports();
        $csv     = $service->renderCsv($service->buildDoctorSummary(self::SUNRISE)['doctors']);

        $this->assertStringEndsWith("\r\n", $csv);
        $lines = explode("\r\n", rtrim($csv, "\r\n"));
        $this->assertCount(2, $lines);
        $this->assertSame(['Doctor', 'Billed', 'Collected', 'Invoices'], str_getcsv($lines[0], ',', '"', ''));

        $row = str_getcsv($lines[1], ',', '"', '');
        $this->assertSame(['Dr. Kevin Lim', '187.75', '71.68'], array_slice($row, 0, 3));
        $this->assertEqualsCanonicalizing(['INV-2026-0001', 'INV-2026-0002', 'INV-2026-0003'], explode('; ', $row[3]));
    }

    /**
     * MED-105 end to end: find the patient, settle their invoice, and see the report change -
     * for this clinic only.
     */
    public function testSearchPayAndReportWorkflow(): void
    {
        $pdo      = self::pdo();
        $harbor   = $this->reports()->buildDoctorSummary(self::HARBOR);
        $before   = $this->reports()->buildDoctorSummary(self::SUNRISE);

        // 1. Receptionist finds the patient (tenant-scoped search).
        $search = (new PatientSearchService(new PdoPatientRepository($pdo)))->search(self::SUNRISE, 'Nadia');
        $this->assertSame(1, $search['total']);
        $patientId = (int) $search['patients'][0]['id'];

        // 2. Finds that patient's open invoice and pays the remaining balance.
        $billing = new BillingService($pdo);
        $open    = array_values(array_filter(
            $billing->listInvoices(self::SUNRISE),
            static fn (array $invoice): bool => (int) $invoice['patient_id'] === $patientId && $invoice['status'] !== 'paid'
        ));
        $this->assertSame(['INV-2026-0002'], array_column($open, 'invoice_no'));

        $remaining = round((float) $open[0]['total_due'] - (float) $open[0]['amount_paid'], 2);
        $this->assertEqualsWithDelta(17.70, $remaining, 0.001);
        $payment = $billing->recordPayment(self::SUNRISE, (int) $open[0]['id'], $remaining, 'cash', self::USER_ID);
        $this->assertSame('paid', $payment['status']);

        // 3. The revenue report reflects the payment: billed unchanged, collected up, outstanding down.
        $after = $this->reports()->buildDoctorSummary(self::SUNRISE);
        $this->assertEqualsWithDelta($before['grand_total'], $after['grand_total'], 0.001);
        $this->assertEqualsWithDelta($before['collected_total'] + 17.70, $after['collected_total'], 0.001);
        $this->assertEqualsWithDelta($before['outstanding_total'] - 17.70, $after['outstanding_total'], 0.001);
        $this->assertEqualsWithDelta(98.37, $after['outstanding_total'], 0.001, 'Only INV-2026-0003 is still open');

        // 4. The other clinic's report is untouched.
        $this->assertEquals($harbor, $this->reports()->buildDoctorSummary(self::HARBOR));
    }
}
