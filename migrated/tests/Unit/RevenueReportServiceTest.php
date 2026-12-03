<?php

declare(strict_types=1);

namespace MedCare\Tests\Unit;

use InvalidArgumentException;
use MedCare\Repository\ReportRepositoryInterface;
use MedCare\Service\RevenueReportService;
use PHPUnit\Framework\TestCase;

/**
 * RevenueReportService against an in-memory report repository (no database needed).
 */
final class RevenueReportServiceTest extends TestCase
{
    /** @var list<array{int, string, string}> calls made to fetchInvoicesForReport() */
    private array $calls = [];

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function service(array $rows): RevenueReportService
    {
        $calls = &$this->calls;
        $repository = new class ($rows, $calls) implements ReportRepositoryInterface {
            /** @var list<array{int, string, string}> */
            private array $calls;

            /**
             * @param list<array<string, mixed>>        $rows
             * @param list<array{int, string, string}> $calls
             */
            public function __construct(private readonly array $rows, array &$calls)
            {
                $this->calls = &$calls;
            }

            public function fetchInvoicesForReport(int $tenantId, string $from = '', string $to = ''): array
            {
                $this->calls[] = [$tenantId, $from, $to];
                return $this->rows;
            }
        };

        return new RevenueReportService($repository);
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(string $invoiceNo, string $status, string $totalDue, string $amountPaid, ?string $doctor): array
    {
        return [
            'invoice_no'  => $invoiceNo,
            'status'      => $status,
            'total_due'   => $totalDue,   // DECIMAL columns arrive as strings from PDO
            'amount_paid' => $amountPaid,
            'issued_date' => '2026-10-10',
            'mrn'         => 'MRN-1001',
            'first_name'  => 'Daniel',
            'last_name'   => 'Chua',
            'doctor_name' => $doctor,
        ];
    }

    public function testSeedLikeDataProducesTheExpectedSummary(): void
    {
        $report = $this->service([
            self::row('INV-2026-0003', 'unpaid', '98.37', '0.00', 'Dr. Kevin Lim'),
            self::row('INV-2026-0001', 'paid', '56.68', '56.68', 'Dr. Kevin Lim'),
            self::row('INV-2026-0002', 'partial', '32.70', '15.00', 'Dr. Kevin Lim'),
        ])->buildDoctorSummary(1);

        $this->assertCount(1, $report['doctors']);
        $this->assertSame('Dr. Kevin Lim', $report['doctors'][0]['doctor']);
        $this->assertSame(['INV-2026-0003', 'INV-2026-0001', 'INV-2026-0002'], $report['doctors'][0]['invoices'], 'Repository order kept');
        $this->assertEqualsWithDelta(187.75, $report['doctors'][0]['billed'], 0.001);
        $this->assertEqualsWithDelta(71.68, $report['doctors'][0]['collected'], 0.001);
        $this->assertEqualsWithDelta(187.75, $report['grand_total'], 0.001);
        $this->assertEqualsWithDelta(71.68, $report['collected_total'], 0.001);
        $this->assertEqualsWithDelta(116.07, $report['outstanding_total'], 0.001);
    }

    public function testVoidInvoicesAreExcludedFromEveryTotal(): void
    {
        $report = $this->service([
            self::row('INV-A', 'paid', '50.00', '50.00', 'Dr. A'),
            self::row('INV-VOID', 'void', '1000.00', '0.00', 'Dr. A'),
            self::row('INV-VOID-ONLY', 'void', '500.00', '0.00', 'Dr. Void Only'),
        ])->buildDoctorSummary(1);

        $this->assertSame(['Dr. A'], array_column($report['doctors'], 'doctor'), 'A doctor with only void invoices is not listed');
        $this->assertSame(['INV-A'], $report['doctors'][0]['invoices']);
        $this->assertEqualsWithDelta(50.0, $report['doctors'][0]['billed'], 0.001);
        $this->assertEqualsWithDelta(50.0, $report['grand_total'], 0.001);
        $this->assertEqualsWithDelta(50.0, $report['collected_total'], 0.001);
        $this->assertEqualsWithDelta(0.0, $report['outstanding_total'], 0.001);
    }

    public function testInvoicesWithoutADoctorAreGroupedAsUnassigned(): void
    {
        $report = $this->service([
            self::row('INV-1', 'unpaid', '10.00', '0.00', null),
            self::row('INV-2', 'partial', '20.00', '5.00', ''),
        ])->buildDoctorSummary(1);

        $this->assertSame([[
            'doctor'    => 'Unassigned',
            'billed'    => 30.0,
            'collected' => 5.0,
            'invoices'  => ['INV-1', 'INV-2'],
        ]], $report['doctors']);
    }

    public function testDoctorsAreSortedByBilledDescendingWithoutCentTruncation(): void
    {
        // The legacy create_function('$a,$b', 'return $b["billed"] - $a["billed"];') truncated 0.01 to 0
        // and left Dr. Y (0.49) ahead of Dr. X (0.50).
        $report = $this->service([
            self::row('INV-Y', 'unpaid', '0.49', '0.00', 'Dr. Y'),
            self::row('INV-X', 'unpaid', '0.50', '0.00', 'Dr. X'),
            self::row('INV-Z', 'unpaid', '10.00', '0.00', 'Dr. Z'),
        ])->buildDoctorSummary(1);

        $this->assertSame(['Dr. Z', 'Dr. X', 'Dr. Y'], array_column($report['doctors'], 'doctor'));
    }

    public function testEmptyReport(): void
    {
        $this->assertSame(
            ['doctors' => [], 'grand_total' => 0.0, 'collected_total' => 0.0, 'outstanding_total' => 0.0],
            $this->service([])->buildDoctorSummary(1)
        );
    }

    public function testTenantAndDateRangeArePassedToTheRepository(): void
    {
        $this->service([])->buildDoctorSummary(2, '2026-10-01', '2026-10-31');

        $this->assertSame([[2, '2026-10-01', '2026-10-31']], $this->calls);
    }

    public function testInvalidTenantIsRejectedBeforeQuerying(): void
    {
        foreach ([0, -1] as $tenantId) {
            try {
                $this->service([self::row('INV-1', 'paid', '1.00', '1.00', 'Dr. A')])->buildDoctorSummary($tenantId);
                $this->fail('Expected InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('tenant', $e->getMessage());
            }
        }

        $this->assertSame([], $this->calls);
    }

    public function testRenderCsvIsRfc4180WithFormulaCellsNeutralised(): void
    {
        $csv = RevenueReportService::renderCsv([
            ['doctor' => 'Dr. "Quoted", Name', 'billed' => 187.75, 'collected' => 71.68, 'invoices' => ['INV-1', 'INV-2']],
            ['doctor' => '=cmd|calc', 'billed' => 0.5, 'collected' => 0.0, 'invoices' => ['-1+1']],
        ]);

        $this->assertSame(
            "Doctor,Billed,Collected,Invoices\r\n"
            . "\"Dr. \"\"Quoted\"\", Name\",187.75,71.68,\"INV-1; INV-2\"\r\n"
            . "'=cmd|calc,0.50,0.00,'-1+1\r\n",
            $csv
        );

        $lines = explode("\r\n", rtrim($csv, "\r\n"));
        $this->assertSame(['Dr. "Quoted", Name', '187.75', '71.68', 'INV-1; INV-2'], str_getcsv($lines[1], ',', '"', ''));
    }

    public function testRenderCsvWithNoDoctorsHasHeaderOnly(): void
    {
        $this->assertSame("Doctor,Billed,Collected,Invoices\r\n", RevenueReportService::renderCsv([]));
    }

    public function testRenderCsvOfABuiltReport(): void
    {
        $service = $this->service([
            self::row('INV-2026-0003', 'unpaid', '98.37', '0.00', 'Dr. Kevin Lim'),
            self::row('INV-2026-0002', 'partial', '32.70', '15.00', 'Dr. Kevin Lim'),
        ]);

        $this->assertSame(
            "Doctor,Billed,Collected,Invoices\r\n\"Dr. Kevin Lim\",131.07,15.00,\"INV-2026-0003; INV-2026-0002\"\r\n",
            $service->renderCsv($service->buildDoctorSummary(1)['doctors'])
        );
    }

    public function testLegacyHelpersDelegateToTheService(): void
    {
        $doctors = [['doctor' => '@SUM(A1)', 'billed' => 1, 'collected' => 0, 'invoices' => ['INV-9']]];

        $this->assertSame(RevenueReportService::renderCsv($doctors), render_report_csv($doctors));
        $this->assertSame("'+1+1", csv_safe_cell('+1+1'));
    }
}
