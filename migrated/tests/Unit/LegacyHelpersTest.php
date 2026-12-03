<?php

declare(strict_types=1);

namespace MedCare\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;

/**
 * Characterisation + compatibility tests for app/Lib/LegacyHelpers.php on PHP 8.3.
 */
final class LegacyHelpersTest extends TestCase
{
    /**
     * MED-103 rule: GST (TAX_RATE = 0.09) on (subtotal - discount - insurance), never negative.
     * The four seed cases reproduce INV-2026-0001..0004 from database/seed_php8_tables.sql.
     *
     * @return array<string, array{float, float, float, array<string, float>}>
     */
    public static function invoiceTotalProvider(): array
    {
        return [
            'standard (no discount, no insurance)' => [0.0, 100.0, 0.0, [
                'subtotal' => 100.0, 'discount_amount' => 0.0, 'insurance_coverage' => 0.0, 'tax_amount' => 9.0, 'total_due' => 109.0,
            ]],
            'seed INV-2026-0001: discount + insurance, tax after insurance' => [10.0, 80.0, 20.0, [
                'subtotal' => 80.0, 'discount_amount' => 8.0, 'insurance_coverage' => 20.0, 'tax_amount' => 4.68, 'total_due' => 56.68,
            ]],
            'seed INV-2026-0002: insurance only' => [0.0, 60.0, 30.0, [
                'subtotal' => 60.0, 'discount_amount' => 0.0, 'insurance_coverage' => 30.0, 'tax_amount' => 2.70, 'total_due' => 32.70,
            ]],
            'seed INV-2026-0003: discount, tax rounding' => [5.0, 95.0, 0.0, [
                'subtotal' => 95.0, 'discount_amount' => 4.75, 'insurance_coverage' => 0.0, 'tax_amount' => 8.12, 'total_due' => 98.37,
            ]],
            'seed INV-2026-0004: insurance only' => [0.0, 110.0, 50.0, [
                'subtotal' => 110.0, 'discount_amount' => 0.0, 'insurance_coverage' => 50.0, 'tax_amount' => 5.40, 'total_due' => 65.40,
            ]],
            'insurance exceeds the bill: total floored at 0' => [0.0, 60.0, 100.0, [
                'subtotal' => 60.0, 'discount_amount' => 0.0, 'insurance_coverage' => 100.0, 'tax_amount' => 0.0, 'total_due' => 0.0,
            ]],
        ];
    }

    /**
     * @param array<string, float> $expected
     */
    #[DataProvider('invoiceTotalProvider')]
    public function testCalculateInvoiceTotalAppliesTaxAfterInsurance(float $discount, float $subtotal, float $insurance, array $expected): void
    {
        $this->assertEqualsWithDelta($expected, calculate_invoice_total($discount, $subtotal, $insurance), 0.00001);
    }

    public function testCalculateInvoiceTotalUsesTaxRateConstantByDefault(): void
    {
        $this->assertSame(0.09, TAX_RATE);
        $this->assertEqualsWithDelta(10.0, calculate_invoice_total(0, 100.0, 0, 0.10)['tax_amount'], 0.00001);
    }

    public function testCalculateInvoiceTotalHasNoOptionalBeforeRequiredParameter(): void
    {
        $params = (new ReflectionFunction('calculate_invoice_total'))->getParameters();

        $this->assertSame(['discount_percent', 'subtotal', 'insurance_coverage', 'tax_rate'], array_map(static fn ($p) => $p->getName(), $params));
        $this->assertFalse($params[0]->isOptional());
        $this->assertFalse($params[1]->isOptional());
    }

    public function testSanitizeInputTrimsAndAcceptsNull(): void
    {
        $this->assertSame('Daniel', sanitize_input("  Daniel \n"));
        $this->assertSame('', sanitize_input(null));
    }

    public function testValidateEmailMatchesLegacyEregiPattern(): void
    {
        $this->assertTrue(validate_email_legacy('daniel.chua@example.test'));
        $this->assertTrue(validate_email_legacy('ALICIA.TAN@SUNRISE.EXAMPLE.TEST'));
        $this->assertFalse(validate_email_legacy('not-an-email'));
        $this->assertFalse(validate_email_legacy('a@b.toolongtld'));
    }

    public function testValidatePhoneMatchesLegacyEregPattern(): void
    {
        $this->assertTrue(validate_phone_legacy('+65-8000-0101'));
        $this->assertTrue(validate_phone_legacy('80000101'));
        $this->assertFalse(validate_phone_legacy('123'));
        $this->assertFalse(validate_phone_legacy('phone 8000'));
    }

    public function testParseAndFormatTags(): void
    {
        $this->assertSame([], parse_tags_legacy(''));
        $this->assertSame(['vip', 'diabetic', 'follow-up'], parse_tags_legacy('vip,diabetic,follow-up'));
        $this->assertSame('INV-2026-0001, INV-2026-0002', format_tags_legacy(['INV-2026-0001', 'INV-2026-0002']));
        $this->assertSame('', format_tags_legacy([]));
    }

    public function testNoteEncryptionRoundTripsAndDetectsTampering(): void
    {
        $note = 'Synthetic clinical note: BP 122/78';

        $first  = encrypt_note_legacy($note);
        $second = encrypt_note_legacy($note);

        $this->assertNotSame($note, base64_decode($first, true));
        $this->assertNotSame($first, $second, 'A fresh IV must be used for every encryption.');
        $this->assertSame($note, decrypt_note_legacy($first));

        $raw = base64_decode($first, true);
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
        $this->assertNull(decrypt_note_legacy(base64_encode($raw)));
        $this->assertNull(decrypt_note_legacy('not-base64!!'));
    }

    public function testRedactLogContextRemovesPiiAndKeepsOnlyCardLast4(): void
    {
        $context = [
            'invoice_id' => 2,
            'amount'     => 17.7,
            'card_input' => 'TEST-4111-XXXX-XXXX-4242',
            'cvv'        => '123',
            'payload'    => [
                'mrn'         => 'MRN-1003',
                'national_id' => 'S7000003C',
                'email'       => 'raymond.koh@example.test',
                'phone'       => '+65-8000-0103',
                'address'     => '5 Clementi Ave',
                'dob'         => '1970-11-05',
            ],
        ];

        $redacted = redact_log_context($context);
        $json     = (string) json_encode($redacted);

        $this->assertSame('4242', $redacted['card_last4']);
        $this->assertArrayNotHasKey('card_input', $redacted);
        $this->assertArrayNotHasKey('cvv', $redacted);
        $this->assertSame('MRN-1003', $redacted['payload']['mrn']);
        foreach (['S7000003C', 'raymond.koh@example.test', '+65-8000-0103', 'Clementi', '1970-11-05', '4111'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }

    public function testCsvSafeCellNeutralisesFormulaPrefixes(): void
    {
        $this->assertSame("'=HYPERLINK(\"http://x\")", csv_safe_cell('=HYPERLINK("http://x")'));
        $this->assertSame("'+1+1", csv_safe_cell('+1+1'));
        $this->assertSame("'-2+3", csv_safe_cell('-2+3'));
        $this->assertSame("'@SUM(A1)", csv_safe_cell('@SUM(A1)'));
        $this->assertSame('Dr. Kevin Lim', csv_safe_cell('Dr. Kevin Lim'));
        $this->assertSame('INV-2026-0001; INV-2026-0002', csv_safe_cell('INV-2026-0001; INV-2026-0002'));
        $this->assertSame('', csv_safe_cell(''));
    }

    public function testRenderReportCsvIsRfc4180(): void
    {
        $csv = render_report_csv([
            ['doctor' => 'Dr. Kevin Lim', 'billed' => 187.75, 'collected' => 71.68, 'invoices' => ['INV-2026-0003', 'INV-2026-0002']],
            ['doctor' => 'Dr. "Quoted", Name', 'billed' => 10, 'collected' => 0, 'invoices' => []],
            ['doctor' => '=cmd|calc', 'billed' => 0.5, 'collected' => 0.5, 'invoices' => ['INV-9']],
        ]);

        $this->assertSame(
            "Doctor,Billed,Collected,Invoices\r\n"
            . "\"Dr. Kevin Lim\",187.75,71.68,\"INV-2026-0003; INV-2026-0002\"\r\n"
            . "\"Dr. \"\"Quoted\"\", Name\",10.00,0.00,\r\n"
            . "'=cmd|calc,0.50,0.50,INV-9\r\n",
            $csv
        );
    }

    public function testRenderReportCsvWithNoDoctorsHasHeaderOnly(): void
    {
        $this->assertSame("Doctor,Billed,Collected,Invoices\r\n", render_report_csv([]));
    }

    public function testMaskCardNumbersOnlyTouchesCardLikeDigitRuns(): void
    {
        $this->assertSame('card ****4242', mask_card_numbers('card 4111 1111 1111 4242'));
        $this->assertSame('card ****4242', mask_card_numbers('card 4111111111114242'));
        $this->assertSame('phone +65-8000-0101 INV-2026-0002', mask_card_numbers('phone +65-8000-0101 INV-2026-0002'));
    }
}
