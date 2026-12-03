# Ticket MED-105 (Capstone): Modernise CakePHP Patient Search & Billing Revenue Reporting for PHP 8.3

- **Type**: End-to-End Capstone Migration Project (Day 1 to Day 3)
- **Sponsor**: Product & Engineering Leads
- **Scope**: Patient Search (`app/Controller/PatientsController.php`, `app/Model/Patient.php`) + Billing & Revenue Reporting (`app/Controller/ReportsController.php`, `app/Controller/BillingController.php`, `app/Model/Invoice.php`, `app/Lib/LegacyHelpers.php`)

## Scenario
Clinic administrators need a unified, PHP 8.3–ready **Patient Search, Billing Integrity & Clinic Revenue Reporting** platform migrated from the legacy CakePHP 2.10 / PHP 5.6 codebase (`legacy-project/cakephppractice/`) that:
1. Fixes the cross-tenant isolation leak and `status='pending'` / `'0'` loose-comparison bug from `MED-101`.
2. Migrates all database access (`LegacyDb.php` `mysql_*` + CakePHP `Database/Mysql`) to **PDO** with prepared statements, transactions (`MED-103`), and explicit `tenant_id` scoping.
3. Extracts reporting, patient search, and billing business logic out of fat CakePHP controllers/models into namespaced, testable PSR-4 services (`src/Service/...`, `src/Repository/...`) with `declare(strict_types=1);` (Strangler-Fig modernisation).
4. Resolves all PHP 8.3 incompatibilities (`each()`, `create_function()`, PHP 4 constructors in `LegacyTenantGuard`, `ereg`/`eregi`/`split`, `mcrypt_encrypt`, `get_magic_quotes_gpc`, reversed `implode()`, `switch`/`continue`, dynamic `$this->last_query`, optional-before-required parameter order, `count(null)`, undefined `request->query` keys).
5. Ensures PII (`national_id`) and card numbers are never written to `app/tmp/logs/app.log`.

## Required Capstone Deliverables
1. Product Inventory, Migration Risk Register, and `CLAUDE.md` with PCI/PII & multi-tenant guardrails.
2. Structured 8-part ticket analyses & clarification questions (`MED-101`..`MED-105`).
3. Compatibility checklist & code/dependency map for touched CakePHP MVC files.
4. Focused PHP 8.3 migration & Strangler-Fig PSR-4 refactoring diffs (`migrated-cakephp/`).
5. Automated PHPUnit + PHPStan tests with **actual CLI execution output**.
6. Adversarial review of `patches/flawed_ai_patch_MED-101.diff` and CI quality gates.
7. Pull-request summary, deployment/rollback plan, and separate product migration roadmaps (`ROADMAPS.md`).
