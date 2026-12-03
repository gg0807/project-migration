<?php

declare(strict_types=1);

namespace MedCare\Tests\Unit;

use LegacyTenantGuard;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class LegacyTenantGuardTest extends TestCase
{
    public function testConstructorSetsTenantIdOnPhp8(): void
    {
        // On PHP 8 the old PHP 4-style constructor was never called and this returned 0.
        $this->assertSame(1, (new LegacyTenantGuard(1))->getTenantId());
        $this->assertSame(2, (new LegacyTenantGuard(2))->getTenantId());
    }

    public function testUsesRealConstructorAndTypedProperty(): void
    {
        $class = new ReflectionClass(LegacyTenantGuard::class);

        $this->assertSame('__construct', $class->getConstructor()?->getName());
        $this->assertFalse($class->hasMethod('LegacyTenantGuard'));
        $this->assertSame('int', (string) $class->getProperty('tenantId')->getType());
        $this->assertTrue($class->getProperty('tenantId')->isPrivate());
    }
}
