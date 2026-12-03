<?php
/**
 * Legacy Tenant Context Guard (PHP 4 Constructor Pattern)
 *
 * Intentional issues for PHP 8.x migration training:
 *  - Legacy `var` property declaration
 *  - PHP 4-style constructor `LegacyTenantGuard()` (ignored in PHP 8.0 -> $tenant_id stays null!)
 */
class LegacyTenantGuard {
    var $tenant_id;

    // PHP 4-style constructor
    function LegacyTenantGuard($tenant_id) {
        $this->tenant_id = (int)$tenant_id;
    }

    public function getTenantId() {
        return (int)$this->tenant_id;
    }
}
