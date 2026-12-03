<?php

declare(strict_types=1);

namespace MedCare\Tests\Unit;

use MedCare\Config\EnvLoader;
use PHPUnit\Framework\TestCase;

final class EnvLoaderTest extends TestCase
{
    public function testParseLine(): void
    {
        $this->assertSame(['DB_HOST', '127.0.0.1'], EnvLoader::parseLine('DB_HOST=127.0.0.1'));
        $this->assertSame(['DB_NAME', 'medcare_php8_01'], EnvLoader::parseLine('export DB_NAME=medcare_php8_01'));
        $this->assertSame(['DB_PASS', 'Abc#Med'], EnvLoader::parseLine('DB_PASS=Abc#Med'), 'A # inside a value is not a comment');
        $this->assertSame(['DB_PASS', 'a b # c'], EnvLoader::parseLine('DB_PASS="a b # c"'));
        $this->assertSame(['DB_PORT', '3306'], EnvLoader::parseLine('DB_PORT=3306 # default'));
        $this->assertSame(['EMPTY', ''], EnvLoader::parseLine('EMPTY='));
        $this->assertNull(EnvLoader::parseLine('# comment'));
        $this->assertNull(EnvLoader::parseLine('not a pair'));
        $this->assertNull(EnvLoader::parseLine('BAD KEY=1'));
    }

    public function testLoadSetsMissingVariablesButNeverOverridesExistingOnes(): void
    {
        $fresh    = 'MEDCARE_TEST_FRESH_' . bin2hex(random_bytes(4));
        $existing = 'MEDCARE_TEST_EXISTING_' . bin2hex(random_bytes(4));
        putenv($existing . '=from-real-env');

        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "# test\n{$fresh}=from-file\n{$existing}=from-file\n");

        try {
            $loaded = EnvLoader::load($file);

            $this->assertSame([$fresh => 'from-file'], $loaded);
            $this->assertSame('from-file', getenv($fresh));
            $this->assertSame('from-real-env', getenv($existing));
        } finally {
            unlink($file);
            putenv($fresh);
            putenv($existing);
            unset($_ENV[$fresh], $_SERVER[$fresh]);
        }
    }

    public function testMissingFileLoadsNothing(): void
    {
        $this->assertSame([], EnvLoader::load(sys_get_temp_dir() . '/does-not-exist-' . bin2hex(random_bytes(4)) . '.env'));
    }
}
