<?php

declare(strict_types=1);

namespace MedCare\Tests\Unit;

use InvalidArgumentException;
use MedCare\Service\BillingService;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * BillingService rules that need no database (the PDO double fails the test if it is touched).
 */
final class BillingServiceTest extends TestCase
{
    /**
     * @return array<string, array{float}>
     */
    public static function nonPositiveAmountProvider(): array
    {
        return [
            'zero'                     => [0.0],
            'negative'                 => [-50.0],
            'rounds to zero (0.004)'   => [0.004],
        ];
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function testNonPositiveAmountIsRejectedBeforeAnyDatabaseCall(float $amount): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects($this->never())->method($this->anything());

        $logged = [];
        $service = new BillingService($pdo, static function (string $level, string $message, array $context) use (&$logged): void {
            $logged[] = $message;
        });

        try {
            $service->recordPayment(1, 2, $amount, 'cash', 3);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Payment amount must be greater than zero', $e->getMessage());
        }
        $this->assertSame([], $logged, 'Nothing is logged for a rejected payment');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function cardInputProvider(): array
    {
        return [
            'spaced PAN'          => ['4111 1111 1111 4242', '4242'],
            'dashed test card'    => ['TEST-4111-XXXX-XXXX-4242', '4242'],
            'already last 4'      => ['4242', '4242'],
            'fewer than 4 digits' => ['42', '42'],
            'no digits'           => ['n/a', ''],
            'empty'               => ['', ''],
        ];
    }

    #[DataProvider('cardInputProvider')]
    public function testCardLast4KeepsOnlyTheLastFourDigits(string $input, string $expected): void
    {
        $this->assertSame($expected, BillingService::cardLast4($input));
    }
}
