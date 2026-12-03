<?php
App::uses('AppModel', 'Model');

/**
 * Legacy Invoice / Billing Model (CakePHP 2.10 / PHP 5.6 style)
 *
 * Intentional issues for Capstone training:
 *  - create_function() for sorting invoices (deprecated PHP 7.2, removed PHP 8.0)
 *  - count() called on possibly-null variable (TypeError in PHP 8.0)
 *  - Missing database transaction in recordPayment() (Module 8 / MED-103)
 *  - PCI DSS hazard: logs raw card_input to app/tmp/logs/app.log
 */
class Invoice extends AppModel {
    public $useTable = 'invoices';

    public function listInvoices($tenantId, $status = null) {
        $guard = new LegacyTenantGuard($tenantId);
        $scopedTenantId = $guard->getTenantId();

        $sql = "SELECT i.*, p.first_name, p.last_name, p.mrn "
             . "FROM invoices i "
             . "JOIN patients p ON p.id = i.patient_id "
             . "WHERE i.tenant_id = " . $scopedTenantId;

        if ($status !== null && $status !== '') {
            $sql .= " AND i.status = '" . db_escape($status) . "'";
        }

        $res = db_query($sql);
        $invoices = db_fetch_all($res);

        // Removed in PHP 8.0: create_function()
        if (count($invoices) > 1) {
            usort($invoices, create_function('$a, $b', '
                if ($a["total_due"] == $b["total_due"]) return 0;
                return ($a["total_due"] < $b["total_due"]) ? 1 : -1;
            '));
        }

        return $invoices;
    }

    /**
     * Record a patient payment against an invoice.
     * MED-103:
     *  - No SQL transaction around INSERT payments + UPDATE invoices + audit log
     *  - Does not reject negative or zero amounts
     *  - Allows overpayment without validation
     *  - Uses string interpolation instead of prepared statements
     */
    public function recordPayment($tenantId, $invoiceId, $amount, $paymentMethod, $recordedBy, $cardNumber = '') {
        $tenantId  = (int)$tenantId;
        $invoiceId = (int)$invoiceId;
        $amount    = (float)$amount;
        $method    = db_escape($paymentMethod);
        $userId    = (int)$recordedBy;

        $sql = "SELECT * FROM invoices WHERE id = $invoiceId AND tenant_id = $tenantId LIMIT 1";
        $res = db_query($sql);
        if (!$res || mysql_num_rows($res) == 0) {
            return array('error' => 'Invoice not found');
        }
        $invoice = mysql_fetch_assoc($res);

        $ref = 'PAY-' . date('YmdHis') . '-' . rand(100, 999);

        // Step 1: Insert payment (no transaction!)
        $insertSql = "INSERT INTO payments (tenant_id, invoice_id, amount, payment_method, reference_no, recorded_by) "
                   . "VALUES ($tenantId, $invoiceId, $amount, '$method', '$ref', $userId)";
        $ok1 = db_query($insertSql);
        if (!$ok1) {
            return array('error' => 'Failed to insert payment');
        }

        // Step 2: Update invoice totals (if this fails, payment is orphaned!)
        $newPaid = $invoice['amount_paid'] + $amount;
        $newStatus = ($newPaid >= $invoice['total_due']) ? 'paid' : 'partial';
        $paidAtSql = ($newStatus == 'paid') ? "NOW()" : "NULL";

        $updateSql = "UPDATE invoices SET amount_paid = $newPaid, status = '$newStatus', paid_at = $paidAtSql "
                   . "WHERE id = $invoiceId AND tenant_id = $tenantId";
        db_query($updateSql);

        // Step 3: PCI DSS HAZARD: Logs raw $cardNumber if provided!
        log_crm_event('info', 'Payment recorded', array(
            'invoice_id' => $invoiceId,
            'amount'     => $amount,
            'method'     => $paymentMethod,
            'card_input' => $cardNumber
        ));

        return array(
            'reference_no' => $ref,
            'new_paid'     => $newPaid,
            'status'       => $newStatus
        );
    }

    /**
     * Count line items (PHP 8.0 TypeError when $items is null).
     */
    public function countBillableItems($items = null) {
        return count($items);
    }
}
