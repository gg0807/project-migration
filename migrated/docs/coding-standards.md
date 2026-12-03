# MedCare CRM (CakePHP) - Target PHP 8.3 Coding Standards

1. **Runtime Target**: PHP 8.3 (with `declare(strict_types=1);` on newly extracted PSR-4 services, repositories, and refactored classes).
2. **Database Access**: Replace all `mysql_*` procedural calls (`app/Lib/LegacyDb.php`) and string-interpolated queries with **PDO** (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`, `;charset=utf8mb4`) using parameterised queries (`?` or named placeholders). Never interpolate variables into SQL.
3. **Multi-Tenant Guard**: Every repository/model method MUST accept an explicit `int $tenantId` and enforce `tenant_id = :tenant_id` with proper parentheses around any `OR` clauses.
4. **Transactions**: Multi-table write operations (e.g., recording a payment and updating an invoice) MUST run inside `beginTransaction()` / `commit()` / `rollBack()` with `SELECT ... FOR UPDATE` locking.
5. **Security & Compliance**:
   - Use `password_hash()` / `password_verify()` instead of `md5()`.
   - Use `preg_match()` / `filter_var()` instead of `ereg()` / `eregi()`.
   - Replace `mcrypt_encrypt()` with `openssl_encrypt()` or Sodium.
   - Redact PII (`national_id`, `email`, `phone`) and payment card data (`card_last4` only) before logging to `app/tmp/logs/app.log`.
6. **Testing & Static Analysis**:
   - Write PHPUnit tests for all bug fixes, compatibility migrations, and extracted services.
   - Run `php -l`, `composer validate --strict`, `phpstan analyse`, and `phpunit` — never claim checks passed without actual CLI execution output.
7. **Small Reviewable Changes**: Separate PHP 8.3 compatibility fixes from structural refactoring (Strangler-Fig PSR-4 service extraction or CakePHP upgrade steps).
