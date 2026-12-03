<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Billing & Invoices Controller (CakePHP 2.10 / PHP 5.6)
 * Used in Phase 4 (Baseline) and Phase 8 (Database Access & Transactions - MED-103)
 */
class BillingController extends AppController {
    public $uses = array('Invoice');

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $notice   = '';

        if ($this->request->is('post') && $this->request->data['action'] == 'record_payment') {
            $res = $this->Invoice->recordPayment(
                $tenantId,
                $this->request->data['invoice_id'],
                $this->request->data['amount'],
                $this->request->data['payment_method'],
                $this->currentUserId(),
                isset($this->request->data['card_number']) ? $this->request->data['card_number'] : ''
            );
            if (isset($res['error'])) {
                $notice = 'Payment error: ' . $res['error'];
            } else {
                $notice = 'Payment recorded (' . $res['reference_no'] . '). New status: ' . $res['status'];
            }
        }

        if ($this->request->is('post') && $this->request->data['action'] == 'preview_total') {
            $calc = calculate_invoice_total(
                (float)$this->request->data['discount_percent'],
                (float)$this->request->data['subtotal'],
                (float)$this->request->data['insurance_coverage']
            );
            $notice = 'Preview Total Due: $' . number_format($calc['total_due'], 2)
                    . ' (Tax: $' . number_format($calc['tax_amount'], 2) . ')';
        }

        $status   = isset($this->request->query['status']) ? $this->request->query['status'] : null;
        $invoices = $this->Invoice->listInvoices($tenantId, $status);

        $this->set(compact('tenantId', 'notice', 'status', 'invoices'));
    }
}
