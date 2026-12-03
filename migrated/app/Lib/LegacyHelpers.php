<?php
/**
 * MedCare CRM - Utility Functions (migrated to PHP 8.3).
 *
 * PHP 8.3 compatibility changes (behaviour preserved unless noted):
 *  - get_magic_quotes_gpc() removed (always false since PHP 5.4; removed in 8.0)
 *  - eregi()/ereg() -> preg_match() with the same patterns
 *  - split()        -> explode()
 *  - implode($pieces, $glue) -> implode($glue, $pieces)
 *  - calculate_invoice_total(): dead default on $discount_percent removed (PHP 8.0 deprecation);
 *    MED-103: GST applied after insurance, total never negative
 *  - csv_safe_cell() / render_report_csv(): MED-104 RFC 4180 export with formula-injection guard
 *  - mcrypt_encrypt() -> openssl_encrypt() (AES-256-GCM)
 *  - log_crm_event() now redacts PII / card data before writing to disk (PCI DSS)
 */

/**
 * Trim user input. The magic-quotes branch was dead code (feature removed in PHP 5.4).
 */
function sanitize_input($value)
{
    return trim((string) $value);
}

/**
 * Validate email (same pattern as the legacy eregi() call, case-insensitive).
 */
function validate_email_legacy($email)
{
    return preg_match('/^[a-z0-9._-]+@[a-z0-9.-]+\.[a-z]{2,6}$/i', (string) $email) === 1;
}

/**
 * Validate phone number (same pattern as the legacy ereg() call).
 */
function validate_phone_legacy($phone)
{
    return preg_match('/^\+?[0-9\-]{7,18}$/', (string) $phone) === 1;
}

/**
 * Parse comma-separated tags (split() -> explode(); same output).
 */
function parse_tags_legacy($tag_string)
{
    if (empty($tag_string)) {
        return array();
    }
    return explode(',', (string) $tag_string);
}

/**
 * Format tags list (argument order fixed for PHP 8.0).
 */
function format_tags_legacy($tags)
{
    return implode(', ', (array) $tags);
}

/**
 * Calculate invoice totals.
 *
 * PHP 8.0: the "= 0" default on $discount_percent was never usable (a required parameter follows it)
 * and is now a deprecation, so it was removed. Argument order and returned keys are unchanged.
 *
 * MED-103 (decision 2026-12-03): GST is charged on the amount the patient pays, i.e. AFTER the
 * discount and the insurance coverage are deducted, and total_due can never go negative.
 * This reproduces all four seeded invoices (INV-2026-0001..0004) to the cent. The legacy formula
 * taxed before deducting insurance and could return a negative total.
 */
function calculate_invoice_total($discount_percent, $subtotal, $insurance_coverage = 0, $tax_rate = TAX_RATE)
{
    $discount_amount = $subtotal * ($discount_percent / 100);
    $after_discount  = $subtotal - $discount_amount;
    $taxable_amount  = max(0, $after_discount - $insurance_coverage);
    $tax_amount      = round($taxable_amount * $tax_rate, 2);
    $total_due       = round($taxable_amount + $tax_amount, 2);

    return array(
        'subtotal'           => round($subtotal, 2),
        'discount_amount'    => round($discount_amount, 2),
        'insurance_coverage' => round($insurance_coverage, 2),
        'tax_amount'         => $tax_amount,
        'total_due'          => $total_due
    );
}

/**
 * MED-104: neutralise CSV formula injection (OWASP). A cell starting with = + - @ TAB or CR would be
 * evaluated as a formula by spreadsheet tools, so it is prefixed with a single quote.
 */
function csv_safe_cell($value)
{
    $value = (string) $value;
    if ($value !== '' && in_array($value[0], array('=', '+', '-', '@', "\t", "\r"), true)) {
        return "'" . $value;
    }
    return $value;
}

/**
 * MED-104: render the doctor revenue summary as RFC 4180 CSV (CRLF line endings, quotes only where
 * needed, embedded quotes doubled). Columns: Doctor, Billed, Collected, Invoices ("; "-separated).
 *
 * @param array<int, array{doctor: string, billed: float|int, collected: float|int, invoices: array<int, string>}> $doctorList
 */
function render_report_csv(array $doctorList)
{
    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, array('Doctor', 'Billed', 'Collected', 'Invoices'), ',', '"', '', "\r\n");
    foreach ($doctorList as $item) {
        fputcsv($handle, array(
            csv_safe_cell($item['doctor']),
            sprintf('%.2f', $item['billed']),
            sprintf('%.2f', $item['collected']),
            csv_safe_cell(implode('; ', $item['invoices'])),
        ), ',', '"', '', "\r\n");
    }
    rewind($handle);
    $csv = (string) stream_get_contents($handle);
    fclose($handle);
    return $csv;
}

/**
 * Derive the 256-bit note encryption key.
 * OPEN QUESTION: LEGACY_CRYPTO_KEY is a static key in source code; move it to a secret store.
 */
function note_encryption_key()
{
    return hash('sha256', LEGACY_CRYPTO_KEY, true);
}

/**
 * Encrypt a sensitive patient note (mcrypt removed in PHP 7.2 -> OpenSSL AES-256-GCM).
 *
 * Legacy note: on PHP 5.6 mcrypt_encrypt() rejected the 23-byte LEGACY_CRYPTO_KEY and returned false,
 * so the old function only ever produced '' (or plain base64 without mcrypt). It has no callers,
 * so there is no stored ciphertext to stay compatible with.
 *
 * Output: base64(iv[12] . tag[16] . ciphertext)
 */
function encrypt_note_legacy($plaintext)
{
    $iv  = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt((string) $plaintext, 'aes-256-gcm', note_encryption_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ciphertext === false) {
        throw new RuntimeException('Note encryption failed.');
    }
    return base64_encode($iv . $tag . $ciphertext);
}

/**
 * Decrypt a note produced by encrypt_note_legacy(). Returns null if the payload is invalid or tampered.
 */
function decrypt_note_legacy($payload)
{
    $raw = base64_decode((string) $payload, true);
    if ($raw === false || strlen($raw) < 28) {
        return null;
    }
    $plaintext = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', note_encryption_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plaintext === false ? null : $plaintext;
}

/**
 * Mask anything that looks like a payment card number (13-19 digits, optional spaces/dashes),
 * keeping only the last 4 digits.
 */
function mask_card_numbers($text)
{
    return preg_replace('/\b(?:\d[ -]?){9,15}(\d{4})\b/', '****$1', (string) $text);
}

/**
 * Remove PII and card data from a log context before it is written to disk.
 *  - PII keys (national_id, email, phone, address, dob, clinical notes, passwords, policy no.) -> [REDACTED]
 *  - Card keys (card_input, card_number, card, pan) -> replaced by card_last4 only
 *  - CVV / CVC values are dropped entirely
 *  - Any other string value is scrubbed for card-like digit runs
 */
function redact_log_context($context)
{
    static $piiKeys = array(
        'national_id', 'email', 'phone', 'address', 'dob', 'clinical_notes', 'notes',
        'password', 'password_hash', 'insurance_policy_no',
    );
    static $cardKeys = array('card_input', 'card_number', 'card', 'pan');
    static $dropKeys = array('cvv', 'cvc', 'cvv2', 'card_cvv');

    if (!is_array($context)) {
        return is_string($context) ? mask_card_numbers($context) : $context;
    }

    $redacted = array();
    foreach ($context as $key => $value) {
        $normalized = is_string($key) ? strtolower($key) : $key;

        if (is_string($normalized) && in_array($normalized, $dropKeys, true)) {
            continue;
        }
        if (is_string($normalized) && in_array($normalized, $cardKeys, true)) {
            $digits = preg_replace('/\D/', '', is_scalar($value) ? (string) $value : '');
            $redacted['card_last4'] = $digits !== '' ? substr($digits, -4) : '';
            continue;
        }
        if (is_string($normalized) && in_array($normalized, $piiKeys, true)) {
            $redacted[$key] = '[REDACTED]';
            continue;
        }

        $redacted[$key] = redact_log_context($value);
    }

    return $redacted;
}

/**
 * Application logger (same line format as before; context is redacted first).
 */
function log_crm_event($level, $message, $context = array())
{
    $timestamp = date('Y-m-d H:i:s');
    $line = sprintf(
        "[%s] [%s] %s %s\n",
        $timestamp,
        strtoupper((string) $level),
        mask_card_numbers($message),
        json_encode(redact_log_context($context))
    );
    @file_put_contents(LOG_FILE, $line, FILE_APPEND);
}
