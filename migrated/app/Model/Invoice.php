<?php
App::uses('AppModel', 'Model');

use MedCare\Service\BillingService;

/**
 * Invoice / Billing Model (PHP 8.3)
 *
 * Changes from the PHP 5.6 version:
 *  - create_function() sort -> arrow function with <=> (same descending total_due order)
 *  - count(null) -> is_countable() guard (still returns 0 for null)
 *  - mysql_* / db_escape() interpolation -> PDO prepared statements
 *  - recordPayment() (MED-103): payment insert + invoice update + audit_logs insert run in ONE
 *    transaction with a SELECT ... FOR UPDATE row lock; amounts <= 0 and amounts above the
 *    remaining balance are rejected; money is compared in integer cents
 *  - Card input is never logged; only card_last4 reaches app.log (PCI DSS)
 *
 * Strangler-Fig (guide Phase 8): the SQL and the payment transaction now live in
 * MedCare\Service\BillingService. This model is a facade that keeps the legacy contract for
 * remaining callers: rejections and database failures come back as ['error' => ...], not exceptions.
 * New code should use BillingService directly.
 */
class Invoice extends AppModel {
    public $useTable = 'invoices';

    public function listInvoices($tenantId, $status = null) {
        $guard = new LegacyTenantGuard((int) $tenantId);

        try {
            return $this->billing()->listInvoices($guard->getTenantId(), $status === null ? null : (string) $status);
        } catch (PDOException $e) {
            error_log('[DB ERROR] listInvoices failed: ' . $e->getMessage());
            return array();
        }
    }

    /**
     * Record a patient payment against an invoice.
     *
     * @return array{reference_no: string, new_paid: float, status: string}|array{error: string}
     */
    public function recordPayment($tenantId, $invoiceId, $amount, $paymentMethod, $recordedBy, $cardNumber = '', $ipAddress = null) {
        try {
            $result = $this->billing()->recordPayment(
                (int) $tenantId,
                (int) $invoiceId,
                (float) $amount,
                (string) $paymentMethod,
                (int) $recordedBy,
                (string) $cardNumber,
                $ipAddress !== null ? (string) $ipAddress : null
            );
        } catch (InvalidArgumentException $e) {
            // Business-rule rejection (amount, balance, unknown invoice): nothing was written.
            return array('error' => $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[DB ERROR] recordPayment rolled back: ' . $e->getMessage());
            return array('error' => 'Failed to record payment');
        }

        return array(
            'reference_no' => $result['reference_no'],
            'new_paid'     => $result['new_paid'],
            'status'       => $result['status'],
        );
    }

    /**
     * Count line items (legacy count(null) returned 0; PHP 8 throws a TypeError instead).
     */
    public function countBillableItems($items = null) {
        return is_countable($items) ? count($items) : 0;
    }

    /**
     * Built per call on the current shared LegacyDb connection (tests swap it via db_set_connection()).
     */
    private function billing(): BillingService {
        return new BillingService(db_connection(), log_crm_event(...));
    }
}
