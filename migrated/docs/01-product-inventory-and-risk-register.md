# Phase 1 — Product Inventory & Migration Risk Register

**Product:** MedCare CRM `v5.7.2-legacy` · **Prepared:** 2026-12-03
**Legacy source (read-only):** `../claude-php-migration-capstone/` · **Migration workspace:** `migrated/` (this folder)

Citations written as `legacy:file:line` point into the legacy folder; plain `file:line` points into `migrated/`.

**How each fact was established:**
- **Observed**: a command was run in this session and its output was read.
- **Read**: the source or config was read, but the code was not executed.
- **Hypothesis**: an inference that has not been verified.

> **Limitation:** Docker is not installed on the workstation used for this migration, so the PHP 5.6 container (`legacy:docker/Dockerfile.php56`) was **never started**. All PHP 5.6 facts below are *Read*, not *Observed*. The PHP 8.3 failure baseline comes from the legacy staging log `legacy:app/tmp/logs/php_errors.log:4-6`.

---

## 1. Version distinction

| Layer | Legacy | Target | How established |
|---|---|---|---|
| PHP runtime | **5.6** (`"php": ">=5.6.0 <7.0.0"`, platform `5.6.40`). PHP 5.7 never existed. | **8.3.37** CLI (Laravel Herd, NTS VC++ 2019 x64) | Legacy: Read `legacy:composer.json:6,17`. Target: Observed `php -v` |
| Framework | CakePHP **2.10** (`^2.10`, Packagist) | CakePHP 2 PHP 8 fork `kamilwylegala/cakephp2-php8`, `dev-master` locked at commit `b024bc1f`, aliased `as 2.10.24` | Read `legacy:composer.json:10`; Observed `composer.lock` |
| Database | MySQL **5.7** schema: `utf8`, MyISAM `audit_logs`, MD5 hashes | MariaDB **12.0.2** (`12.0.2-MariaDB-ubu2404`), database `medcare_php8_15`: 7 tables, all InnoDB / `utf8mb4_unicode_ci` | Legacy: Read `legacy:database/schema_legacy_tables.sql`. Target: Observed `SELECT VERSION()` and `information_schema.TABLES` |
| Product | MedCare CRM `5.7.2-legacy` | unchanged | Read `app/Config/bootstrap.php` (`APP_VERSION`) |

## 2. PHP extensions

| Extension | Legacy (`composer.json` / Dockerfile) | Target (`composer.json`) | PHP 8.3 status | Observed in `php -m` |
|---|---|---|---|---|
| `mysql` | required (`legacy:composer.json:7`, `legacy:docker/Dockerfile.php56:16`) | removed | Deleted in PHP 7.0 | absent |
| `mcrypt` | required (`legacy:composer.json:8`) | removed | Deleted in PHP 7.2 | absent |
| `json` | required | required | built in | ✔ |
| `pdo`, `pdo_mysql` | installed in the image, unused by the code | required | — | ✔ ✔ |
| `openssl` | — | required (AES-256-GCM notes) | — | ✔ |
| `intl`, `mbstring` | — | required by the CakePHP 2 PHP 8 fork | — | ✔ ✔ |
| `sodium` | — | not required | — | ✔ (available for a future crypto move) |

## 3. Composer dependencies

| Package | Legacy | Target | Note |
|---|---|---|---|
| `cakephp/cakephp` | `^2.10` | `dev-master as 2.10.24` from VCS `https://github.com/kamilwylegala/cakephp2-php8` | CakePHP 2.x is EOL and does not run on PHP 8. The fork is **not on Packagist and has no tags**; the lock pins commit `b024bc1f`. See risk R-08. |
| `phpunit/phpunit` | `^5.7` | `^11.0` (11.5.58 installed) | PHPUnit 5 does not run on PHP 8 |
| `phpstan/phpstan` | — | `^1.11` (1.12.x installed) | PHPStan itself recommends upgrading to 2.x (see the gate output in `CAPSTONE_SUBMISSION.md` §5) |

`composer audit` reports no advisories. Observed on 2026-12-03.

## 4. Database engine differences (`schema_legacy_tables.sql` vs `schema_php8_tables.sql`)

| Topic | Legacy | PHP 8 schema | Migration consequence |
|---|---|---|---|
| Charset | `utf8` (3-byte) on all tables except `audit_logs` (`legacy:database/schema_legacy_tables.sql:23,40,65,88,115,131`) | `utf8mb4` / `utf8mb4_unicode_ci` on all 7 tables (`legacy:database/schema_php8_tables.sql:20…145`) | PDO DSN uses `charset=utf8mb4` (`src/Database/ConnectionFactory.php:41`); CakePHP datasource encoding is `utf8mb4` (`app/Config/database.php`) |
| `audit_logs` engine | **MyISAM** (`legacy:database/schema_legacy_tables.sql:146`): ignores `ROLLBACK` | InnoDB (`legacy:database/schema_php8_tables.sql:145`) | The MED-103 audit row can only be transactional on the PHP 8 schema |
| `patients.dob` | `DATE NOT NULL DEFAULT '0000-00-00'` (`legacy:…schema_legacy_tables.sql:49`) | `DATE DEFAULT NULL` (`legacy:…schema_php8_tables.sql:46`) | Empty DOB now inserts `NULL`. Legacy wrote `'0000-00-00'` (`legacy:app/Model/Patient.php:79`). |
| `users.password_hash` | `VARCHAR(64)` storing **MD5** (`legacy:…schema_legacy_tables.sql:30`) | `VARCHAR(255)` for bcrypt / argon2id (`legacy:…schema_php8_tables.sql:27`) | Login uses `password_verify()` (`app/Model/User.php:21`), so **the app must point at `medcare_php8_XX`**. See risk R-12 for production users. |
| Session `sql_mode` | `NO_ENGINE_SUBSTITUTION` (non-strict) (`legacy:app/Lib/LegacyDb.php:31`) | kept for parity (`src/Database/ConnectionFactory.php`) | Strict mode belongs to the DB workstream (R-11) |

## 5. Routes, controllers and critical workflows

Routes from `app/Config/routes.php:6-13`, identical to the legacy file.

| Route | Controller::action | Model / Lib | Critical workflow | Tenant-sensitive tables |
|---|---|---|---|---|
| `/`, `/login` | `UsersController::login` | `User::authenticateLegacy` | Authentication; session holds `user_id`, `tenant_id`, `role` | `users` |
| `/logout` | `UsersController::logout` | — | Session destroy | — |
| `/dashboard` | `UsersController::dashboard` | — | Landing page | — |
| `/patients` | `PatientsController::index` | `Patient::searchPatients`, `createPatientForTenant`; `LegacyTenantGuard` | Patient search, status filter, inline create (**MED-101**) | `patients` |
| `/appointments` | `AppointmentsController::index` | `Appointment::scheduleForTenant` (new) | Schedule and list appointments (**MED-102**) | `appointments`, `patients`, `users` |
| `/billing` | `BillingController::index` | `Invoice::listInvoices`, `recordPayment`; `calculate_invoice_total()` | Invoice list, total preview, record payment (**MED-103**) | `invoices`, `payments`, `audit_logs` |
| `/reports` | `ReportsController::index` | `render_report_csv()`, `CrmHelper::formatTags()` | Revenue by doctor and CSV export (**MED-104/105**) | `invoices`, `appointments`, `users`, `patients` |

**Session guard:** `AppController::requireLogin()` redirects to `/login` unless `user_id` and `tenant_id` are in the session (`app/Controller/AppController.php:11-16`). `currentTenantId()` reads the tenant from the **session only**, never from the request (`app/Controller/AppController.php:18-20`).

**Multi-tenant invariant** (non-negotiable, also in `CLAUDE.md`): every query on `patients`, `appointments`, `invoices`, `payments` and `audit_logs` binds `:tenant_id` from the session, and `OR` groups sit in parentheses. Any foreign ID that comes from a form (patient, doctor, invoice) must be re-checked against that tenant before it is written.

## 6. Workstream comparison

| | Patient / Clinic workstream | Billing / Reporting workstream |
|---|---|---|
| Files | `PatientsController`, `AppointmentsController`, `UsersController`, `Patient`, `Appointment`, `User`, `LegacyTenantGuard` | `BillingController`, `ReportsController`, `Invoice`, `LegacyHelpers` (`calculate_invoice_total`, CSV, logging), `CrmHelper` |
| Dominant risk | **Confidentiality**: cross-clinic PII exposure (MED-101), cross-clinic booking (MED-102), weak MD5 auth | **Integrity**: orphaned payments, over- and negative payments (MED-103); **compliance**: raw card numbers in logs (PCI DSS) |
| PHP 8.3 blockers | PHP 4 constructor (silently scopes to tenant 0), `each()`, dynamic property, `mysql_*`, undefined query keys | `create_function()`, `each()`, `switch`/`continue`, reversed `implode()`, `count(null)`, `mysql_*`, optional-before-required parameter |
| Business rule questions | Doctor visibility; whether cancelled and no-show appointments count toward fees (MED-102) | GST order (MED-103, decided); `from > to` date range (MED-104, open) |
| DB dependency | `patients.dob` NULL, `utf8mb4`, bcrypt hashes | `audit_logs` InnoDB, `payments.fk_pay_user` FK |
| Test style | Integration against seed tenants 1 and 2 | Unit tests (invoice math, CSV) plus transactional integration tests |

---

## 7. Migration Risk Register

Ranked by business impact. **Status** describes `migrated/` on 2026-12-03.

### 7a. PHP 8.3 & CakePHP runtime blockers

| ID | Finding | Legacy location (Read) | Impact | Status in `migrated/` | Evidence |
|---|---|---|---|---|---|
| R-01 | `mysql_*` extension removed | `legacy:app/Lib/LegacyDb.php:21-67`; direct `mysql_num_rows`/`mysql_fetch_assoc` in `legacy:app/Model/User.php:22-23`, `legacy:app/Model/Patient.php:69-70`, `legacy:app/Model/Invoice.php:60-63`; `legacy:app/Controller/ReportsController.php:47` | **Critical**: fatal on first DB call (`legacy:app/tmp/logs/php_errors.log:4`) | ✅ Resolved: PDO wrapper with the same function names (`app/Lib/LegacyDb.php:22-125`) and `src/Database/ConnectionFactory.php` | All integration tests run on PDO |
| R-02 | CakePHP 2.10 core is incompatible with PHP 8 | `legacy:composer.json:10` | **Critical**: the framework cannot bootstrap | ✅ Resolved via the PHP 8 fork, as a temporary Strangler-Fig shell; residual risk is R-08 | Observed: app serves all routes on `php -S` |
| R-03 | `get_magic_quotes_gpc`, `eregi`, `ereg`, `split`, reversed `implode`, `mcrypt_encrypt`, optional-before-required parameter | `legacy:app/Lib/LegacyHelpers.php:11,21,28,38,45,54,75` | High: fatal, `TypeError` or deprecation | ✅ Resolved (`app/Lib/LegacyHelpers.php:20-71,129-170`) | `LegacyHelpersTest` |
| R-04 | PHP 4 constructor, `each()`, `create_function()`, `count(null)`, dynamic property, `switch`/`continue`, undefined keys | `legacy:app/Lib/LegacyTenantGuard.php:13`; `legacy:app/Model/Patient.php:49,57`; `legacy:app/Model/Invoice.php:34,103`; `legacy:app/Controller/PatientsController.php:33-34`; `legacy:app/Controller/ReportsController.php:30-31,55,59,79,90` | **Critical**: on PHP 8 the guard returns tenant **0**, silently | ✅ Resolved (`app/Lib/LegacyTenantGuard.php:12`, `app/Model/Patient.php:22,60`, `app/Controller/ReportsController.php:28-29,54,58,78`) | `LegacyTenantGuardTest`, `Med101AcceptanceTest` |
| R-08 | The framework fork is unofficial: VCS-only, untagged, and PHP 8.3 is not listed explicitly | `composer.json` (repositories) | High: supply chain and long-term support | ⚠️ Accepted for the pilot; the lock pins commit `b024bc1f`. Exit plan: retire the CakePHP shell through service extraction (ROADMAPS). | `composer audit` clean (Observed) |
| R-09 | `app/View/Helper/AppHelper.php` is missing, but `CrmHelper` extends it | `legacy:app/View/Helper/CrmHelper.php:2,7` | High: every view render fails with `Class "AppHelper" not found` | ✅ Resolved: standard skeleton file added (`app/View/Helper/AppHelper.php`) | Observed on PHP 8.3; on PHP 5.6 it is a Hypothesis (not run) |

### 7b. Database migration risks

| ID | Finding | Location | Impact | Status | Evidence |
|---|---|---|---|---|---|
| R-06 | `recordPayment()` has no transaction, `audit_logs` is MyISAM, and payment amounts are not validated | `legacy:app/Model/Invoice.php:51-97`; `legacy:database/schema_legacy_tables.sql:146` | **Critical**: orphaned payment observed in production (`legacy:app/tmp/logs/app.log:5`) | ✅ Resolved: one transaction with `SELECT … FOR UPDATE` and an audit row (`app/Model/Invoice.php:51-160`) on the InnoDB schema | `InvoicePaymentTest` (FK and simulated-failure rollback) |
| R-07 | `dob '0000-00-00'`, `utf8`, MD5 `password_hash VARCHAR(64)` | `legacy:database/schema_legacy_tables.sql:30,49`; `legacy:app/Model/Patient.php:79` | High: fails under strict `NO_ZERO_DATE`; weak auth | ✅ App side resolved (NULL DOB, `utf8mb4`, `password_verify`) | `UserAuthTest` |
| R-11 | Session `sql_mode` stays non-strict (`NO_ENGINE_SUBSTITUTION`) | `src/Database/ConnectionFactory.php` | Medium: silent truncation is still possible | ⏳ Open: DB workstream | `MIGRATION_NOTES.md` Q2 |
| R-12 | Production users hold MD5 hashes, and the PHP 8 app only accepts bcrypt | `app/Model/User.php:21` vs `legacy:database/schema_legacy_tables.sql:30` | **High (cut-over blocker)**: every user is locked out after the switch unless hashes are migrated | ⏳ Open: needs a dual-hash transition (verify MD5 once, then rehash) or a forced password reset. The training DBs ship bcrypt seeds, so the pilot is unaffected. | Read |

### 7c. Multi-tenant & security risks

| ID | Finding | Location | Impact | Status | Evidence |
|---|---|---|---|---|---|
| R-05 | Unparenthesised `OR` leaks other clinics' patients; `$status != 0` flips between PHP 5.6 and 8 | `legacy:app/Model/Patient.php:36,42` | **Critical**: cross-clinic PII exposure, observed in production (`legacy:app/tmp/logs/app.log:4`) | ✅ Resolved (`app/Model/Patient.php:46,53`) | `Med101AcceptanceTest` (8 tests) |
| R-10 | `POST /appointments` inserts patient and doctor IDs without a tenant check | `legacy:app/Controller/AppointmentsController.php:19-30` (code comment at `:27`) | **High**: cross-clinic writes | ✅ Resolved (`app/Model/Appointment.php:26-36`) | `AppointmentSchedulingTest` |
| R-06b | Raw `card_input` and `national_id`/phone are logged to disk | `legacy:app/Model/Invoice.php:85-90`; `legacy:app/Model/Patient.php:101-102`; `legacy:app/Lib/LegacyHelpers.php:86-90`; seen in `legacy:app/tmp/logs/app.log:1,3` | **Critical (PCI DSS / PDPA)** | ✅ Resolved: `redact_log_context()` keeps only `card_last4` (`app/Lib/LegacyHelpers.php:183-230`). The legacy log was **not** copied into `migrated/`. | Observed: the migrated `app.log` has 0 PAN-like digit runs and 0 NRIC patterns; `InvoicePaymentTest::testCardNumberNeverReachesTheLogFile` |
| R-13 | SQL is built by string concatenation with `db_escape()` throughout | every legacy model and controller | High: SQL injection surface | ✅ Resolved: all queries bound; `db_escape()` deleted | SQLi payload tests in `Med101AcceptanceTest` and `InvoicePaymentTest` |
| R-14 | Static `LEGACY_CRYPTO_KEY` lives in source | `app/Config/bootstrap.php` | Medium | ⏳ Open: move it to a secret store (`MIGRATION_NOTES.md` Q1) | Read |
| R-15 | PHPStan only covers `src/` (2 classes); `app/` (the CakePHP code) is not statically analysed | `phpstan.neon.dist` | Medium: blind spot in a quality gate | ⏳ Open: grows naturally as logic moves into `src/` | Observed |

### 7d. Corrections to citations in the course guide

The guide's citations were checked against the legacy files:
- `/patients` is routed at `legacy:app/Config/routes.php:10`, not `:9`.
- The login guard in `PatientsController` is at `:14-17`, not `:15-19`.
- The `continue` inside `switch` is at `legacy:app/Controller/ReportsController.php:59`; lines `57-58` are the `case` and the comment.

All other guide citations matched.
