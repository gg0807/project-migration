<?php
/**
 * Tenant Context Guard (migrated to PHP 8.3).
 *
 * The PHP 4-style constructor LegacyTenantGuard() is NOT called by PHP 8.0+, which silently
 * left the tenant id at 0. It is now a real __construct() with a typed, declared property.
 */
class LegacyTenantGuard
{
    private int $tenantId;

    public function __construct(int $tenantId)
    {
        $this->tenantId = $tenantId;
    }

    public function getTenantId(): int
    {
        return $this->tenantId;
    }
}
