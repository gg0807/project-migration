<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Billing & Invoices Controller (PHP 8.3)
 *
 * PHP 8.3 changes: request keys read with ?? '' / ?? 0. calculate_invoice_total() is called with
 * the same argument order (MED-103: GST is now applied after insurance - see LegacyHelpers.php).
 * recordPayment() validates the amount and writes the audit trail (MED-103); the client IP is passed in.
 */
class BillingController extends AppController {
    public $uses = array('Invoice');

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $notice   = '';
        $data     = (array) $this->request->data;
        $action   = $data['action'] ?? '';

        if ($this->request->is('post') && $action === 'record_payment') {
            $res = $this->Invoice->recordPayment(
                $tenantId,
                $data['invoice_id'] ?? 0,
                $data['amount'] ?? 0,
                $data['payment_method'] ?? '',
                $this->currentUserId(),
                $data['card_number'] ?? '',
                $this->request->clientIp()
            );
            if (isset($res['error'])) {
                $notice = 'Payment error: ' . $res['error'];
            } else {
                $notice = 'Payment recorded (' . $res['reference_no'] . '). New status: ' . $res['status'];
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

        $status   = isset($this->request->query['status']) ? (string) $this->request->query['status'] : null;
        $invoices = $this->Invoice->listInvoices($tenantId, $status);

        $this->set(compact('tenantId', 'notice', 'status', 'invoices'));
    }
}
