<?php
App::uses('AppController', 'Controller');

use MedCare\Service\BillingService;

/**
 * MedCare CRM - Billing & Invoices Controller (PHP 8.3)
 *
 * PHP 8.3 changes: request keys read with ?? '' / ?? 0. calculate_invoice_total() is called with
 * the same argument order (MED-103: GST is now applied after insurance - see LegacyHelpers.php).
 * Strangler-Fig (guide Phase 8): invoice listing and payment recording are delegated to
 * MedCare\Service\BillingService (transaction, MED-103 rules, audit trail, PCI-safe logging).
 */
class BillingController extends AppController {
    public $uses = array();

    private ?BillingService $billing = null;

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $notice   = '';
        $data     = (array) $this->request->data;
        $action   = $data['action'] ?? '';

        if ($this->request->is('post') && $action === 'record_payment') {
            try {
                $res = $this->billingService()->recordPayment(
                    $tenantId,
                    (int) ($data['invoice_id'] ?? 0),
                    (float) ($data['amount'] ?? 0),
                    (string) ($data['payment_method'] ?? ''),
                    $this->currentUserId(),
                    (string) ($data['card_number'] ?? ''),
                    $this->request->clientIp()
                );
                $notice = 'Payment recorded (' . $res['reference_no'] . '). New status: ' . $res['status'];
            } catch (InvalidArgumentException $e) {
                $notice = 'Payment error: ' . $e->getMessage();
            } catch (PDOException $e) {
                // Rolled back by the service. Details go to the PHP error log only, never to the browser.
                error_log('[DB ERROR] recordPayment rolled back: ' . $e->getMessage());
                $notice = 'Payment error: Failed to record payment';
            }
        }

        if ($this->request->is('post') && $action === 'preview_total') {
            $calc = calculate_invoice_total(
                (float) ($data['discount_percent'] ?? 0),
                (float) ($data['subtotal'] ?? 0),
                (float) ($data['insurance_coverage'] ?? 0)
            );
            $notice = 'Preview Total Due: $' . number_format($calc['total_due'], 2)
                    . ' (Tax: $' . number_format($calc['tax_amount'], 2) . ')';
        }

        $status = isset($this->request->query['status']) ? (string) $this->request->query['status'] : null;
        try {
            $invoices = $this->billingService()->listInvoices($tenantId, $status);
        } catch (PDOException $e) {
            error_log('[DB ERROR] listInvoices failed: ' . $e->getMessage());
            $invoices = array();
            $notice   = $notice !== '' ? $notice : 'Error: invoices are temporarily unavailable.';
        }

        $this->set(compact('tenantId', 'notice', 'status', 'invoices'));
    }

    /**
     * Built on the shared LegacyDb PDO connection; protected so it is not routable as an action.
     */
    protected function billingService(): BillingService {
        return $this->billing ??= new BillingService(db_connection(), log_crm_event(...));
    }
}
