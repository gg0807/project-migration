<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use User;

/**
 * User::authenticateLegacy() on PHP 8.3: PDO + password_verify() against bcrypt seed hashes.
 * Seed password for every demo user is the synthetic 'password123'.
 */
final class UserAuthTest extends DatabaseTestCase
{
    private function users(): User
    {
        /** @var User $model */
        $model = self::model('User');
        return $model;
    }

    public function testValidCredentialsReturnTheSameKeysAsBefore(): void
    {
        $user = $this->users()->authenticateLegacy('admin_sunrise', 'password123');

        $this->assertIsArray($user);
        $this->assertSame(['id', 'tenant_id', 'username', 'full_name', 'role', 'email'], array_keys($user));
        $this->assertSame(1, (int) $user['tenant_id']);
        $this->assertSame('admin', $user['role']);
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->assertFalse($this->users()->authenticateLegacy('admin_sunrise', 'wrong-password'));
    }

    public function testUnknownUserAndInjectionPayloadAreRejected(): void
    {
        $this->assertFalse($this->users()->authenticateLegacy('nobody', 'password123'));
        $this->assertFalse($this->users()->authenticateLegacy("admin_sunrise' -- ", 'x'));
    }
}
