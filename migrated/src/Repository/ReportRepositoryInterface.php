<?php

declare(strict_types=1);

namespace MedCare\Repository;

/**
 * Read model for the clinic revenue report, always scoped to one clinic (tenant).
 */
interface ReportRepositoryInterface
{
    /**
     * Invoices of $tenantId with patient and doctor names, newest issued_date first.
     * The date filter applies only when BOTH $from and $to are given (inclusive, Y-m-d).
     *
     * @return list<array<string, mixed>> keys: invoice_no, status, total_due, amount_paid, issued_date,
     *                                    mrn, first_name, last_name, doctor_name (null when unassigned)
     */
    public function fetchInvoicesForReport(int $tenantId, string $from = '', string $to = ''): array;
}
