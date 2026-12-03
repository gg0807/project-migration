<?php
App::uses('AppController', 'Controller');

use MedCare\Repository\PdoReportRepository;
use MedCare\Service\RevenueReportService;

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
 *  7. CSV export rendered as RFC 4180, CRLF, formula cells neutralised
 *
 * Strangler-Fig (guide Phase 11, MED-105): the query, the per-doctor aggregation and the CSV
 * export moved to MedCare\Service\RevenueReportService + MedCare\Repository\PdoReportRepository;
 * this controller only reads the request and chooses HTML or CSV.
 */
class ReportsController extends AppController {
    public $uses = array();

    private ?RevenueReportService $revenueReports = null;

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $from     = (string) ($this->request->query['from'] ?? '');
        $to       = (string) ($this->request->query['to'] ?? '');
        $isCsv    = ($this->request->query['export'] ?? '') === 'csv';
        $error    = '';

        try {
            $report = $this->revenueReportService()->buildDoctorSummary($tenantId, $from, $to);
        } catch (PDOException $e) {
            // Details go to the PHP error log only; never show DB errors in the browser.
            error_log('[DB ERROR] Revenue report failed: ' . $e->getMessage());
            $report = array('doctors' => array(), 'grand_total' => 0.0, 'collected_total' => 0.0, 'outstanding_total' => 0.0);
            $error  = 'Error: the revenue report is temporarily unavailable.';
        }

        // Optional CSV export (MED-104: RFC 4180 + formula-injection guard)
        if ($isCsv) {
            $this->autoRender = false;
            if ($error !== '') {
                // Never hand Finance an empty CSV that looks like a real "no revenue" export.
                $this->response->statusCode(503);
                $this->response->type('text/plain');
                $this->response->body($error);
                return $this->response;
            }
            $this->response->type('text/csv');
            $this->response->header('Content-Disposition', 'attachment; filename="clinic_report.csv"');
            $this->response->body(RevenueReportService::renderCsv($report['doctors']));
            return $this->response;
        }

        $this->set(array(
            'tenantId'         => $tenantId,
            'from'             => $from,
            'to'               => $to,
            'error'            => $error,
            'grandTotal'       => $report['grand_total'],
            'collectedTotal'   => $report['collected_total'],
            'outstandingTotal' => $report['outstanding_total'],
            'doctorList'       => $report['doctors'],
        ));
    }

    /**
     * Built on the shared LegacyDb PDO connection; protected so it is not routable as an action.
     */
    protected function revenueReportService(): RevenueReportService {
        return $this->revenueReports ??= new RevenueReportService(new PdoReportRepository(db_connection()));
    }
}
