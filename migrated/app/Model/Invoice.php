<?php
App::uses('AppModel', 'Model');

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
 * Unchanged business rules: paid/partial status rule, reference number format, return shape.
 */
class Invoice extends AppModel {
    public $useTable = 'invoices';

    public function listInvoices($tenantId, $status = null) {
        $guard = new LegacyTenantGuard((int) $tenantId);
        $scopedTenantId = $guard->getTenantId();

        $sql = "SELECT i.*, p.first_name, p.last_name, p.mrn "
             . "FROM invoices i "
             . "JOIN patients p ON p.id = i.patient_id "
             . "WHERE i.tenant_id = :tenant_id";
        $params = array(':tenant_id' => $scopedTenantId);

        if ($status !== null && $status !== '') {
            $sql .= " AND i.status = :status";
            $params[':status'] = (string) $status;
        }

        $invoices = db_fetch_all(db_query($sql, $params));

        // Highest total_due first (same order the legacy create_function() comparator produced)
        if (count($invoices) > 1) {
            usort($invoices, fn (array $a, array $b): int => (float) $b['total_due'] <=> (float) $a['total_due']);
        }

        return $invoices;
    }

    /**
     * Record a patient payment against an invoice.
     *
     * @return array{reference_no: string, new_paid: float, status: string}|array{error: string}
     */
    public function recordPayment($tenantId, $invoiceId, $amount, $paymentMethod, $recordedBy, $cardNumber = '', $ipAddress = null) {
        $tenantId    = (int) $tenantId;
        $invoiceId   = (int) $invoiceId;
        $amount      = round((float) $amount, 2);
        $amountCents = self::toCents($amount);
        $method      = (string) $paymentMethod;
        $userId      = (int) $recordedBy;

        // MED-103: reject zero / negative payments before touching the database
        if ($amountCents <= 0) {
            return array('error' => 'Payment amount must be greater than zero');
        }

        $pdo = db_connection();

        try {
            $pdo->beginTransaction();

            // Lock the invoice row (tenant-scoped) so concurrent payments cannot interleave.
            $select = $pdo->prepare(
                "SELECT * FROM invoices WHERE id = :id AND tenant_id = :tenant_id LIMIT 1 FOR UPDATE"
            );
            $select->execute(array(':id' => $invoiceId, ':tenant_id' => $tenantId));
            $invoice = $select->fetch(PDO::FETCH_ASSOC);

            if (!is_array($invoice)) {
                $pdo->rollBack();
                return array('error' => 'Invoice not found');
            }

            // MED-103: reject overpayment (an already-paid invoice has a remaining balance of 0)
            $totalDueCents  = self::toCents($invoice['total_due']);
            $paidCents      = self::toCents($invoice['amount_paid']);
            $remainingCents = $totalDueCents - $paidCents;
            if ($amountCents > $remainingCents) {
                $pdo->rollBack();
                return array('error' => sprintf('Payment exceeds the remaining balance of $%.2f', max(0, $remainingCents) / 100));
            }

            $ref = 'PAY-' . date('YmdHis') . '-' . rand(100, 999);

            // Step 1: insert payment
            $insert = $pdo->prepare(
                "INSERT INTO payments (tenant_id, invoice_id, amount, payment_method, reference_no, recorded_by) "
                . "VALUES (:tenant_id, :invoice_id, :amount, :payment_method, :reference_no, :recorded_by)"
            );
            $insert->execute(array(
                ':tenant_id'      => $tenantId,
                ':invoice_id'     => $invoiceId,
                ':amount'         => $amount,
                ':payment_method' => $method,
                ':reference_no'   => $ref,
                ':recorded_by'    => $userId,
            ));

            // Step 2: update invoice totals (same paid/partial rule as before, compared in cents)
            $newPaidCents = $paidCents + $amountCents;
            $newPaid      = round($newPaidCents / 100, 2);
            $newStatus    = ($newPaidCents >= $totalDueCents) ? 'paid' : 'partial';

            $updateSql = ($newStatus === 'paid')
                ? "UPDATE invoices SET amount_paid = :amount_paid, status = :status, paid_at = NOW() WHERE id = :id AND tenant_id = :tenant_id"
                : "UPDATE invoices SET amount_paid = :amount_paid, status = :status, paid_at = NULL WHERE id = :id AND tenant_id = :tenant_id";
            $update = $pdo->prepare($updateSql);
            $update->execute(array(
                ':amount_paid' => $newPaid,
                ':status'      => $newStatus,
                ':id'          => $invoiceId,
                ':tenant_id'   => $tenantId,
            ));

            // Step 3 (MED-103): audit trail in the same transaction - never any card data
            $audit = $pdo->prepare(
                "INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, details, ip_address) "
                . "VALUES (:tenant_id, :user_id, 'RECORD_PAYMENT', 'invoice', :entity_id, :details, :ip_address)"
            );
            $audit->execute(array(
                ':tenant_id'  => $tenantId,
                ':user_id'    => $userId,
                ':entity_id'  => $invoiceId,
                ':details'    => sprintf('Payment %s of %.2f via %s; invoice status %s', $ref, $amount, $method, $newStatus),
                ':ip_address' => $ipAddress !== null && $ipAddress !== '' ? substr((string) $ipAddress, 0, 45) : null,
            ));

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[DB ERROR] recordPayment rolled back: ' . $e->getMessage());
            return array('error' => 'Failed to record payment');
        }

        // Step 4: application log - card input is reduced to card_last4 by log_crm_event()
        log_crm_event('info', 'Payment recorded', array(
            'invoice_id' => $invoiceId,
            'amount'     => $amount,
            'method'     => $method,
            'card_input' => $cardNumber
        ));

        return array(
            'reference_no' => $ref,
            'new_paid'     => $newPaid,
            'status'       => $newStatus
        );
    }

    /**
     * Money as integer cents, so comparisons never suffer float drift (e.g. 15.00 + 17.70 vs 32.70).
     */
    private static function toCents($value): int {
        return (int) round((float) $value * 100);
    }

    /**
     * Count line items (legacy count(null) returned 0; PHP 8 throws a TypeError instead).
     */
    public function countBillableItems($items = null) {
        return is_countable($items) ? count($items) : 0;
    }
}
