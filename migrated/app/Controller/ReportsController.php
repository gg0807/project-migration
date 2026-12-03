<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Clinic Revenue & Doctor Utilization Report Controller (PHP 8.3)
 *
 * PHP 8.3 changes (MED-104 compatibility fix; report logic unchanged):
 *  1. mysql_* + db_escape() interpolation -> PDO prepared statement (:tenant_id, :from, :to)
 *  2. each() loop -> foreach
 *  3. create_function() sort -> arrow function with <=> (no float-to-int truncation)
 *  4. 'continue' inside switch -> 'continue 2' (void invoices are still skipped)
 *  5. implode($array, '; ') -> implode('; ', $array)
 *  6. query keys 'from' / 'to' read with ?? ''
 *  7. CSV export rendered by render_report_csv() (RFC 4180, CRLF, formula cells neutralised)
 *
 * The service extraction (RevenueReportService, MED-105) is a later Strangler-Fig step.
 */
class ReportsController extends AppController {
    public $uses = array('Invoice');

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();

        $from = (string) ($this->request->query['from'] ?? '');
        $to   = (string) ($this->request->query['to'] ?? '');

        $where  = "i.tenant_id = :tenant_id";
        $params = array(':tenant_id' => $tenantId);
        if ($from !== '' && $to !== '') {
            $where .= " AND i.issued_date BETWEEN :from AND :to";
            $params[':from'] = $from;
            $params[':to']   = $to;
        }

        $sql = "SELECT i.invoice_no, i.status, i.total_due, i.amount_paid, i.issued_date, "
             . "p.mrn, p.first_name, p.last_name, u.full_name AS doctor_name "
             . "FROM invoices i "
             . "JOIN patients p ON p.id = i.patient_id "
             . "LEFT JOIN appointments a ON a.id = i.appointment_id "
             . "LEFT JOIN users u ON u.id = a.doctor_id "
             . "WHERE $where "
             . "ORDER BY i.issued_date DESC";

        $rows = db_fetch_all(db_query($sql, $params));

        $summaryByDoctor = array();
        $grandTotal      = 0;
        $collectedTotal  = 0;

        foreach ($rows as $row) {
            switch ($row['status']) {
                case 'void':
                    // Skip voided invoices (legacy 'continue' acted as 'break' here: same result)
                    continue 2;
                case 'paid':
                case 'partial':
                case 'unpaid':
                    $doc = !empty($row['doctor_name']) ? $row['doctor_name'] : 'Unassigned';
                    if (!isset($summaryByDoctor[$doc])) {
                        $summaryByDoctor[$doc] = array('doctor' => $doc, 'billed' => 0, 'collected' => 0, 'invoices' => array());
                    }
                    $summaryByDoctor[$doc]['billed']     += (float) $row['total_due'];
                    $summaryByDoctor[$doc]['collected']  += (float) $row['amount_paid'];
                    $summaryByDoctor[$doc]['invoices'][]  = $row['invoice_no'];
                    $grandTotal     += (float) $row['total_due'];
                    $collectedTotal += (float) $row['amount_paid'];
                    break;
            }
        }

        // Doctors sorted by billed revenue, descending
        $doctorList = array_values($summaryByDoctor);
        if (count($doctorList) > 1) {
            usort($doctorList, fn (array $a, array $b): int => $b['billed'] <=> $a['billed']);
        }

        // Optional CSV export (MED-104: RFC 4180 via fputcsv + formula-injection guard)
        if (($this->request->query['export'] ?? '') === 'csv') {
            $this->autoRender = false;
            $this->response->type('text/csv');
            $this->response->header('Content-Disposition', 'attachment; filename="clinic_report.csv"');
            $this->response->body(render_report_csv($doctorList));
            return $this->response;
        }

        $this->set(compact('tenantId', 'from', 'to', 'grandTotal', 'collectedTotal', 'doctorList'));
    }
}
