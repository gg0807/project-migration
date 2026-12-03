<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Clinic Revenue & Doctor Utilization Report Controller (CakePHP 2.10 / PHP 5.6)
 * Used in:
 *  - Phase 5: Compatibility checklist
 *  - Phase 6: AI-assisted migration workshop
 *  - Phase 9: Maintenance ticket MED-104
 *  - Phase 11: Capstone (MED-105)
 *
 * Intentional PHP 5.x -> 8.x blockers:
 *  1. mysql_* calls via LegacyDb
 *  2. each() loop (removed in PHP 8.0)
 *  3. create_function() (removed in PHP 8.0)
 *  4. switch statement using 'continue' expecting to skip outer loop (Warning in PHP 7.3+)
 *  5. implode($array, '; ') reversed arguments (removed in PHP 8.0)
 *  6. Undefined array keys $this->request->query['from'] / ['to']
 */
class ReportsController extends AppController {
    public $uses = array('Invoice');

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();

        $from = $this->request->query['from']; // PHP 8 warning if not set
        $to   = $this->request->query['to'];   // PHP 8 warning if not set

        $where = "i.tenant_id = $tenantId";
        if ($from != '' && $to != '') {
            $where .= " AND i.issued_date BETWEEN '" . db_escape($from) . "' AND '" . db_escape($to) . "'";
        }

        $sql = "SELECT i.invoice_no, i.status, i.total_due, i.amount_paid, i.issued_date, "
             . "p.mrn, p.first_name, p.last_name, u.full_name AS doctor_name "
             . "FROM invoices i "
             . "JOIN patients p ON p.id = i.patient_id "
             . "LEFT JOIN appointments a ON a.id = i.appointment_id "
             . "LEFT JOIN users u ON u.id = a.doctor_id "
             . "WHERE $where "
             . "ORDER BY i.issued_date DESC";

        $rows = db_fetch_all(db_query($sql));

        $summaryByDoctor = array();
        $grandTotal      = 0;
        $collectedTotal  = 0;

        // Legacy each() + switch/continue trap
        reset($rows);
        while (list($k, $row) = each($rows)) {
            switch ($row['status']) {
                case 'void':
                    // PHP 7.3+ Warning: "continue" targeting switch is equivalent to "break"
                    continue;
                case 'paid':
                case 'partial':
                case 'unpaid':
                    $doc = !empty($row['doctor_name']) ? $row['doctor_name'] : 'Unassigned';
                    if (!isset($summaryByDoctor[$doc])) {
                        $summaryByDoctor[$doc] = array('doctor' => $doc, 'billed' => 0, 'collected' => 0, 'invoices' => array());
                    }
                    $summaryByDoctor[$doc]['billed']     += (float)$row['total_due'];
                    $summaryByDoctor[$doc]['collected']  += (float)$row['amount_paid'];
                    $summaryByDoctor[$doc]['invoices'][]  = $row['invoice_no'];
                    $grandTotal     += (float)$row['total_due'];
                    $collectedTotal += (float)$row['amount_paid'];
                    break;
            }
        }

        // Legacy create_function() sort (removed in PHP 8.0) + float subtraction truncation trap
        $doctorList = array_values($summaryByDoctor);
        if (count($doctorList) > 1) {
            usort($doctorList, create_function('$a, $b', 'return $b["billed"] - $a["billed"];'));
        }

        // Optional CSV export
        if (isset($this->request->query['export']) && $this->request->query['export'] == 'csv') {
            $this->autoRender = false;
            $this->response->type('text/csv');
            $this->response->header('Content-Disposition', 'attachment; filename="clinic_report.csv"');
            $csv = "Doctor,Billed,Collected,Invoices\n";
            foreach ($doctorList as $item) {
                // Reversed implode() arguments (removed in PHP 8.0)
                $invList = implode($item['invoices'], '; ');
                $csv .= sprintf("\"%s\",%.2f,%.2f,\"%s\"\n", $item['doctor'], $item['billed'], $item['collected'], $invList);
            }
            $this->response->body($csv);
            return $this->response;
        }

        $this->set(compact('tenantId', 'from', 'to', 'grandTotal', 'collectedTotal', 'doctorList'));
    }
}
