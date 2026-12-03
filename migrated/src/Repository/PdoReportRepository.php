<?php

declare(strict_types=1);

namespace MedCare\Repository;

use PDO;

/**
 * PDO implementation of ReportRepositoryInterface.
 *
 * Extracted from ReportsController::index() (Strangler-Fig step, guide Phase 11). The SQL is the
 * same MED-104 prepared statement the controller ran; i.tenant_id is always bound.
 */
final class PdoReportRepository implements ReportRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function fetchInvoicesForReport(int $tenantId, string $from = '', string $to = ''): array
    {
        $where  = 'i.tenant_id = :tenant_id';
        $params = [':tenant_id' => $tenantId];

        // Legacy rule: the date range applies only when both ends are given.
        if ($from !== '' && $to !== '') {
            $where .= ' AND i.issued_date BETWEEN :from AND :to';
            $params[':from'] = $from;
            $params[':to']   = $to;
        }

        $stmt = $this->pdo->prepare(
            'SELECT i.invoice_no, i.status, i.total_due, i.amount_paid, i.issued_date, '
            . 'p.mrn, p.first_name, p.last_name, u.full_name AS doctor_name '
            . 'FROM invoices i '
            . 'JOIN patients p ON p.id = i.patient_id '
            . 'LEFT JOIN appointments a ON a.id = i.appointment_id '
            . 'LEFT JOIN users u ON u.id = a.doctor_id '
            . 'WHERE ' . $where . ' '
            . 'ORDER BY i.issued_date DESC'
        );
        $stmt->execute($params);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }
}
