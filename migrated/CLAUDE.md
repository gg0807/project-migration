# MedCare CRM (CakePHP) — Claude Project Instructions

## Project Context
- Legacy source (read-only, never modify): `../claude-php-migration-capstone/` (MedCare CRM `v5.7.2-legacy`, CakePHP 2.10, PHP 5.6, MySQL 5.7 / MariaDB 12).
- Migration target: this folder (`migrated/`), running **PHP 8.3** on the CakePHP 2 PHP 8 fork (`kamilwylegala/cakephp2-php8`) with **PDO** and PSR-4 code under `src/` (`MedCare\`, `declare(strict_types=1);`).
- Database: use the assigned non-root `traineeXX` account and its **`medcare_php8_XX`** database (bcrypt hashes, utf8mb4, InnoDB). Never use `root`. Credentials live only in `.env` (git-ignored); never print or commit them.

## Non-Negotiable Security & Compliance Rules
1. **Multi-Tenant Isolation**: every SQL query and model/repository method on `patients`, `appointments`, `invoices`, `payments` and `audit_logs` MUST be scoped by a bound `:tenant_id`, with `OR` conditions in parentheses.
2. **PCI DSS & PII Protection**: never include raw card numbers, `national_id`, DOB, clinical notes or unredacted logs in prompts, logs or test output. `log_crm_event()` redacts context; keep it that way (`card_last4` only).
3. **Database Access**: PDO prepared statements only (`ERRMODE_EXCEPTION`, `EMULATE_PREPARES => false`, `charset=utf8mb4`). No string interpolation into SQL (`db_escape()` was removed on purpose). Multi-table writes run in `beginTransaction()` / `commit()` / `rollBack()` with `SELECT ... FOR UPDATE`.
4. **Password Hashing**: `password_verify()` / `password_hash()` only; never create MD5 hashes.

## Engineering & Review Discipline
- Business logic (invoice math, report aggregation, sort keys, CSV layout, payment status rule) must not change without a ticket and sign-off. Open questions are listed in `MIGRATION_NOTES.md`.
- Cite exact `file:line` references for every claim; separate **Confirmed Findings**, **Hypotheses** and **Missing Requirements**.
- Keep PHP 8.3 compatibility fixes separate from Strangler-Fig PSR-4 refactoring commits.
- Never claim tests or static analysis passed unless they were executed and the output was observed.
- Quality gates: `composer validate --strict`, `composer lint`, `vendor/bin/phpstan analyse`, `vendor/bin/phpunit --testdox`, `composer audit`.
