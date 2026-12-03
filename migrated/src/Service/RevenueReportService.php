<?php

declare(strict_types=1);

namespace MedCare\Service;

use InvalidArgumentException;
use MedCare\Repository\ReportRepositoryInterface;
use RuntimeException;

/**
 * Clinic revenue report: per-doctor billed / collected totals and the CSV export.
 *
 * Extracted from ReportsController::index() and LegacyHelpers render_report_csv() (guide Phase 11,
 * MED-104 / MED-105). Report rules are unchanged from the PHP 8.3 compatibility fix:
 *  - only 'paid', 'partial' and 'unpaid' invoices count; 'void' is excluded everywhere
 *  - an invoice without a doctor is grouped under 'Unassigned'
 *  - doctors are sorted by billed revenue, descending, with <=> (no float-to-int truncation)
 *  - CSV: RFC 4180, CRLF, "; "-separated invoice numbers, formula cells neutralised
 *
 * @phpstan-type DoctorSummary array{doctor: string, billed: float, collected: float, invoices: list<string>}
 */
final class RevenueReportService
{
    /** Invoice statuses that count towards the report (the legacy switch skipped everything else). */
    private const REPORTED_STATUSES = ['paid', 'partial', 'unpaid'];

    public function __construct(private readonly ReportRepositoryInterface $reports)
    {
    }

    /**
     * @return array{doctors: list<DoctorSummary>, grand_total: float, collected_total: float, outstanding_total: float}
     * @throws InvalidArgumentException when $tenantId is not a positive id
     */
    public function buildDoctorSummary(int $tenantId, string $from = '', string $to = ''): array
    {
        if ($tenantId <= 0) {
            throw new InvalidArgumentException('A valid tenant id is required to build the revenue report.');
        }

        /** @var array<string, DoctorSummary> $byDoctor */
        $byDoctor       = [];
        $grandTotal     = 0.0;
        $collectedTotal = 0.0;

        foreach ($this->reports->fetchInvoicesForReport($tenantId, $from, $to) as $row) {
            if (!in_array((string) ($row['status'] ?? ''), self::REPORTED_STATUSES, true)) {
                continue; // void invoices are excluded from every total
            }

            $doctor    = !empty($row['doctor_name']) ? (string) $row['doctor_name'] : 'Unassigned';
            $billed    = (float) $row['total_due'];
            $collected = (float) $row['amount_paid'];

            if (!isset($byDoctor[$doctor])) {
                $byDoctor[$doctor] = ['doctor' => $doctor, 'billed' => 0.0, 'collected' => 0.0, 'invoices' => []];
            }
            $byDoctor[$doctor]['billed']     += $billed;
            $byDoctor[$doctor]['collected']  += $collected;
            $byDoctor[$doctor]['invoices'][]  = (string) $row['invoice_no'];

            $grandTotal     += $billed;
            $collectedTotal += $collected;
        }

        $doctors = array_values($byDoctor);
        usort($doctors, static fn (array $a, array $b): int => $b['billed'] <=> $a['billed']);

        return [
            'doctors'           => $doctors,
            'grand_total'       => $grandTotal,
            'collected_total'   => $collectedTotal,
            'outstanding_total' => $grandTotal - $collectedTotal,
        ];
    }

    /**
     * RFC 4180 CSV (CRLF line endings, quotes only where needed, embedded quotes doubled).
     * Columns: Doctor, Billed, Collected, Invoices ("; "-separated).
     *
     * @param array<int, array{doctor: string, billed: float|int, collected: float|int, invoices: array<int, string>}> $doctors
     */
    public static function renderCsv(array $doctors): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('Cannot open php://temp for the CSV export.');
        }

        fputcsv($handle, ['Doctor', 'Billed', 'Collected', 'Invoices'], ',', '"', '', "\r\n");
        foreach ($doctors as $item) {
            fputcsv($handle, [
                self::csvSafeCell((string) $item['doctor']),
                sprintf('%.2f', $item['billed']),
                sprintf('%.2f', $item['collected']),
                self::csvSafeCell(implode('; ', $item['invoices'])),
            ], ',', '"', '', "\r\n");
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * MED-104: neutralise CSV formula injection (OWASP). A cell starting with = + - @ TAB or CR would be
     * evaluated as a formula by spreadsheet tools, so it is prefixed with a single quote.
     */
    public static function csvSafeCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
