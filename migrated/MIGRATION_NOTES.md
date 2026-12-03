# MedCare CRM — PHP 5.6 → PHP 8.3 Migration Notes

**Source (unchanged):** `../claude-php-migration-capstone/` — CakePHP 2.10, PHP 5.6, MySQL 5.7, `mysql_*`.
**Target (this folder):** PHP 8.3, CakePHP 2 PHP 8 fork, PDO, PSR-4 `src/`, PHPUnit 11, PHPStan.
**Scope:** PHP 8.3 compatibility plus the security fixes that `docs/coding-standards.md` makes mandatory. Business logic is unchanged; new business rules are listed under Open Questions.
**Capstone documents:** start at [`CAPSTONE_SUBMISSION.md`](CAPSTONE_SUBMISSION.md) (7 deliverables, verbatim gate output). Also see [`ROADMAPS.md`](ROADMAPS.md) and the `docs/` folder (inventory and risk register, request trace, ticket analyses, AI ticket workflow, flawed-patch review, AI scaling design).

---

## 1. Plugin & dependency changes

| Item | Legacy (`composer.json`) | Migrated | Why |
|---|---|---|---|
| PHP runtime | `>=5.6.0 <7.0.0` (platform `5.6.40`) | `^8.3` (platform `8.3.0`) | Target runtime |
| `ext-mysql` | required | **removed** | Extension deleted in PHP 7.0 → replaced by PDO |
| `ext-mcrypt` | required | **removed** | Extension deleted in PHP 7.2 → replaced by OpenSSL |
| `ext-pdo`, `ext-pdo_mysql` | — | **added** | All DB access is PDO prepared statements |
| `ext-openssl` | — | **added** | `encrypt_note_legacy()` uses AES-256-GCM |
| `ext-intl`, `ext-mbstring` | — | **added** | Required by the CakePHP 2 PHP 8 fork (`strftime()` replacement) |
| `ext-json` | required | required | unchanged |
| Framework | `cakephp/cakephp ^2.10` (Packagist) | `cakephp/cakephp: dev-master as 2.10.24` from the VCS repository `https://github.com/kamilwylegala/cakephp2-php8` | CakePHP 2.10 does not run on PHP 8. The fork keeps the CakePHP 2 API, so routes, controllers and `.ctp` views stay. **Risk:** the fork is not on Packagist, has no tags and does not explicitly list PHP 8.3 (its latest changelog entry is 2025-02 and adds PHP 8.4 fixes). Treat it as a temporary Strangler-Fig shell. |
| `phpunit/phpunit` | `^5.7` | `^11.0` | PHPUnit 5 does not run on PHP 8 |
| `phpstan/phpstan` | — | `^1.11` (dev) | Static analysis gate (level 6 on `src/`) |
| Autoload | none | PSR-4 `MedCare\` → `src/`, `MedCare\Tests\` → `tests/` | New code under `src/` |
| Composer scripts | none | `serve`, `lint`, `analyse`, `test`, `test:unit`, `test:integration` | Run the app and the quality gates |
| Docker | `php:5.6-apache` + mysql/mcrypt, plus `php:8.3-apache` without Composer | `php:8.3-apache` + `pdo_mysql` + `intl` + Composer + entrypoint | The PHP 8.3 image can now actually boot the app. The PHP 5.6 image stays in the legacy folder. |
| Datasource encoding | `utf8` | `utf8mb4` | Matches the `medcare_php8_XX` schema |

No new runtime Composer packages were added. `.env` loading is a small in-house class (`src/Config/EnvLoader.php`) rather than `vlucas/phpdotenv`.

---

## 2. What changed, file by file

| File | Change |
|---|---|
| `src/Database/ConnectionFactory.php` (new) | PDO with `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, `FETCH_ASSOC`, `charset=utf8mb4`; keeps the legacy session `sql_mode='NO_ENGINE_SUBSTITUTION'` |
| `src/Database/ConnectionFactory::databaseName()` | Picks `DB_NAME_MIGRATED` when set, otherwise `DB_NAME`; used by `bootstrap.php`, `database.php` and the integration tests |
| `src/Config/EnvLoader.php` (new) | Loads `ROOT/.env` without overriding real env vars (Docker/Apache still win) |
| `app/Lib/LegacyDb.php` | `mysql_*` → PDO. Same function names; `db_query($sql, $params)` still returns `false` on error. Added `db_fetch_one()`, `db_connection()`, `db_set_connection()`. **`db_escape()` removed.** Errors are logged without bound values. |
| `app/Lib/LegacyHelpers.php` | `get_magic_quotes_gpc()` removed; `eregi`/`ereg` → `preg_match` (same patterns); `split` → `explode`; `implode()` argument order fixed; `calculate_invoice_total()` loses its dead `= 0` default (same argument order and math); `mcrypt` → OpenSSL AES-256-GCM (+ `decrypt_note_legacy()`); `log_crm_event()` redacts PII and keeps only `card_last4` |
| `app/Lib/LegacyTenantGuard.php` | PHP 4 constructor → `__construct(int)`, `var` → `private int $tenantId` (on PHP 8 the old guard silently returned tenant **0**) |
| `app/Config/bootstrap.php` | Loads `.env`; everything else is unchanged |
| `app/Config/database.php` | `utf8mb4`; the fallback login is no longer `root` |
| `app/webroot/index.php` | CakePHP 2's standard `cli-server` block so `php -S` works |
| `index.php` (new, project root) | Standard CakePHP 2 root front controller (it was missing from the legacy app), so `php -S` and hosts that serve the project root reach the app; Apache still uses `.htaccess` |
| `app/View/Helper/AppHelper.php` (new) | Standard CakePHP 2 skeleton file that the legacy app was missing; without it every view render failed with `Class "AppHelper" not found` (the same defect existed in the legacy app) |
| `app/Controller/*` | `request->query`/`request->data` read with `?? ''`; `Appointments`/`Reports` SQL uses bound parameters; `Reports`: `each()` → `foreach`, `continue` → `continue 2`, `create_function` → `<=>` closure, `implode()` fixed, CSV quotes escaped; `Users`: session ID regenerated on login |
| `app/Model/User.php` | `md5()` + interpolated SQL → `:username` lookup + `password_verify()`; returns the same keys (hash never returned) |
| `app/Model/Patient.php` | Declared `$lastQuery` (no dynamic property); `each()` → `foreach`; **MED-101**: `tenant_id = :tenant_id AND (… OR … OR …)` and `'' / '0'` = all statuses; empty DOB → `NULL`; redacted log |
| `app/Model/Invoice.php` | `create_function` → `<=>` closure (same order); `count(null)` → `is_countable` (still 0); **`recordPayment()` runs in one transaction with `SELECT … FOR UPDATE`, rolling back on any failure**; card input never logged |
| `app/View/**/*.ctp` | `htmlspecialchars((string) …)` / `urlencode((string) …)`: nullable DB columns would raise PHP 8.1 deprecations |
| `tests/`, `phpunit.xml.dist`, `phpstan.neon.dist` | New PHPUnit 11 unit and integration suites, PHPStan level 6 |

### Intended behaviour differences (all required by the coding standards or tickets)
1. **MED-101**: keyword search no longer returns other clinics' patients. `status=pending` now filters; on PHP 5.6, `'pending' != 0` was false, so the filter was silently skipped.
2. **Payments (MED-103)**: if any step fails, nothing is written (previously the payment row could be orphaned). The error message is now `Failed to record payment` (it used to be `Failed to insert payment`).
3. **Logs**: `national_id`, email, phone, address, DOB and policy numbers become `[REDACTED]`; card input becomes `card_last4`.
4. **Login**: verified with bcrypt (`password_verify`). The app must point at `medcare_php8_XX`; the legacy database still stores MD5 hashes.
5. **Doctor sort in /reports**: the legacy `create_function` comparator truncated float differences to int, so doctors less than $1 apart counted as equal. `<=>` orders them correctly.
6. **CSV (MED-104)**: same columns, now strict RFC 4180 via `fputcsv` (CRLF line endings, quotes only where needed, `"` doubled). Cells starting with `= + - @` are prefixed with `'` (CSV-injection guard).
7. **DB errors** are no longer printed in the browser; they go to the PHP error log.
8. **GST (MED-103)**: `calculate_invoice_total()` applies GST *after* discount and insurance, and `total_due` is never negative. This matches all 4 seeded invoices; it affects the `/billing` preview, and stored invoices are not recalculated.
9. **Payments (MED-103)**: amounts ≤ 0 (or non-numeric) and amounts above the remaining balance are rejected; an already-paid invoice accepts no further payment. Every successful payment writes an `audit_logs` row (`RECORD_PAYMENT`, client IP, no card data) in the same transaction. Void invoices follow these rules only (they are not rejected just for being void).
10. **Appointments (MED-102)**: booking a patient or doctor from another clinic is rejected (`Patient or doctor does not belong to this clinic`).

### Finding: `encrypt_note_legacy()`
On PHP 5.6, `mcrypt_encrypt()` rejects the 23-byte `LEGACY_CRYPTO_KEY` and returns `false`, so the legacy function always returned `''`. It also has no callers. No ciphertext exists to stay compatible with, so it now uses authenticated AES-256-GCM.

---

## 3. Ticket status (`tickets/`)
| Ticket | Status | Where | Tests |
|---|---|---|---|
| MED-101 tenant leak + `pending` filter | **Fixed** | `app/Model/Patient.php` | `tests/Integration/Med101AcceptanceTest.php` |
| MED-102 cross-tenant `POST /appointments` | **Fixed** (security bug) | `app/Model/Appointment.php::scheduleForTenant()` | `tests/Integration/AppointmentSchedulingTest.php` |
| MED-102 summary bar + follow-up filter | Not built (change request; out of scope by decision) | — | — |
| MED-103 orphaned payment (transaction) | **Fixed** | `src/Service/BillingService.php::recordPayment()` (was `app/Model/Invoice.php`) | `InvoicePaymentTest` (FK + simulated failure rollback) |
| MED-103 negative / overpayment, audit log | **Fixed** | `app/Model/Invoice.php::recordPayment()` | `InvoicePaymentTest` (0, -50, abc, 17.71, 999, paid invoice) |
| MED-103 GST order / negative total | **Fixed** (decision: tax after insurance) | `app/Lib/LegacyHelpers.php::calculate_invoice_total()` | `LegacyHelpersTest` (4 seed invoices + floor) |
| MED-103 raw card in log | **Fixed** | `app/Lib/LegacyHelpers.php::log_crm_event()` | `LegacyHelpersTest`, `InvoicePaymentTest` |
| MED-104 PHP 8.3 fatals, void, sort, CSV | **Fixed** | `app/Controller/ReportsController.php`, `render_report_csv()` | `LegacyHelpersTest` (CSV) + smoke test |
| MED-105 capstone bug list | **Fixed** (via the rows above) | — | — |
| MED-105 Strangler-Fig extraction: patients (guide Phase 7) | **Done** | `src/Repository/PatientRepositoryInterface.php`, `src/Repository/PdoPatientRepository.php`, `src/Service/PatientSearchService.php`; `PatientsController` delegates to the service; `Patient` model is now a facade over the repository | `tests/Unit/PatientSearchServiceTest.php`, `tests/Integration/PdoPatientRepositoryTest.php`, `Med101AcceptanceTest` (via the facade) |
| MED-105 Strangler-Fig extraction: billing (guide Phase 8) | **Done** | `src/Service/BillingService.php` (listInvoices, transactional recordPayment); `BillingController` delegates to it; `Invoice` model is now a facade that keeps its `['error' => ...]` contract | `tests/Unit/BillingServiceTest.php`, `tests/Integration/BillingServiceTest.php`, `tests/Integration/PdoBehaviourTest.php`, `InvoicePaymentTest` (via the facade) |
| MED-105 Strangler-Fig extraction: reports (guide Phase 11) | **Done** | `src/Repository/ReportRepositoryInterface.php`, `src/Repository/PdoReportRepository.php`, `src/Service/RevenueReportService.php` (buildDoctorSummary, renderCsv); `ReportsController` delegates to it; `render_report_csv()` / `csv_safe_cell()` delegate to the service | `tests/Unit/RevenueReportServiceTest.php`, `tests/Integration/CapstoneWorkflowTest.php`, `LegacyHelpersTest` (CSV via the delegates) |

### Remaining open questions
| # | Item | Evidence |
|---|---|---|
| Q1 | **Static crypto key** in `app/Config/bootstrap.php` | Move to a secret store |
| Q2 | **`sql_mode`** kept at legacy `NO_ENGINE_SUBSTITUTION` (non-strict) for parity | `src/Database/ConnectionFactory.php`; move to strict mode in the DB workstream |
| Q3 | **MED-104 date range** with `from > to` returns an empty report; is that intended? | `app/Controller/ReportsController.php` |
| Q4 | **MED-102 open questions** (doctors see only their own appointments? exclude cancelled/no_show from fees?) | Needed before building the summary bar |
| Q5 | **Strangler-Fig extraction done** for patients, billing and reports (`src/Service`, `src/Repository`). Remaining legacy code: appointments, inline patient creation validation, CakePHP 2 shell (see `ROADMAPS.md`) | Guide phases 7, 8, 11 |
| Q6 | **Patient search keyword is now trimmed** (`PatientSearchService::search()`, as the guide's Phase 7 specifies): `?q=%20Chua%20` now finds Daniel Chua; on legacy it found nothing. Confirm this is wanted. | `src/Service/PatientSearchService.php` |

---

## 4. Execution steps (PowerShell, in `C:\project-migration\migrated`)

### Prerequisites
PHP 8.3 CLI with `pdo_mysql`, `intl`, `mbstring` and `openssl` (Herd PHP 8.3.37 has all of them), Composer 2, and network access to GitHub and the DB host.

### Step 1 — Environment file
```powershell
Copy-Item .env.example .env
notepad .env
```
Set `DB_HOST`, `DB_PORT`, `DB_USER` and `DB_PASS` to your trainee account, and point the app at your **`medcare_php8_XX`** database, either through `DB_NAME` or through `DB_NAME_MIGRATED`. When `DB_NAME_MIGRATED` is set it wins over `DB_NAME`, so a `.env` copied from the legacy app (`DB_NAME=medcare_legacy_XX`, `DB_NAME_MIGRATED=medcare_php8_XX`) works as is.

> **"Invalid clinic credentials" with the demo password?** The app is reading the legacy database, which stores MD5 hashes that `password_verify()` rejects. Check that `DB_NAME_MIGRATED` (or `DB_NAME`) is `medcare_php8_XX`, then restart the server.

### Step 2 — Install dependencies
```powershell
composer validate --strict
composer install
```
If Composer asks for a GitHub token (API rate limit while cloning the fork), run `composer config --global github-oauth.github.com <your-token>` and retry.

### Step 3 — Syntax check (php -l on all app/src/tests files)
```powershell
composer lint
```

### Step 4 — Static analysis
```powershell
vendor\bin\phpstan analyse
```

### Step 5 — Tests
```powershell
vendor\bin\phpunit --testsuite Unit --testdox
vendor\bin\phpunit --testsuite Integration --testdox
```
Integration tests use the seed data (`database/seed_php8_tables.sql`). They restore every row they change, but they will fail if the seed patients or invoices were edited by hand. They are skipped if `.env` is missing or points at a `legacy` database.

### Step 6 — Dependency security audit
```powershell
composer audit
```

### Step 7 — Run the app on PHP 8.3 and smoke-test
Create `.env` first (Step 1). Without it, every page that queries the database fails. Then, from `C:\project-migration\migrated`:
```powershell
composer serve
# equivalent: php -S localhost:8083 -t app/webroot app/webroot/index.php
# also works from the project root: php -S localhost:8083   (via the root index.php)
```
> **Troubleshooting:** if the page says *"Not Found — The requested resource /login was not found on this server"*, the PHP built-in server could not find a front controller: it was started in the wrong folder. Start it from `C:\project-migration\migrated` with one of the commands above.

Open http://localhost:8083/login and sign in as `admin_sunrise` / `password123` (tenant 1), then check:
- `/patients?q=Chua` shows **only** MRN-1001 (no Harborview MRN-2001)
- `/patients?status=pending` shows **only** MRN-1003; `/patients?status=0` shows all 4 Sunrise patients A–Z
- `/billing`: preview a total, record a payment, and confirm the new status
- `/reports` totals, then **Export CSV**
- `/appointments`, `/dashboard`, `/logout`
- `app\tmp\logs\app.log` contains no national IDs or card numbers (`Select-String -Path app\tmp\logs\app.log -Pattern 'S\d{7}[A-Z]|\d{13,19}'` should return nothing)
- The `php -S` console shows no `Warning`/`Deprecated`/`Fatal` lines

(Docker alternative, if Docker is installed: `docker compose up -d --build`, then browse http://localhost:8083.)
