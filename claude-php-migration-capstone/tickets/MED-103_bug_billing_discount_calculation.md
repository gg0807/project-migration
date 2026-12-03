# Ticket MED-103: Invoice Payment Deadlock Leaves Orphaned Payment & Wrong Tax Calculation

- **Type**: Bug (High Priority — Financial Integrity)
- **Reported By**: Finance Team
- **Environment**: Production (`CakePHP 2.10`, `PHP 5.6`, `MySQL 5.7`)
- **Related Files**: `app/Controller/BillingController.php`, `app/Model/Invoice.php`, `app/Lib/LegacyHelpers.php`, `app/tmp/logs/app.log`

## Reported Behaviour
1. On 15 Oct 2026 (`app/tmp/logs/app.log`), a MySQL deadlock occurred while updating `invoices` for `INV-2026-0002` after inserting into `payments`. The payment row remained in `payments`, but `invoices.amount_paid` and `invoices.status` were **not** updated.
2. Receptionists can accidentally submit a negative payment (`-50.00`) or overpay an invoice without any error.
3. `calculate_invoice_total()` in `app/Lib/LegacyHelpers.php` calculates GST (9%) before deducting insurance coverage, and allows a negative `total_due` when insurance exceeds the discounted subtotal.
4. `Invoice::recordPayment()` logs the raw `card_input` field to `app/tmp/logs/app.log` — flagged as a **PCI DSS violation**.

## Expected Behaviour
1. Payment recording (`INSERT payments` + `UPDATE invoices` + `audit_logs`) must execute inside a database transaction (`PDO::beginTransaction()` / `commit()` / `rollBack()`).
2. Reject payment amounts `<= 0` or exceeding remaining balance (`total_due - amount_paid`).
3. Never log raw card numbers; mask or omit `card_input` in `app/tmp/logs/app.log`.
4. Confirm with Finance whether GST applies before or after insurance deduction before changing `calculate_invoice_total()`. (Flag as a clarification question!)
