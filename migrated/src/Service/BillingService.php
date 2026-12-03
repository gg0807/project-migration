<?php

declare(strict_types=1);

namespace MedCare\Service;

use Closure;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Invoice listing and transactional payment recording for one clinic (tenant).
 *
 * Extracted from app/Model/Invoice.php (Strangler-Fig step, guide Phase 8). The MED-103 rules
 * are unchanged from the Invoice model:
 *  - amounts <= 0 and amounts above the remaining balance (total_due - amount_paid) are rejected;
 *    money is compared in integer cents
 *  - payment insert + invoice update + audit_logs insert run in ONE transaction, with the invoice
 *    row locked by SELECT ... FOR UPDATE; any failure rolls the whole transaction back
 *  - paid/partial status rule, reference number format and result shape are unchanged
 *  - void invoices are NOT rejected for being void (product-owner decision, MIGRATION_NOTES.md;
 *    pending Finance sign-off)
 *  - card data: only the last 4 digits are kept, and they only reach the application log,
 *    never the database
 *
 * Errors: business-rule rejections throw InvalidArgumentException (nothing is written);
 * database failures are rolled back and rethrown unchanged.
 */
final class BillingService
{
    /** @var (Closure(string, string, array<string, mixed>): void)|null */
    private readonly ?Closure $logEvent;

    /**
     * @param (Closure(string, string, array<string, mixed>): void)|null $logEvent
     *        application logger (level, message, context), e.g. log_crm_event(...); null = no logging
     */
    public function __construct(private readonly PDO $pdo, ?Closure $logEvent = null)
    {
        $this->logEvent = $logEvent;
    }

    /**
     * Invoices of $tenantId with the patient's name and MRN, highest total_due first.
     *
     * @param string|null $status exact invoice status; null or '' = all statuses
     * @return list<array<string, mixed>>
     */
    public function listInvoices(int $tenantId, ?string $status = null): array
    {
        $sql = 'SELECT i.*, p.first_name, p.last_name, p.mrn '
             . 'FROM invoices i '
             . 'JOIN patients p ON p.id = i.patient_id '
             . 'WHERE i.tenant_id = :tenant_id';
        $params = [':tenant_id' => $tenantId];

        if ($status !== null && $status !== '') {
            $sql .= ' AND i.status = :status';
            $params[':status'] = $status;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        /** @var list<array<string, mixed>> $invoices */
        $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Highest total_due first (same order as the legacy create_function() comparator); <=> keeps cents.
        usort($invoices, static fn (array $a, array $b): int => (float) $b['total_due'] <=> (float) $a['total_due']);

        return $invoices;
    }

    /**
     * Records a payment against an invoice of $tenantId.
     *
     * @param string $cardLast4 card input as typed (any format); only its last 4 digits are kept
     * @return array{payment_id: int, reference_no: string, new_paid: float, status: string}
     * @throws InvalidArgumentException when the payment is rejected (nothing written)
     * @throws Throwable on database failure (transaction rolled back)
     */
    public function recordPayment(
        int $tenantId,
        int $invoiceId,
        float $amount,
        string $paymentMethod,
        int $recordedBy,
        string $cardLast4 = '',
        ?string $ipAddress = null
    ): array {
        $amount      = round($amount, 2);
        $amountCents = self::toCents($amount);

        // MED-103: reject zero / negative payments before touching the database
        if ($amountCents <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero');
        }

        $this->pdo->beginTransaction();
        try {
            // Lock the invoice row (tenant-scoped) so concurrent payments cannot interleave.
            $select = $this->pdo->prepare(
                'SELECT total_due, amount_paid FROM invoices WHERE id = :id AND tenant_id = :tenant_id LIMIT 1 FOR UPDATE'
            );
            $select->execute([':id' => $invoiceId, ':tenant_id' => $tenantId]);
            $invoice = $select->fetch(PDO::FETCH_ASSOC);

            if (!is_array($invoice)) {
                throw new InvalidArgumentException('Invoice not found');
            }

            // MED-103: reject overpayment (an already-paid invoice has a remaining balance of 0)
            $totalDueCents  = self::toCents($invoice['total_due']);
            $paidCents      = self::toCents($invoice['amount_paid']);
            $remainingCents = $totalDueCents - $paidCents;
            if ($amountCents > $remainingCents) {
                throw new InvalidArgumentException(
                    sprintf('Payment exceeds the remaining balance of $%.2f', max(0, $remainingCents) / 100)
                );
            }

            $reference = 'PAY-' . date('YmdHis') . '-' . random_int(100, 999);

            // Step 1: insert payment
            $this->pdo->prepare(
                'INSERT INTO payments (tenant_id, invoice_id, amount, payment_method, reference_no, recorded_by) '
                . 'VALUES (:tenant_id, :invoice_id, :amount, :payment_method, :reference_no, :recorded_by)'
            )->execute([
                ':tenant_id'      => $tenantId,
                ':invoice_id'     => $invoiceId,
                ':amount'         => $amount,
                ':payment_method' => $paymentMethod,
                ':reference_no'   => $reference,
                ':recorded_by'    => $recordedBy,
            ]);
            $paymentId = (int) $this->pdo->lastInsertId();

            // Step 2: update invoice totals (unchanged paid/partial rule, compared in cents)
            $newPaidCents = $paidCents + $amountCents;
            $newPaid      = round($newPaidCents / 100, 2);
            $newStatus    = $newPaidCents >= $totalDueCents ? 'paid' : 'partial';

            $this->pdo->prepare(
                $newStatus === 'paid'
                    ? 'UPDATE invoices SET amount_paid = :amount_paid, status = :status, paid_at = NOW() WHERE id = :id AND tenant_id = :tenant_id'
                    : 'UPDATE invoices SET amount_paid = :amount_paid, status = :status, paid_at = NULL WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                ':amount_paid' => $newPaid,
                ':status'      => $newStatus,
                ':id'          => $invoiceId,
                ':tenant_id'   => $tenantId,
            ]);

            // Step 3 (MED-103): audit trail in the same transaction - never any card data
            $this->pdo->prepare(
                'INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, details, ip_address) '
                . "VALUES (:tenant_id, :user_id, 'RECORD_PAYMENT', 'invoice', :entity_id, :details, :ip_address)"
            )->execute([
                ':tenant_id'  => $tenantId,
                ':user_id'    => $recordedBy,
                ':entity_id'  => $invoiceId,
                ':details'    => sprintf('Payment %s of %.2f via %s; invoice status %s', $reference, $amount, $paymentMethod, $newStatus),
                ':ip_address' => $ipAddress !== null && $ipAddress !== '' ? substr($ipAddress, 0, 45) : null,
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Step 4: application log after commit - card data reduced to the last 4 digits (PCI DSS)
        if ($this->logEvent !== null) {
            ($this->logEvent)('info', 'Payment recorded', [
                'invoice_id' => $invoiceId,
                'amount'     => $amount,
                'method'     => $paymentMethod,
                'card_last4' => self::cardLast4($cardLast4),
            ]);
        }

        return [
            'payment_id'   => $paymentId,
            'reference_no' => $reference,
            'new_paid'     => $newPaid,
            'status'       => $newStatus,
        ];
    }

    /**
     * Last 4 digits of whatever was typed ('4111 1111 1111 4242' -> '4242'); '' when there are no digits.
     */
    public static function cardLast4(string $cardInput): string
    {
        $digits = (string) preg_replace('/\D/', '', $cardInput);

        return $digits === '' ? '' : substr($digits, -4);
    }

    /**
     * Money as integer cents, so comparisons never suffer float drift (e.g. 15.00 + 17.70 vs 32.70).
     */
    private static function toCents(mixed $value): int
    {
        return (int) round((float) $value * 100);
    }
}
