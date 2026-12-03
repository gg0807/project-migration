<?php

declare(strict_types=1);

namespace MedCare\Tests\Unit;

use InvalidArgumentException;
use MedCare\Database\ConnectionFactory;
use PDO;
use PHPUnit\Framework\TestCase;

final class ConnectionFactoryTest extends TestCase
{
    public function testDefaultOptionsFollowCodingStandards(): void
    {
        $options = ConnectionFactory::defaultOptions();

        $this->assertSame(PDO::ERRMODE_EXCEPTION, $options[PDO::ATTR_ERRMODE]);
        $this->assertFalse($options[PDO::ATTR_EMULATE_PREPARES]);
        $this->assertSame(PDO::FETCH_ASSOC, $options[PDO::ATTR_DEFAULT_FETCH_MODE]);
        $this->assertStringContainsString('NO_ENGINE_SUBSTITUTION', $options[PDO::MYSQL_ATTR_INIT_COMMAND]);
    }

    public function testDsnAlwaysUsesUtf8mb4(): void
    {
        $this->assertSame(
            'mysql:host=13.126.57.110;port=3306;dbname=medcare_php8_01;charset=utf8mb4',
            ConnectionFactory::buildDsn('13.126.57.110', 3306, 'medcare_php8_01')
        );
    }

    public function testMissingPortFallsBackTo3306(): void
    {
        $this->assertStringContainsString(';port=3306;', ConnectionFactory::buildDsn('127.0.0.1', 0, 'medcare_php8_01'));
    }

    public function testEmptyHostIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ConnectionFactory::buildDsn('', 3306, 'medcare_php8_01');
    }

    public function testEmptyDatabaseIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ConnectionFactory::buildDsn('127.0.0.1', 3306, '');
    }
}
