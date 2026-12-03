# MedCare CRM (CakePHP 2.10) — PHP 5.6 to PHP 8.3 End-to-End Capstone Guide

> **Capstone Codebase**: `legacy-project/cakephppractice/` (**MedCare CRM `v5.7.2-legacy`** built on **CakePHP 2.10**, **PHP 5.6**, and **MySQL 5.7**)  
> **Target Migration Workspace**: `legacy-project/cakephppractice-migrated/` (**PHP 8.3** + **PDO** + **PSR-4 Services** + **PHPUnit 11** + **PHPStan**)  
> **Course Alignment**: Complete Day 1 to Day 3 end-to-end Capstone Project (Phases 1–12) — no standalone exercises; every step builds directly toward the final validated PHP 8.3 Capstone pilot and product migration roadmaps.  
> **Data Safety**: All patients, national IDs, emails, and card references in `database/seed.sql` and `app/tmp/logs/app.log` are **100% synthetic/anonymised**.

---

## 0. Pre-Capstone Setup & Version Clarification

### Important Version Clarification
- **PHP never had a `5.7` release.** The final PHP 5 branch was **PHP 5.6** (EOL since Dec 2018), followed by PHP 7.0.
- In this project, `app/Config/bootstrap.php:16` defines `APP_VERSION = '5.7.2-legacy'` (the **product** version), `composer.json:10` pins `"cakephp/cakephp": "^2.10"` on `"php": ">=5.6.0 <7.0.0"`, and the legacy schema targets **MySQL 5.7** — demonstrating why Phase 1 always verifies the exact **PHP CLI/web version**, **CakePHP framework version**, **database version**, and **product version**.
- Database modernisation (**MySQL 5.7 → MySQL 8.0 / MariaDB 12**) is tracked as a dedicated database workstream (`utf8` → `utf8mb4`, `MyISAM` on `audit_logs` → `InnoDB`, `'0000-00-00'` default DOB → `NULL`, MD5 → `bcrypt`/`Argon2id`).

### CakePHP Repository Map (`legacy-project/cakephppractice/`)
| Path | Purpose |
| --- | --- |
| `composer.json` | Pins PHP `>=5.6.0 <7.0.0`, `ext-mysql`, `ext-mcrypt`, `cakephp/cakephp:^2.10`, `phpunit/phpunit:^5.7` |
| `app/webroot/index.php` & `.htaccess` | CakePHP 2.10 front controller and Apache rewrite rules |
| `app/Config/bootstrap.php` & `core.php` | App constants (`TAX_RATE = 0.09`, `APP_VERSION = '5.7.2-legacy'`), legacy `error_reporting`, `app/Lib/` includes |
| `app/Config/database.php` | `DATABASE_CONFIG` (`Database/Mysql`) reading `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME` |
| `app/Config/routes.php` | Maps `/`, `/login`, `/logout`, `/dashboard`, `/patients`, `/appointments`, `/billing`, `/reports` |
| `app/Lib/LegacyDb.php` | Obsolete `mysql_*` procedural wrapper (`mysql_connect`, `mysql_query`, `mysql_fetch_assoc`, `mysql_real_escape_string`) |
| `app/Lib/LegacyHelpers.php` | `get_magic_quotes_gpc()`, `eregi()`, `ereg()`, `split()`, reversed `implode()`, `calculate_invoice_total()`, `mcrypt_encrypt()`, raw `log_crm_event()` |
| `app/Lib/LegacyTenantGuard.php` | Legacy PHP 4 `var` property and PHP 4-style constructor `LegacyTenantGuard()` |
| `app/Controller/AppController.php` | Session auth guard (`requireLogin()`, `currentTenantId()`, `currentUserId()`, `currentUserRole()`) |
| `app/Controller/UsersController.php` | Login (`md5()` auth via `User::authenticateLegacy()`), dashboard, and logout |
| `app/Controller/PatientsController.php` | Monolithic patient search, inline creation, and inline status counts (Day 1–2 target) |
| `app/Controller/AppointmentsController.php` | Appointment scheduling and listing (`MED-102` missing cross-tenant check) |
| `app/Controller/BillingController.php` | Invoice list, total preview, and payment recording (`MED-103`) |
| `app/Controller/ReportsController.php` | Clinic revenue report & CSV export (`each()`, `create_function()`, `switch`/`continue`, reversed `implode()`, `MED-104`/`MED-105`) |
| `app/Model/User.php` | Legacy `md5()` login query using `db_escape()` / `mysql_num_rows()` |
| `app/Model/Patient.php` | `MED-101` cross-tenant leak (`OR` precedence) & PHP 5.6 vs 8.0 comparison bug (`$status != 0`), dynamic `$this->last_query`, `each()`, `'0000-00-00'` DOB, raw PII logging |
| `app/Model/Invoice.php` | `create_function()` sorting, `count(null)`, `MED-103` missing transaction & PCI `card_input` log hazard |
| `app/View/Helper/CrmHelper.php` & `app/View/*/*.ctp` | CakePHP views and `CrmHelper::formatTags()` calling `format_tags_legacy()` |
| `app/tmp/logs/app.log` & `php_errors.log` | Sample production log and PHP 8.3 staging smoke-test errors |
| `database/` | Single-DB (`schema.sql`, `seed.sql`) and 20-trainee provisioning scripts (`provision_20_trainees.ps1` / `.sh`, `schema_legacy_tables.sql`, `schema_php8_tables.sql`) |
| `tickets/MED-101..105.md` | 5 sanitised bug, change request, maintenance, and capstone tickets |
| `patches/flawed_ai_patch_MED-101.diff` | Deliberately flawed AI-generated patch targeting `app/Model/Patient.php` (6 planted defects) |
| `docs/architecture.md` & `coding-standards.md` | Reference architecture and PHP 8.3 target coding standards |
| `docker-compose.yml` & `docker/` | Isolated PHP 5.6 (`:8056`) and PHP 8.3 (`:8083`) Apache containers with `mod_rewrite` |

### Environment Setup & Non-Root Trainee Database Isolation
If running the 20-trainee MariaDB container, provision isolated non-root accounts (`trainee01`..`trainee20`) with both legacy (`medcare_legacy_XX`) and PHP 8.x (`medcare_php8_XX`) databases:
```powershell
cd legacy-project\cakephppractice
.\database\provision_20_trainees.ps1 -Container 1088629632fe -RootPassword 'wordpressR0ck$'
```
Boot the isolated CakePHP 2.10 container (`http://localhost:8056`):
```bash
cd legacy-project/cakephppractice
docker compose up -d --build php56-legacy
```
**Demo Logins** (password: `password123`):
- Tenant 1 (*Sunrise Family Clinic*): `admin_sunrise`, `dr_lim`, `rec_maya`
- Tenant 2 (*Harborview Medical Centre*): `admin_harbor`, `dr_patel`

---

# DAY 1 — Legacy Product Discovery, Code Understanding & Baseline

## Phase 1: Product Discovery and Migration Readiness

### Goals
- Verify exact PHP (CLI & web), CakePHP, database, and extension versions.
- Map all CakePHP routes, controllers, models, helpers, views, and multi-tenant isolation boundaries.
- Produce the Capstone **Product Inventory** and initial **Migration Risk Register**.

### Step-by-Step Actions
1. **Verify Runtimes & Dependencies**:
   - Inspect `composer.json`, `app/Config/bootstrap.php`, `app/Config/database.php`, `docker/Dockerfile.php56`, and `database/schema_legacy_tables.sql`.
   - Check PHP and extension baselines:
     ```bash
     docker exec medcare_cake_php56 php -v
     docker exec medcare_cake_php56 php -m
     docker exec medcare_cake_php83 php -v
     docker exec medcare_cake_php83 php -m
     ```
   - Verify your assigned non-root DB connection (`trainee01` / `Trainee01#Med`, never `root`):
     ```bash
     mariadb -h 127.0.0.1 -u trainee01 -pTrainee01#Med -e "SELECT VERSION();" medcare_legacy_01
     ```
   - Record the distinction: **PHP 5.6** (runtime), **CakePHP 2.10** (framework), **MySQL 5.7 / MariaDB 12** (database), and **MedCare CRM `v5.7.2-legacy`** (product version).
2. **Map CakePHP Entry Points & Workflows**:
   - Trace `app/Config/routes.php` → `app/Controller/*Controller.php` → `app/Model/*.php` / `app/Lib/*.php` → `app/View/*/*.ctp`:
     - `/login`, `/logout`, `/dashboard` → `UsersController` (`app/Controller/UsersController.php`) + `User` (`app/Model/User.php`)
     - `/patients` → `PatientsController::index()` + `Patient` + `LegacyTenantGuard`
     - `/appointments` → `AppointmentsController::index()` + `Appointment`
     - `/billing` → `BillingController::index()` + `Invoice` + `calculate_invoice_total()`
     - `/reports` → `ReportsController::index()` + `CrmHelper` + `format_tags_legacy()`
3. **Establish Multi-Tenant Isolation Rules (App + AI)**:
   - Document the non-negotiable invariant across `tenants`, `users`, `patients`, `appointments`, `invoices`, `payments`, and `audit_logs`:
     *Every SQL query, CakePHP model call, and AI-assisted retrieval MUST scope strictly to the authenticated user's `tenant_id` (and `role`) so Clinic 1 never reads or mutates Clinic 2 data.*
4. **Generate & Verify the Capstone Product Inventory and Initial Risk Register**:
   Run this read-only discovery prompt in Claude Code against `legacy-project/cakephppractice/`:
   > **Claude Prompt (Phase 1 — Discovery Only, Read-Only):**  
   > Inspect `legacy-project/cakephppractice/` (`composer.json`, `app/Config/`, `app/Lib/`, `app/Controller/`, `app/Model/`, `app/View/`, and `database/`). Do **not** modify any code yet.  
   > Produce:  
   > 1. A **Product Inventory** table listing runtime versions, PHP extensions, CakePHP 2.10 core/app dependencies, database engine differences between `database/schema_legacy_tables.sql` and `database/schema_php8_tables.sql`, all routes/controllers, and critical workflows.  
   > 2. A comparison of the **Patient/Clinic workstream** (`PatientsController`, `AppointmentsController`, `Patient`) vs. the **Billing/Reporting workstream** (`BillingController`, `ReportsController`, `Invoice`, `LegacyHelpers`).  
   > 3. An initial **Migration Risk Register** ranked by Business Impact (Critical / High / Medium / Low), separating **PHP 8.3 & CakePHP runtime blockers**, **Database migration risks**, and **Multi-tenant / security risks**.  
   > Cite exact `file:line` references for every finding and separate confirmed observations from hypotheses.

5. **Verify the Risk Register Against Confirmed Citations**:

| Risk ID | Finding | Confirmed Location | Category | Impact |
| --- | --- | --- | --- | --- |
| `R-01` | Removed `mysql_*` procedural extension | `app/Lib/LegacyDb.php:21-67`, `app/Model/User.php:21-24`, `app/Model/Patient.php:51-71`, `app/Model/Invoice.php:29-82`, `app/Controller/AppointmentsController.php:32-51`, `app/Controller/ReportsController.php:47` | PHP 8.3 Blocker | Fatal Error on startup |
| `R-02` | CakePHP 2.10 framework EOL on PHP 8.x (`each()`, `create_function()`, `mcrypt`, dynamic properties) | `composer.json:10` (`cakephp/cakephp:^2.10`), `app/Config/database.php:9` | Framework / PHP 8.3 Blocker | Framework bootstrap & DBO incompatibility |
| `R-03` | Removed `get_magic_quotes_gpc()`, `eregi()`, `ereg()`, `split()`, reversed `implode()`, `mcrypt_encrypt()`, optional-before-required param | `app/Lib/LegacyHelpers.php:10-79` | PHP 8.3 Blocker | Fatal Error / TypeError / Deprecation |
| `R-04` | PHP 4 constructor (`LegacyTenantGuard()`), `each()`, `create_function()`, `count(null)`, dynamic `$this->last_query`, `switch`/`continue`, undefined query keys | `app/Lib/LegacyTenantGuard.php:13`, `app/Model/Patient.php:49,57`, `app/Model/Invoice.php:34,103`, `app/Controller/PatientsController.php:33-34`, `app/Controller/ReportsController.php:30-31,55-59,79,90` | PHP 8.3 Blocker | Fatal Error / Silent null `$tenant_id` / Deprecation |
| `R-05` | Cross-tenant SQL precedence leak (`OR` without parens) + `$status != 0` comparison shift | `app/Model/Patient.php:36,42` | Security + PHP 8 Behaviour Shift | Cross-clinic PII exposure |
| `R-06` | Missing SQL transaction + `MyISAM` on `audit_logs` + raw `card_input` & `national_id` logging | `app/Model/Invoice.php:68-90`, `app/Model/Patient.php:101`, `app/Lib/LegacyHelpers.php:86-90`, `database/schema_legacy_tables.sql:134-146` | Financial Integrity + PCI DSS / PII | Orphaned payments / compliance breach |
| `R-07` | `dob DEFAULT '0000-00-00'`, `utf8`, MD5 `users.password_hash` (`VARCHAR(64)`) | `database/schema_legacy_tables.sql:30,49`, `app/Model/Patient.php:80` | Database Migration | Fails under strict `NO_ZERO_DATE` / weak auth |

---

## Phase 2: AI-Assisted Code Understanding & `CLAUDE.md`

### Goals
- Separate **Claude Chat** (focused conceptual questions) from **Claude Code** (repository-wide CakePHP tracing and migration diffs).
- Author `CLAUDE.md` with architecture boundaries, PCI DSS / PII redaction rules, and evidence-first verification standards.
- Trace a live CakePHP request end-to-end with verified `file:line` citations.

### Step-by-Step Actions
1. **Audit PCI DSS & PII Exposure First**:
   - Inspect `app/Lib/LegacyHelpers.php:86-90`, `app/Model/Patient.php:100-101`, `app/Model/Invoice.php:84-90`, and `app/tmp/logs/app.log:1-3`.
   - Confirm where synthetic `national_id` (`S7000003C`) and `card_input` (`TEST-4111-XXXX-XXXX-4242`) are logged in plain text.
   - Enforce the non-negotiable rule: **never** paste production card PAN/CVV, national IDs, DOBs, clinical notes, or unredacted logs into AI prompts, embeddings, or chat history; redact logs first (`[REDACTED_ID]`, `card_last4` only).

2. **Create `CLAUDE.md` in Your Migration Workspace Root**:
   Combine `docs/architecture.md` and `docs/coding-standards.md` into `CLAUDE.md`:
   ```markdown
   # MedCare CRM (CakePHP) — Claude Project Instructions

   ## Project Context
   - Legacy source: `legacy-project/cakephppractice/` (MedCare CRM `v5.7.2-legacy`, CakePHP 2.10, PHP 5.6, MySQL 5.7 / MariaDB 12).
   - Migration target: `legacy-project/cakephppractice-migrated/` running **PHP 8.3** with `declare(strict_types=1);`, **PDO**, and PSR-4 services (`MedCare\`).
   - Database: Use assigned non-root `traineeXX` credentials (`medcare_legacy_XX` for legacy, `medcare_php8_XX` for PHP 8.3). Never use `root`.

   ## Non-Negotiable Security & Compliance Rules
   1. **Multi-Tenant Isolation**: Every SQL query and repository method on `patients`, `appointments`, `invoices`, `payments`, and `audit_logs` MUST scope strictly to `tenant_id` with proper parentheses around `OR` conditions.
   2. **PCI DSS & PII Protection**: Never include raw card numbers, `national_id`, or unredacted PII in prompts, logs, or test outputs. Redact logger payloads before disk writes.
   3. **Database Access**: Use PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`, `charset=utf8mb4`) and transactions (`beginTransaction` / `commit` / `rollBack`) for multi-table writes.
   4. **Password Hashing**: Use `password_verify()` / `password_hash()` against `medcare_php8_XX`; never create new MD5 password hashes.

   ## Engineering & Review Discipline
   - Cite exact `file:line` references for every claim.
   - Separate **Confirmed Findings** from **Hypotheses** and **Missing Requirements**.
   - Keep PHP 8.3 compatibility fixes separate from Strangler-Fig PSR-4 refactoring commits.
   - Never claim tests or static analysis passed unless you executed them and observed the output.
   ```

3. **Trace One Full CakePHP Request End-to-End (Read-Only)**:
   > **Claude Prompt (Phase 2 — Request Trace):**  
   > Read `CLAUDE.md`, `docs/architecture.md`, `app/webroot/index.php`, `app/Config/routes.php`, `app/Config/bootstrap.php`, `app/Controller/AppController.php`, `app/Controller/PatientsController.php`, `app/Model/Patient.php`, `app/Lib/LegacyTenantGuard.php`, `app/Lib/LegacyDb.php`, and `app/View/Patients/index.ctp`.  
   > Trace the exact execution path for `GET /patients?q=Chua&status=pending` when logged in as `admin_sunrise` (`tenant_id = 1`).  
   > 1. List every step in order: front controller → routing → bootstrap → session guard → controller → model → SQL → DB call → view rendering.  
   > 2. Cite exact `file:line` for every step.  
   > 3. Identify **all** PHP 8.3 incompatibilities and **all** security/logic bugs along the path.  
   > 4. Distinguish **Confirmed Observations** from **Hypotheses**.

4. **Manually Verify Every Link in the Trace**:
   1. **Front Controller & Bootstrap**: `app/webroot/index.php:37-46` dispatches the request; `app/Config/bootstrap.php:28-30` loads `LegacyDb.php`, `LegacyHelpers.php`, and `LegacyTenantGuard.php`.
   2. **Routing & Auth Guard**: `app/Config/routes.php:9` routes `/patients` to `PatientsController::index()`. `app/Controller/PatientsController.php:15-19` calls `AppController::requireLogin()` (`app/Controller/AppController.php:11-16`) and `currentTenantId()` (`app/Controller/AppController.php:18-20`).
   3. **Undefined Query Keys**: `app/Controller/PatientsController.php:33-34` reads `$this->request->query['q']` and `$this->request->query['status']` directly (triggers PHP 8.x `Undefined array key` warnings when omitted).
   4. **PHP 4 Constructor Trap**: `app/Model/Patient.php:27-28` instantiates `new LegacyTenantGuard($tenantId)`, whose PHP 4 constructor `LegacyTenantGuard()` (`app/Lib/LegacyTenantGuard.php:13-15`) is **ignored in PHP 8.0+**, silently turning `$scopedTenantId` into `0`!
   5. **SQL Precedence & Comparison Bugs**: `app/Model/Patient.php:36` appends `AND first_name LIKE ... OR last_name LIKE ... OR mrn = ...` **without parentheses** (leaking Tenant 2 rows), and `app/Model/Patient.php:42` evaluates `if ($status != '' && $status != 0)` — `false` for `'pending'` in PHP 5.6, `true` in PHP 8.0+.
   6. **Removed APIs & Dynamic Property**: `app/Model/Patient.php:49` assigns undeclared `$this->last_query` (PHP 8.2 deprecation); lines `51-52` call `db_query()` / `db_fetch_all()` (`app/Lib/LegacyDb.php:35-53` using removed `mysql_*`); line `57` iterates with `each($rows)` (removed in PHP 8.0).
   7. **Fat Controller Stats Logic**: `app/Controller/PatientsController.php:39-47` computes `$activeCount` and `$pendingCount` inline instead of using a domain service.

---

## Phase 3: AI-Assisted Ticket Analysis (8-Part Framework)

### Goals
- Apply the **8-Part AI Ticket Analysis Framework** to `MED-101` (Bug) and `MED-102` (Change Request) before writing any code.
- Separate **confirmed findings** from **hypotheses** and **missing requirements**.

### Step-by-Step Actions
1. **Run the 8-Part Analysis on Bug Ticket `MED-101`**:
   > **Claude Prompt (Phase 3 — `MED-101` Analysis, Read-Only):**  
   > Analyse `tickets/MED-101_bug_patient_search_tenant_leak.md` using `app/Controller/PatientsController.php`, `app/Model/Patient.php`, `app/Lib/LegacyTenantGuard.php`, `app/Lib/LegacyDb.php`, `app/tmp/logs/app.log`, and `docs/architecture.md`.  
   > Produce the 8-part analysis: **(1) Ticket summary**, **(2) Evidence (`file:line` & logs)**, **(3) Missing information**, **(4) Root cause hypotheses vs. verified findings**, **(5) Solution options (minimal fix vs. PHP 8.3 modernisation)**, **(6) Impact assessment**, **(7) Test plan**, and **(8) Recommendation**.  
   > Rules: Do not invent business rules, do not modify files, and do not claim tests passed.

   **Verify Claude caught all confirmed defects**:
   - `app/Model/Patient.php:36` — unparenthesised `OR` clause breaks `tenant_id` isolation (confirmed in `app/tmp/logs/app.log:4`).
   - `app/Model/Patient.php:42` — `$status != 0` skips `'pending'` on PHP 5.6 and flips behaviour on PHP 8.0+; must preserve `''` and `'0'` as "all statuses" via `$status !== '' && (string)$status !== '0'`.
   - `app/Lib/LegacyTenantGuard.php:13`, `app/Model/Patient.php:49,57`, `app/Controller/PatientsController.php:33-34` — PHP 8.3 migration blockers on the same path.

2. **Run the 8-Part Analysis on Change Request `MED-102`**:
   > **Claude Prompt (Phase 3 — `MED-102` Analysis, Read-Only):**  
   > Analyse `tickets/MED-102_change_request_appointment_reminder.md` against `app/Controller/AppointmentsController.php`, `app/View/Appointments/index.ctp`, and `database/schema_legacy_tables.sql`. Produce the 8-part analysis, highlighting **Missing Information** and **Multi-Tenant Security** in `POST /appointments`. Do not modify any code.

   **Verify Claude surfaced**:
   - **Confirmed Security Defect**: `app/Controller/AppointmentsController.php:19-30` inserts `$patientId` and `$doctorId` on `POST` (`action=schedule`) without verifying either ID belongs to `$tenantId`, and reads `$this->request->data['action']` without `isset()`.
   - **Missing Business Requirements (Must Clarify Before Coding)**:
     1. Exclude `cancelled` and `no_show` appointments from the projected consultation fee summary?
     2. Should `doctor` role users see only their own appointments or all clinic appointments?
     3. Implement directly in PDO for PHP 8.3 or bridge via `LegacyDb` first?

---

## Phase 4: Establishing a Reliable Baseline & Launching Migration

### Goals
- Reproduce `MED-101` on PHP 5.6 and capture PHP 8.3 startup failures before changing production code.
- Create the clean migration workspace (`legacy-project/cakephppractice-migrated/`).
- Write PHPUnit **characterisation** and **regression** tests first, then execute the first controlled PHP 8.3 migration step and observe actual test output.

### Step-by-Step Actions
1. **Reproduce `MED-101` on Legacy PHP 5.6 (`http://localhost:8056`)**:
   - Sign in at `/login` as `admin_sunrise` / `password123` (`tenant_id = 1`).
   - Visit `/patients?q=Chua` → confirm **2 rows** appear (`MRN-1001` Tenant 1 **and** `MRN-2001` Tenant 2).
   - Visit `/patients?status=pending` → confirm all 4 Sunrise patients appear instead of only `MRN-1003` (Raymond Koh).
2. **Capture PHP 8.3 Failure Baseline**:
   - Run the legacy entrypoint/controllers under PHP 8.3 (`docker exec medcare_cake_php83 php -l ...` and smoke test) and confirm `Call to undefined function mysql_connect()` (`app/Lib/LegacyDb.php:21`, matching `app/tmp/logs/php_errors.log:4`).
3. **Create the Migration Workspace (Keep `legacy-project/cakephppractice/` Untouched)**:
   ```powershell
   Copy-Item -Recurse -Force ".\legacy-project\cakephppractice\*" ".\legacy-project\cakephppractice-migrated\"
   cd .\legacy-project\cakephppractice-migrated
   git init -b main
   ```
4. **Generate Baseline Characterisation & Regression Tests First**:
   > **Claude Prompt (Phase 4 — Baseline Tests & Fixtures):**  
   > Read `CLAUDE.md`, `app/Lib/LegacyHelpers.php`, `app/Model/Patient.php`, and `tickets/MED-101_bug_patient_search_tenant_leak.md`.  
   > Create inside `legacy-project/cakephppractice-migrated/tests/`:  
   > 1. `tests/BaselineInvoiceHelperTest.php` — characterisation tests capturing the current numeric outputs of `calculate_invoice_total()` for standard, discounted, and insurance-covered inputs (`TAX_RATE = 0.09`).  
   > 2. `tests/PatientSearchRegressionTest.php` — fixture tests against `medcare_php8_XX` (`DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`) asserting:  
   >    - Searching `"Chua"` for `tenant_id = 1` returns **only** `MRN-1001` (never `MRN-2001`).  
   >    - Filtering `status = 'pending'` for `tenant_id = 1` returns **only** `MRN-1003`.  
   >    - Filtering `status = ''` and `status = '0'` returns all 4 Sunrise patients.  
   > Do not claim tests passed until we execute PHPUnit.

5. **Execute the First Controlled Compatibility Migration (`legacy-project/cakephppractice-migrated/`)**:
   > **Claude Prompt (Phase 4 — Controlled Compatibility Migration):**  
   > Migrate **only** these files in `cakephppractice-migrated/` to **PHP 8.3** following `docs/coding-standards.md` and `CLAUDE.md`:  
   > 1. `app/Lib/LegacyTenantGuard.php` — Upgrade `LegacyTenantGuard()` to `public function __construct(int $tenantId)` and declare `private int $tenantId;`.  
   > 2. `app/Lib/LegacyHelpers.php` — Fix PHP 8.3 breaking syntax (`get_magic_quotes_gpc()`, `eregi()`, `ereg()`, `split()`, reversed `implode()`, optional parameter `$discount_percent` order in `calculate_invoice_total()`, `mcrypt_encrypt()` → `openssl_encrypt()`), preserving `calculate_invoice_total()` math for now.  
   > 3. `src/Database/ConnectionFactory.php` & `app/Lib/LegacyDb.php` — Replace `mysql_*` with PDO (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`, `;charset=utf8mb4`).  
   > 4. `app/Model/Patient.php` — Declare `private ?string $lastQuery = null;`, replace `each()` with `foreach`, migrate queries to **PDO prepared statements**, fix the `MED-101` `OR` parentheses leak and `$status !== '' && (string)$status !== '0'`, and redact `national_id` before logging.  
   > Keep diffs minimal and cite exact `file:line` changes.

6. **Verify on PHP 8.3 + `medcare_php8_01`**:
   ```powershell
   php -l app/Lib/LegacyTenantGuard.php
   php -l app/Lib/LegacyHelpers.php
   php -l app/Lib/LegacyDb.php
   php -l app/Model/Patient.php

   $env:DB_HOST = "127.0.0.1"
   $env:DB_USER = "trainee01"
   $env:DB_PASS = "Trainee01#Med"
   $env:DB_NAME = "medcare_php8_01"
   .\vendor\bin\phpunit --testdox .\tests
   ```

---

# DAY 2 — Compatibility Strategy, AI Migration & Modernisation

## Phase 5: Compatibility Audit & Migration Strategy

### Goals
- Catalogue every PHP 5.6 → 7.x → 8.3 and CakePHP 2.10 compatibility blocker.
- Strictly separate **mandatory compatibility fixes** from **optional structural redesign**.

### Master CakePHP Compatibility Checklist (Audit `ReportsController.php`, `LegacyHelpers.php`, `composer.json`)
Run a read-only audit prompt on `app/Controller/ReportsController.php`, `app/View/Helper/CrmHelper.php`, `app/Lib/LegacyHelpers.php`, and `composer.json`, then verify against this table:

| Category | Legacy Pattern in CakePHP Codebase | Confirmed `file:line` | PHP 7/8 Impact | Mandatory Fix |
| --- | --- | --- | --- | --- |
| Framework Core | `cakephp/cakephp: ^2.10` | `composer.json:10` | PHP 8.x core errors (`each`, `create_function`, dynamic props) | Strangler-Fig PSR-4 extraction (or CakePHP 4/5 upgrade track) |
| Removed DB API | `mysql_connect`, `mysql_query`, `mysql_fetch_assoc` | `app/Lib/LegacyDb.php:21-67`, `app/Controller/ReportsController.php:47` | Fatal Error (PHP 7.0) | Migrate to **PDO** prepared statements |
| Removed Regex/String | `eregi()`, `ereg()`, `split()` | `app/Lib/LegacyHelpers.php:21,28,38` | Fatal Error (PHP 7.0) | Replace with `preg_match()` / `explode()` |
| Removed Crypto | `mcrypt_encrypt()` | `app/Lib/LegacyHelpers.php:75` | Fatal Error (PHP 7.2) | Replace with `openssl_encrypt()` / Sodium |
| `switch` / `continue` | `case 'void': continue;` | `app/Controller/ReportsController.php:57-59` | Warning (PHP 7.3+): `"continue" targeting switch is equivalent to "break"` | Replace with `continue 2;` or early `if ($row['status'] === 'void') continue;` |
| Removed Iterators/Lambdas | `each()`, `create_function()` | `app/Model/Patient.php:57`, `app/Model/Invoice.php:34`, `app/Controller/ReportsController.php:55,79` | Fatal Error (PHP 8.0) | `foreach` + closure using `<=>` (`$b['billed'] <=> $a['billed']`) |
| `usort` Float Trap | `return $b["billed"] - $a["billed"];` | `app/Controller/ReportsController.php:79` | Truncates fractional cents (`$0.50` → `0`) | Use spaceship operator `<=>` |
| PHP 4 Constructors | `function LegacyTenantGuard()` | `app/Lib/LegacyTenantGuard.php:13` | Ignored (PHP 8.0) → `$tenant_id` stays `0`! | Rename to `public function __construct()` |
| Loose Comparisons | `$status != 0` vs `'pending'` | `app/Model/Patient.php:42` | Behaviour flip (PHP 8.0) | `$status !== '' && (string)$status !== '0'` |
| Function Signatures | `implode($tags, ', ')` | `app/Lib/LegacyHelpers.php:45`, `app/Controller/ReportsController.php:90` | TypeError (PHP 8.0) | Use `implode(', ', $tags)` / `implode('; ', $item['invoices'])` |
| Magic Quotes | `get_magic_quotes_gpc()` | `app/Lib/LegacyHelpers.php:11` | Fatal Error (PHP 8.0) | Remove check |
| Parameter Order | `calculate_invoice_total($discount_percent = 0, $subtotal)` | `app/Lib/LegacyHelpers.php:54` | Deprecation (PHP 8.0) | Reorder required param before optional (update callers!) |
| Countable / Undefined Keys | `count(null)`, `$this->request->query['from']` | `app/Model/Invoice.php:103`, `app/Controller/PatientsController.php:33-34`, `app/Controller/ReportsController.php:30-31` | TypeError / Warning (PHP 8.0) | `is_array()` guard + `$this->request->query['from'] ?? ''` |
| Dynamic Properties | `$this->last_query = $sql;` | `app/Model/Patient.php:49` | Deprecation (PHP 8.2) | Declare `private ?string $lastQuery = null;` |

---

## Phase 6: AI-Assisted Migration Workshop & AI Scaling Architecture

### Goals
- Drive Claude with **small, reviewable, single-purpose micro-commits** (`composer.json` → `User` auth → `ReportsController` `MED-104`).
- Run syntax checks (`php -l`) and PHPStan static analysis.
- Design concurrency scaling strategies for AI services (**queuing, SSE streaming, timeouts/circuit breakers, tenant-scoped caching**).

### Step-by-Step Actions
1. **Commit 1 — Update `composer.json` for PHP 8.3 & Install Dev Tooling**:
   - Update `"php": "^8.3"`, remove `ext-mysql` and `ext-mcrypt`, add `"ext-pdo": "*"`, `"ext-pdo_mysql": "*"`, and upgrade `"phpunit/phpunit": "^11.0"` + `"phpstan/phpstan": "^1.11"` in `require-dev`.
   - Note the CakePHP 2.10 strategic decision: keep CakePHP 2 views/routes only as a temporary Strangler-Fig shell (with PHP 8.3 runtime shims or thin front-controller routing) while extracting pure PHP 8.3 PSR-4 services (`src/`), rather than attempting a big-bang CakePHP 2 → 5 rewrite in one commit.

2. **Commit 2 — Migrate Authentication (`app/Model/User.php` & `app/Controller/UsersController.php`)**:
   > **Claude Prompt (Phase 6 — Auth Compatibility Fix):**  
   > Update `app/Model/User.php` and `app/Controller/UsersController.php` for PHP 8.3 and `medcare_php8_XX` (`bcrypt` hashes in `users.password_hash`):  
   > - Replace `mysql_*` calls with PDO prepared statements via `ConnectionFactory`.  
   > - Replace `md5($password)` lookup with fetching the active user by `:username` and verifying via `password_verify($password, $user['password_hash'])`.  
   > - Regenerate session ID on login (`session_regenerate_id(true)` or CakePHP `Session->renew()`).  
   > - Never log passwords or hashes.

3. **Commit 3 — Migrate `app/Controller/ReportsController.php` (`MED-104` Minimal Compatibility Fix)**:
   > **Claude Prompt (Phase 6 — `MED-104` Compatibility Fix Only):**  
   > Read `tickets/MED-104_maintenance_reports_export.md` and `app/Controller/ReportsController.php`. Apply **only** the minimal PHP 8.3 compatibility fixes (keep service extraction for Phase 7/11):  
   > 1. Replace `$this->request->query['from']` / `['to']` with `?? ''`.  
   > 2. Replace `db_query` / `db_escape` string concatenation with a PDO prepared statement scoped to `:tenant_id` (and `:from` / `:to`).  
   > 3. Replace `each($rows)` with `foreach ($rows as $row)`.  
   > 4. Fix `switch ($row['status']) { case 'void': continue; }` so voided invoices skip cleanly (`continue 2;` or early `if` guard).  
   > 5. Replace `create_function()` in `usort()` with `fn (array $a, array $b): int => $b['billed'] <=> $a['billed']`.  
   > 6. Fix reversed `implode($item['invoices'], '; ')` to `implode('; ', $item['invoices'])` and fix `format_tags_legacy()` in `app/Lib/LegacyHelpers.php`.

4. **Verify Syntax & Smoke Tests on PHP 8.3**:
   ```powershell
   php -l app/Model/User.php
   php -l app/Controller/UsersController.php
   php -l app/Controller/ReportsController.php
   .\vendor\bin\phpunit --testdox .\tests
   ```
   Test `/reports` and `?export=csv` in the PHP 8.3 environment against `medcare_php8_01` and confirm zero errors in `app/tmp/logs/php_errors.log`.

5. **Architecture Milestone — Scaling AI Services for 500 Concurrent Clinics**:
   Document how MedCare CRM protects PHP-FPM workers if an AI clinical-summary or ticket-triage assistant is embedded:
   - **Async Queuing**: Offload heavy batch summaries to Redis / RabbitMQ workers (`medcare_redis` / `medcare_rabbitmq`) so PHP-FPM workers never block 15–30s waiting on LLM APIs.
   - **Streaming (SSE)**: Stream interactive responses via Server-Sent Events to reduce Time-To-First-Byte and prevent HTTP 504 timeouts.
   - **Timeouts & Circuit Breakers**: Enforce strict connect/read timeouts (e.g., 5s / 20s), exponential backoff on `429`/`503`, and a circuit breaker that degrades gracefully when the AI provider is unavailable.
   - **Tenant-Scoped Caching**: Key cached deterministic AI responses strictly by `tenant_id + role + input_hash` — **never** share cache entries across clinics.

---

## Phase 7: Modernising Application Structure (Strangler-Fig PSR-4 Extraction)

### Goals
- Separate **presentation (CakePHP `.ctp` / controllers)**, **business logic (`MedCare\Service\*`)**, and **persistence (`MedCare\Repository\*`)**.
- Introduce **PSR-4 namespaces**, **Composer autoloading**, **interface-based dependency injection**, and **`declare(strict_types=1);`**.

### Step-by-Step Actions
1. **Configure PSR-4 Autoloading in `composer.json`**:
   ```json
   "autoload": {
       "psr-4": {
           "MedCare\\": "src/"
       }
   },
   "autoload-dev": {
       "psr-4": {
           "MedCare\\Tests\\": "tests/"
       }
   }
   ```
   Run `composer dump-autoload`.

2. **Extract `PatientsController::index()` & `Patient` into PSR-4 Classes**:
   Target layout inside `legacy-project/cakephppractice-migrated/`:
   ```text
   src/
   ├── Database/
   │   └── ConnectionFactory.php
   ├── Repository/
   │   ├── PatientRepositoryInterface.php
   │   └── PdoPatientRepository.php
   └── Service/
       └── PatientSearchService.php
   ```
   > **Claude Prompt (Phase 7 — Service Extraction):**  
   > Read `CLAUDE.md`, `docs/coding-standards.md`, `app/Controller/PatientsController.php`, and `app/Model/Patient.php`.  
   > Extract patient search, status filtering, and summary counts into PSR-4 classes under `src/` with `declare(strict_types=1);`:  
   > 1. `MedCare\Repository\PatientRepositoryInterface`:  
   >    - `searchByTenant(int $tenantId, string $keyword = '', ?string $status = null): array`  
   >    - `findByIdForTenant(int $tenantId, int $patientId): ?array`  
   >    - `createForTenant(int $tenantId, array $data): int`  
   > 2. `MedCare\Repository\PdoPatientRepository` using PDO prepared statements, parenthesised `OR` search (`tenant_id = :tenant_id AND (...)`), and `ORDER BY last_name ASC, first_name ASC`.  
   > 3. `MedCare\Service\PatientSearchService` (injected with `PatientRepositoryInterface`):  
   >    - `search(int $tenantId, string $keyword = '', string $status = ''): array` — validates `$tenantId > 0`, maps `$status === '' || $status === '0'` to `null`, trims keyword, and returns `['patients' => ..., 'total' => ..., 'active_count' => ..., 'pending_count' => ...]`.  
   >    - Zero CakePHP superglobals, `$_GET`, `$_POST`, `$_SESSION`, or HTML inside `src/`.  
   > 4. Thin out `app/Controller/PatientsController.php` so it only checks `requireLogin()`, reads `request->query` with `?? ''`, delegates to `PatientSearchService`, and passes `$result` to `app/View/Patients/index.ctp`.

3. **Write Pure Unit Tests (In-Memory Repository Double, No DB Required)**:
   Create `tests/Unit/PatientSearchServiceTest.php` verifying:
   - `search(1, 'Chua', '0')` passes `$status = null` (preserving legacy `?status=0` bookmarks).
   - `search(1, '', 'pending')` passes `$status = 'pending'`.
   - `active_count` and `pending_count` match `PatientsController.php:39-47`.
   - `$tenantId <= 0` throws `InvalidArgumentException`.
   Run `.\vendor\bin\phpunit --testdox .\tests\Unit\PatientSearchServiceTest.php`.

---

## Phase 8: Database Access, PDO Transactions & Behaviour Preservation (`MED-103`)

### Goals
- Enforce **PDO** (`ATTR_ERRMODE => ERRMODE_EXCEPTION`, `ATTR_EMULATE_PREPARES => false`, `;charset=utf8mb4`).
- Wrap multi-table payment writes in **database transactions** (`beginTransaction()` / `commit()` / `rollBack()`).
- Verify native result types, `rowCount()` semantics, and `InnoDB` vs `MyISAM` rollback behaviour.

### Step-by-Step Actions
1. **Verify the 4 PDO Behaviour Pitfalls**:
   - **Native Types (`ATTR_EMULATE_PREPARES => false`)**: Native MySQL/MariaDB prepared statements return `INT` columns as PHP `int` instead of `string` (unlike `mysql_fetch_assoc()`); avoid strict `=== '1'` against integer IDs.
   - **`rowCount()` Semantics**: `UPDATE` returns `0` when values do not change (unless `PDO::MYSQL_ATTR_FOUND_ROWS => true`); never treat `rowCount() === 0` alone as "row missing".
   - **Encoding**: Always include `;charset=utf8mb4` in the PDO DSN.
   - **Storage Engines**: `audit_logs` in `database/schema_legacy_tables.sql:146` uses `ENGINE=MyISAM` (which silently ignores `ROLLBACK`!), whereas `database/schema_php8_tables.sql:145` upgrades `audit_logs` to `ENGINE=InnoDB`.

2. **Refactor `Invoice::recordPayment()` into Transactional `MedCare\Service\BillingService`**:
   > **Claude Prompt (Phase 8 — Transactional PDO Billing Refactor for `MED-103`):**  
   > Read `CLAUDE.md`, `docs/coding-standards.md`, `tickets/MED-103_bug_billing_discount_calculation.md`, `app/Model/Invoice.php`, and `app/Controller/BillingController.php`.  
   > Create `src/Service/BillingService.php` (`declare(strict_types=1);`, injected with `PDO`):  
   > 1. `listInvoices(int $tenantId, ?string $status = null): array` using PDO prepared statements scoped to `:tenant_id` and `usort()` with `<=>`.  
   > 2. `recordPayment(int $tenantId, int $invoiceId, float $amount, string $paymentMethod, int $recordedBy, string $cardLast4 = ''): array`:  
   >    - Rejects `$amount <= 0` (`InvalidArgumentException`).  
   >    - Runs inside `$pdo->beginTransaction()` ... `commit()` with `catch (\Throwable $e)` rollback.  
   >    - Locks row with `SELECT ... FROM invoices WHERE id = :id AND tenant_id = :tenant_id FOR UPDATE`.  
   >    - Rejects missing, `'void'`, already `'paid'` invoices, and overpayments (`$amount > round((float)$invoice['total_due'] - (float)$invoice['amount_paid'], 2)`).  
   >    - Inserts into `payments`, updates `invoices` (`amount_paid`, `status`, `paid_at`), and inserts into `audit_logs` using parameterised queries.  
   >    - **PCI DSS**: Sanitises `$cardLast4` to last 4 digits only and **never** logs raw card numbers.  
   > 3. Leave `calculate_invoice_total()` tax order in `app/Lib/LegacyHelpers.php` unchanged and flag it for Finance sign-off.  
   > 4. Update `app/Controller/BillingController.php` to delegate to `BillingService` and guard `$this->request->data['action'] ?? ''`.

3. **Run Integration Tests Proving Atomicity & PCI Redaction (`tests/Integration/BillingServiceTest.php`)**:
   - Happy path: partial payment (`$17.70` on `INV-2026-0002`) transitions status to `'paid'` and writes `payments` + `audit_logs`.
   - Validation guards: `0.00`, `-50.00`, and `999.00` throw `InvalidArgumentException` with 0 rows inserted.
   - Rollback proof: trigger a DB error mid-transaction (e.g., invalid `recorded_by` FK) and assert 0 orphaned `payments` rows and untouched `invoices` + `audit_logs`.
   - PCI check: confirm `app/tmp/logs/app.log` contains zero raw 16-digit card numbers.

---

# DAY 3 — Ticket Workflow, Quality Gates & Capstone Delivery

## Phase 9: Standardised AI Ticket Workflow (`MED-104`)

### Goals
- Standardise the exact context supplied to Claude at each stage (**Triage → Technical Analysis → Implementation → Verification & PR**).
- Create reusable team prompt templates (`docs/ai-ticket-workflow.md`) and generate an evidence-based technical recommendation for `MED-104`.

### Step-by-Step Actions
1. **Enforce the Stage Context Matrix**:

| Stage | Context Supplied to Claude | Forbidden Inputs | Human Decision Gate |
| --- | --- | --- | --- |
| **1. Triage** | Sanitised ticket (`tickets/*.md`) + `docs/architecture.md` + redacted logs | Raw PII, PAN/CVV, `.env` secrets | Severity & priority sign-off |
| **2. Analysis** | Above + `CLAUDE.md` + touched controllers/models/schemas | Unrelated modules / whole-repo dump | Approve clarification questions |
| **3. Implementation** | Approved option + `docs/coding-standards.md` + baseline tests | Unapproved scope changes | Line-by-line diff review |
| **4. Verification & PR** | `git diff` + actual `phpunit` / `phpstan` / `php -l` output | Fabricated or assumed passes | UAT & release sign-off |

2. **Create `docs/ai-ticket-workflow.md` & Run It on `MED-104`**:
   Generate the 8-section Evidence-Based Technical Recommendation for `tickets/MED-104_maintenance_reports_export.md` citing `app/tmp/logs/php_errors.log:4-6`, `app/Controller/ReportsController.php:30-91`, `app/View/Helper/CrmHelper.php:9-11`, and `app/Lib/LegacyHelpers.php:44-46`.
   Ensure the recommendation explicitly surfaces human clarification questions (CSV formula-injection neutralization for `=`, `+`, `-`, `@`; invalid `from > to` date handling; choosing Option A procedural compatibility vs. Option B `RevenueReportService` extraction for Phase 11).

---

## Phase 10: Adversarial Code Review & CI Quality Gates

### Goals
- Critically inspect AI-generated diffs for hallucinations, security regressions, SQL injection, and silent behaviour changes.
- Enforce automated CI quality gates (`php -l`, `composer validate --strict`, `composer audit`, `phpstan`, `phpunit`).

### Step-by-Step Actions
1. **Audit `patches/flawed_ai_patch_MED-101.diff` Line-by-Line (Do NOT Apply!)**:
   Verify you catch **all 6 planted defects** in the flawed AI patch targeting `app/Model/Patient.php`:

| Diff Line(s) | Flaw Category | Exact Defect in `patches/flawed_ai_patch_MED-101.diff` | Impact if Merged |
| --- | --- | --- | --- |
| **Line 11** | **Hallucinated Column** | Selects `clinic_id` instead of `tenant_id` (`schema.sql` has `tenant_id`) | SQL `Unknown column 'clinic_id'` crash |
| **Line 12** | **Tenant Isolation Breach** | Replaced `WHERE tenant_id = ...` with `WHERE 1=1` | **Critical breach:** exposes all clinics' patients |
| **Lines 18, 27** | **SQL Injection** | Removed `db_escape()` and interpolated `'$keyword'` & `'$status'` directly into SQL | Critical SQL injection vulnerability |
| **Line 26** | **Missing Edge Case (`MED-101`)** | `if ($status != '')` drops `(string)$status !== '0'` | Legacy `?status=0` bookmarks return 0 rows |
| **Line 31** | **Unintended Behaviour Change** | Changed `ORDER BY last_name ASC, first_name ASC` to `ORDER BY created_at DESC` | Breaks alphabetical patient directory |
| **Line 34** | **Incomplete PHP 8.3 Migration** | Left undeclared dynamic property `$this->last_query` | PHP 8.2+ deprecation warning |

2. **Write Acceptance Tests & Run All 4 CI Quality Gates**:
   Create `tests/Integration/Med101AcceptanceTest.php` testing tenant isolation (`"Chua"` → only `MRN-1001`), `status='pending'` (`MRN-1003`), `status='0'`/`''` (all 4 Sunrise patients sorted alphabetically), and SQLi payload `"' OR '1'='1"` (0 rows, no SQL error).
   Run all 4 quality gates and record **verbatim** CLI output:
   ```powershell
   cd legacy-project\cakephppractice-migrated
   composer validate --strict
   Get-ChildItem -Recurse -Filter *.php src,app,tests | ForEach-Object { php -l $_.FullName }
   .\vendor\bin\phpstan analyse src --level=6
   composer audit
   $env:DB_HOST = "127.0.0.1"
   $env:DB_USER = "trainee01"
   $env:DB_PASS = "Trainee01#Med"
   $env:DB_NAME = "medcare_php8_01"
   .\vendor\bin\phpunit --testdox tests
   ```

---

## Phase 11: Final Capstone Delivery (`MED-105` — Revenue Reporting & Unified Verification)

### Goals
- Complete the remaining `MED-105` extraction (`ReportsController` → `MedCare\Service\RevenueReportService` + `MedCare\Repository\PdoReportRepository`).
- Package all 7 Capstone submission deliverables in `CAPSTONE_SUBMISSION.md` backed by **actual** CLI test and static analysis output.

### Step-by-Step Actions
1. **Extract `ReportsController::index()` into `RevenueReportService` (`src/`)**:
   > **Claude Prompt (Phase 11 — Capstone `MED-105` Implementation):**  
   > Read `CLAUDE.md`, `docs/coding-standards.md`, `app/Controller/ReportsController.php`, and `tickets/MED-105_capstone_patient_billing_report.md`.  
   > Implement in `src/` with `declare(strict_types=1);`:  
   > 1. `MedCare\Repository\ReportRepositoryInterface` & `MedCare\Repository\PdoReportRepository` with `fetchInvoicesForReport(int $tenantId, string $from = '', string $to = ''): array` scoped strictly to `i.tenant_id = :tenant_id`.  
   > 2. `MedCare\Service\RevenueReportService`:  
   >    - `buildDoctorSummary(int $tenantId, string $from = '', string $to = ''): array` returning `['doctors' => ..., 'grand_total' => ..., 'collected_total' => ..., 'outstanding_total' => ...]`.  
   >    - Excludes `'void'` invoices cleanly, maps missing doctor to `'Unassigned'`, and sorts doctors descending by `billed` using `<=>`.  
   >    - `renderCsv(array $doctors): string` using `php://temp` + `fputcsv()` (RFC-4180) with `implode('; ', $item['invoices'])`.  
   > 3. Refactor `app/Controller/ReportsController.php` and `app/View/Reports/index.ctp` (fixing `CrmHelper::formatTags()`) to be thin presentation layers with zero PHP 8.3 warnings.  
   > 4. Add `tests/Unit/RevenueReportServiceTest.php` and `tests/Integration/CapstoneWorkflowTest.php`.

2. **Verify All Quality Gates**:
   Re-run `php -l`, `phpstan analyse src --level=6`, and `phpunit --testdox tests` against `medcare_php8_01` after your final edit and capture exact terminal outputs.

3. **Assemble `CAPSTONE_SUBMISSION.md` (7 Required Deliverables)**:
   1. **Structured 8-Part Ticket Analysis & Clarification Questions** (`MED-105`, CSV injection, open date bounds, tax-order sign-off).
   2. **Code & Dependency Map** (CakePHP routes/controllers → PSR-4 services/repositories → DB tables → legacy libs).
   3. **Proposed Implementation & Rationale** (why Strangler-Fig extraction + PDO beats a risky big-bang framework rewrite).
   4. **Focused PHP 8.3 Migration Diff** (`git diff --stat` and key diff highlights).
   5. **Automated PHPUnit & PHPStan Output** (verbatim CLI results; zero fabricated counts).
   6. **Pull-Request Summary** (multi-tenant verification, PCI/PII log audit, known limitations, review checklist).
   7. **Deployment & Rollback Plan** (staging smoke test, `medcare_php8_XX` DB prerequisites, canary clinic cutover, container switchback).

### Capstone Assessment Rubric
| Assessment Criterion | Weight | What Assessors Verify |
| --- | --- | --- |
| **Ticket understanding & evidence** | **20%** | Exact `file:line` citations, verified findings vs. hypotheses, valid clarification questions |
| **Implementation correctness & PHP 8.3 compatibility** | **30%** | Zero PHP 8.3 errors/warnings, strict `tenant_id` scoping, PDO prepared statements & transactions, parity |
| **Test quality & behaviour preservation** | **25%** | Unit + integration tests from acceptance criteria (`void`, `status='0'`, SQLi, cross-tenant, rollback), actual CLI output |
| **Maintainability & code review** | **15%** | Clean PSR-4 Strangler-Fig separation, small reviewable diffs, caught all 6 flaws in `flawed_ai_patch_MED-101.diff` |
| **Documentation & migration planning** | **10%** | Clear PR summary, PCI/PII safeguards, and practical deployment/rollback plan |

---

## Phase 12: Capstone Demonstration & Separate Product Roadmaps

### Goals
- Present the validated PHP 8.3 CakePHP pilot with live walkthrough and verbatim test/static-analysis output.
- Produce **separate, actionable migration roadmaps** (`ROADMAPS.md`) for both functional products/workstreams plus the shared database upgrade workstream.

### Step-by-Step Actions
1. **Live Capstone Pilot Walkthrough**:
   - Sign in as `admin_sunrise` (`tenant_id = 1`) on PHP 8.3 against `medcare_php8_01`.
   - Demonstrate `/patients?q=Chua` (only `MRN-1001`, zero Tenant 2 leak), `/patients?status=pending` (only `MRN-1003`), `/billing` (transactional payment + no raw PAN in logs), and `/reports` + CSV export.
   - Present verbatim `php -l`, `phpstan`, and `phpunit` results alongside open Finance/Operations questions (`calculate_invoice_total()` tax order, `MED-102` doctor visibility).

2. **Generate `ROADMAPS.md` (Two Product Roadmaps + Linked Database Workstream)**:
   > **Claude Prompt (Phase 12 — Product Migration Roadmaps):**  
   > Based strictly on our Phase 1 Risk Register and verified `CAPSTONE_SUBMISSION.md`, author `ROADMAPS.md` with two separate roadmaps plus the linked database workstream:  
   > - **Roadmap 1: MedCare Patient & Appointment Portal** (`UsersController`, `PatientsController`, `AppointmentsController`, `Patient`, `Appointment`, `LegacyTenantGuard`, `auth`).  
   > - **Roadmap 2: MedCare Billing, Payments & Revenue Reporting** (`BillingController`, `ReportsController`, `Invoice`, `CrmHelper`, `LegacyHelpers`).  
   > - **Linked Database Workstream**: `medcare_legacy_XX` (MySQL 5.7 / `utf8` / `MyISAM` `audit_logs` / `'0000-00-00'` DOB / MD5) → `medcare_php8_XX` (MySQL 8 / MariaDB 12 / `utf8mb4` / `InnoDB` / `NULL` DOB / `bcrypt`).  
   > For each roadmap, specify: **Validated Pilot Scope**, **Remaining Waves & Dependencies**, **Effort Estimates**, **UAT Criteria**, **Staged Rollout (Canary `SUNRISE-01` → GA)**, **Monitoring & Alerting**, and **Rollback Plan**. Do not mark unmigrated modules (`AppointmentsController`, `createPatientForTenant`, dual-hash login) as complete.

| Section | Product A: Patient & Appointments | Product B: Billing & Reporting |
| --- | --- | --- |
| **Validated Pilot** | `PatientSearchService` + `PdoPatientRepository` (`MED-101`), `LegacyTenantGuard` `__construct()` | `RevenueReportService` (`MED-104`/`MED-105`), transactional `BillingService` (`MED-103`) |
| **Remaining Backlog** | `AppointmentsController` (`MED-102` cross-tenant `POST` check + PDO), `Patient::createPatientForTenant()` (`mcrypt` → Sodium/OpenSSL, nullable `dob`), dual-hash `md5` → `password_hash()` login transition, CakePHP 2.10 shell retirement | Finance sign-off on `calculate_invoice_total()` tax order, `BillingController` full E2E UAT, historical `app.log` PCI redaction sweep |
| **DB Dependencies** | `patients.dob` (`'0000-00-00'` → `NULL`), `utf8` → `utf8mb4` | `audit_logs` (`MyISAM` → `InnoDB`), `payments.fk_pay_user` FK enforcement |
| **UAT Sign-Off** | Clinic Managers (`SUNRISE-01`, `HARBOR-02`): 0 cross-tenant leaks, appointment scheduling passes | Finance & Compliance: 100% cent-for-cent invoice parity, 0 raw PANs in logs |
| **Staged Rollout** | Canary clinic (`SUNRISE-01`) 48h → remaining clinics | Canary clinic behind feature flag / dual-run report comparison → all clinics |
| **Monitoring** | `php_errors.log` (0 warnings/fatals), HTTP 5xx rate, auth failures | Payment deadlock alerts, failed transaction rollbacks, CSV export latency |
| **Rollback Plan** | Route traffic back to isolated `medcare_cake_php56` pool; keep schema backward-compatible during cutover window | Immediate switchback to PHP 5.6 pool if invoice/payment drift > 0; defer destructive DB drops until rollback window closes |

---

## Technical References
- PHP Unsupported Branches (EOL): https://www.php.net/eol.php
- Migrating from PHP 5.6.x to PHP 7.0.x: https://www.php.net/manual/en/migration70.php
- PHP 8.0 Backward Incompatible Changes: https://www.php.net/manual/en/migration80.incompatible.php
- CakePHP 2.x Migration / EOL Reference: https://book.cakephp.org/2/en/appendices.html
- Claude Code Best Practices: https://code.claude.com/docs/en/best-practices
