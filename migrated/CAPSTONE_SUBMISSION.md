# MedCare CRM — PHP 5.6 → PHP 8.3 Capstone Submission (MED-105)

| | |
|---|---|
| **Product** | MedCare CRM `v5.7.2-legacy` (CakePHP 2.10, PHP 5.6, MySQL 5.7) |
| **Target** | PHP 8.3.37 · CakePHP 2 PHP 8 fork · PDO · PHPUnit 11.5 · PHPStan 1.12 · MariaDB 12.0.2 |
| **Workspace** | `migrated/` (the legacy folder `claude-php-migration-capstone/` is unchanged) |
| **Database used for tests** | `medcare_php8_15` (non-root trainee account) |
| **Evidence captured** | 2026-12-03, on the workstation that will run the pilot |

## Status at a glance

| Area | Result |
|---|---|
| PHP 8.3 compatibility | ✅ 13/13 checklist items fixed; 59 files lint-clean; no warnings on any route (smoke test) |
| Tickets | ✅ All bugs in MED-101, 102, 103, 104 fixed and tested. ⏳ MED-102 summary bar not built (change request, product-owner decision). |
| Strangler-Fig extraction (MED-105 req. 3) | ✅ **Done** for patient search (guide Phase 7), billing (Phase 8) and revenue reporting (Phase 11): `PatientSearchService`, `BillingService`, `RevenueReportService` and two PDO repositories in `src/`. The three controllers delegate to them; the legacy `Patient`/`Invoice` methods stay as thin facades. Appointments and login are the next wave (`ROADMAPS.md`). |
| Tests | ✅ 128 tests, 469 assertions, 0 failures (63 unit + 65 integration) |
| Static analysis / dependencies | ✅ PHPStan level 6 on `src/` (9 classes, including the 3 services): no errors. `composer audit`: no advisories. `composer validate --strict`: valid. |
| Data safety | ✅ The test run left the database identical to the seed snapshot; migrated `app.log` has 0 card numbers and 0 national IDs |
| Version control | 🟡 Root repository `C:\project-migration`: legacy baseline `47a7451`; the compatibility and ticket fixes are in **one** commit `9490dd3`. The Phase 7, 8 and 11 extraction is **not committed yet** (planned as one commit per phase). The diff below was produced with `git diff --no-index` between the two folders. |

## Document index

| # | Deliverable (MED-105) | Where |
|---|---|---|
| 1 | Product inventory, risk register, `CLAUDE.md` | [`docs/01-product-inventory-and-risk-register.md`](docs/01-product-inventory-and-risk-register.md), [`CLAUDE.md`](CLAUDE.md) |
| — | Request trace (Phase 2) | [`docs/02-request-trace-patients.md`](docs/02-request-trace-patients.md) |
| 2 | 8-part ticket analyses + clarification questions | [`docs/03-ticket-analysis.md`](docs/03-ticket-analysis.md), [`docs/ai-ticket-workflow.md`](docs/ai-ticket-workflow.md) (MED-104 worked example), §1 below |
| 3 | Compatibility checklist + code/dependency map | §2 below |
| 4 | Migration diff | §3–4 below; per-file notes in [`MIGRATION_NOTES.md`](MIGRATION_NOTES.md) §2 |
| 5 | PHPUnit + PHPStan **actual output** | §5 below |
| 6 | Adversarial patch review + CI gates | [`docs/flawed-patch-review-MED-101.md`](docs/flawed-patch-review-MED-101.md), §5 below |
| 7 | PR summary, deployment/rollback plan, roadmaps | §6, §7 below, [`ROADMAPS.md`](ROADMAPS.md) |
| — | AI scaling design (Phase 6) | [`docs/ai-scaling-architecture.md`](docs/ai-scaling-architecture.md) |

`legacy:` = `../claude-php-migration-capstone/`; any other path is in `migrated/`.

---

## 1. Ticket analysis & clarification questions

The full 8-part analyses are in `docs/03-ticket-analysis.md`. Every question raised, with its current status:

| # | Ticket | Question | Owner | Status |
|---|---|---|---|---|
| 1 | MED-103 | Is GST applied before or after insurance? Can `total_due` be negative? | Finance | **Decided: after insurance, floored at 0.** The 4 stored seed invoices only reconcile with this rule (`docs/03` MED-103 §2). *Finance countersignature still to be recorded.* |
| 2 | MED-103 | Can void invoices take payments? | Finance | **Decided: ticket rules only** (not rejected just for being void). The course guide suggested rejecting them; flagged for Finance. |
| 3 | MED-103 | Retry automatically on deadlock, or ask the user to resubmit? | Eng / Ops | Current behaviour: the transaction rolls back and the user sees "Failed to record payment". No automatic retry. |
| 4 | MED-104 | Neutralise CSV formula injection (`=`, `+`, `-`, `@`)? | Compliance | **Decided: neutralise** (leading `'`) |
| 5 | MED-104 | `from > to` date range: error, swap or empty? | Product | **Open**; legacy behaviour (empty report) kept |
| 6 | MED-104 | Validate the date format? | Product / Eng | **Open** |
| 7 | MED-102 | Exclude `cancelled`/`no_show` from projected fees? | Operations | **Open**: blocks the summary bar |
| 8 | MED-102 | Doctors see only their own appointments? | Operations | **Open**: blocks the summary bar |
| 9 | MED-102 | Must `doctor_id` be a user with `role = 'doctor'`? Today any user of the same clinic passes. | Operations | **Open** (new finding) |
| 10 | MED-105 | Is the service extraction a release gate or a follow-up? | Eng lead | **Done in this pilot** (guide Phases 7, 8, 11; §3) |
| 11 | MED-105 | How will production MD5 password hashes be migrated? | Eng / Security | **Open: cut-over blocker** (risk R-12, §7) |
| 12 | Platform | Move the static `LEGACY_CRYPTO_KEY` out of source; switch to strict `sql_mode` | Security / DBA | **Open** (R-14, R-11) |
| 13 | MED-101 / 105 | Patient search now trims the keyword (`?q=%20Chua%20` finds Daniel Chua; legacy found nothing), as the guide's Phase 7 specifies. Keep it? | Product | **Open**: implemented, needs confirmation |

---

## 2. Compatibility checklist & code/dependency map

### 2a. PHP 5.6 → 8.3 compatibility checklist (Phase 5): 13/13 fixed

| # | Legacy pattern | Legacy location | PHP impact | Fix in `migrated/` | Test |
|---|---|---|---|---|---|
| 1 | CakePHP 2.10 core | `legacy:composer.json:10` | Framework won't boot on 8.x | CakePHP 2 PHP 8 fork, lock pinned at `b024bc1f` | whole suite |
| 2 | `mysql_*` | `legacy:app/Lib/LegacyDb.php:21-67`, `legacy:app/Controller/ReportsController.php:47` | Fatal (7.0) | PDO wrapper `app/Lib/LegacyDb.php:22-125`, `src/Database/ConnectionFactory.php` | all integration tests, `ConnectionFactoryTest` |
| 3 | `eregi`, `ereg`, `split` | `legacy:app/Lib/LegacyHelpers.php:21,28,38` | Fatal (7.0) | `preg_match` with the same patterns, `explode` (`app/Lib/LegacyHelpers.php:28-52`) | `LegacyHelpersTest` |
| 4 | `mcrypt_encrypt` | `legacy:app/Lib/LegacyHelpers.php:75` | Fatal (7.2) | OpenSSL AES-256-GCM, random IV (`app/Lib/LegacyHelpers.php:129-170`) | `testNoteEncryptionRoundTripsAndDetectsTampering` |
| 5 | `continue` inside `switch` | `legacy:app/Controller/ReportsController.php:59` | Warning (7.3) | `switch` replaced by a status whitelist; void skipped (`src/Service/RevenueReportService.php:26,48`) | `RevenueReportServiceTest::testVoidInvoicesAreExcludedFromEveryTotal`, `CapstoneWorkflowTest::testVoidAndUnassignedInvoicesOnRealData` |
| 6 | `each()`, `create_function()` | `legacy:app/Model/Patient.php:57`, `legacy:app/Model/Invoice.php:34`, `legacy:app/Controller/ReportsController.php:55,79` | Fatal (8.0) | `foreach`; arrow functions with `<=>` (`BillingService::listInvoices()`, `src/Service/RevenueReportService.php:68`) | `BillingServiceTest::testListInvoices…Sorted…`, `InvoicePaymentTest::testListInvoices…Sorted…` |
| 7 | `usort` float subtraction | `legacy:app/Controller/ReportsController.php:79` | Truncates to int; cents-apart doctors compare equal | `$b['billed'] <=> $a['billed']` (`src/Service/RevenueReportService.php:68`) | `RevenueReportServiceTest::testDoctorsAreSortedByBilledDescendingWithoutCentTruncation` |
| 8 | PHP 4 constructor | `legacy:app/Lib/LegacyTenantGuard.php:13` | Ignored on 8.0 → **tenant 0** | `__construct(int)`, `private int $tenantId` (`app/Lib/LegacyTenantGuard.php:12`) | `LegacyTenantGuardTest` |
| 9 | Loose `$status != 0` | `legacy:app/Model/Patient.php:42` | Behaviour flips on 8.0 | `''` and `'0'` → all statuses, strict comparison (`PatientSearchService::normaliseStatus()`, `src/Service/PatientSearchService.php:56`) | `PatientSearchServiceTest`, `Med101AcceptanceTest` |
| 10 | `implode($pieces, $glue)` | `legacy:app/Lib/LegacyHelpers.php:45`, `legacy:app/Controller/ReportsController.php:90` | `TypeError` (8.0) | `implode(', ', (array) $tags)`; `implode('; ', …)` in `RevenueReportService::renderCsv()` (`src/Service/RevenueReportService.php:97`) | `testParseAndFormatTags`, `testRenderReportCsvIsRfc4180`, `RevenueReportServiceTest::testRenderCsvIsRfc4180WithFormulaCellsNeutralised` |
| 11 | `get_magic_quotes_gpc()` | `legacy:app/Lib/LegacyHelpers.php:11` | Fatal (8.0) | Removed (`app/Lib/LegacyHelpers.php:20`) | `testSanitizeInputTrimsAndAcceptsNull` |
| 12 | Optional parameter before required | `legacy:app/Lib/LegacyHelpers.php:54` | Deprecation (8.0) | The unused `= 0` default was removed. Argument order is unchanged, so no caller changes. | `testCalculateInvoiceTotalHasNoOptionalBeforeRequiredParameter` |
| 13 | `count(null)`, undefined request keys, dynamic property | `legacy:app/Model/Invoice.php:103`; `legacy:app/Controller/PatientsController.php:33-34`, `legacy:app/Controller/ReportsController.php:30-31`; `legacy:app/Model/Patient.php:49` | `TypeError` / Warning / Deprecation (8.0, 8.2) | `is_countable` (still returns 0); `?? ''` on every request read; `private ?string $lastQuery` (`src/Repository/PdoPatientRepository.php:26`) | `testCountBillableItemsKeepsLegacyNullBehaviour`, `Med101AcceptanceTest` |

Also found and fixed:
- `AppHelper` was missing (R-09).
- Views pass nullable columns to `htmlspecialchars`, which is deprecated in 8.1; fixed with `(string)` casts in every `.ctp` file.

### 2b. Code & dependency map

```text
Route            Controller (app/Controller)        Service / Repository (src/), Model (app/Model)             Tables (tenant-scoped by :tenant_id)
/login           UsersController::login        -->  User::authenticateLegacy (password_verify)              --> users
/dashboard       UsersController::dashboard
/logout          UsersController::logout
/patients        PatientsController::index     -->  PatientSearchService::search                           --> patients
                                                      └─> PdoPatientRepository (PatientRepositoryInterface)
                   inline create               -->  Patient::createPatientForTenant (facade) ─> PdoPatientRepository::createForTenant
/appointments    AppointmentsController::index -->  Appointment::scheduleForTenant (MED-102)               --> appointments, patients, users
/billing         BillingController::index      -->  BillingService::listInvoices / recordPayment (MED-103) --> invoices, payments, audit_logs
                   preview total               -->  calculate_invoice_total() (LegacyHelpers)
/reports         ReportsController::index      -->  RevenueReportService::buildDoctorSummary / renderCsv  --> invoices, patients, appointments, users
                                                      └─> PdoReportRepository (ReportRepositoryInterface)
                 View: CrmHelper::formatTags   -->  format_tags_legacy()

Legacy facades:  Patient::searchPatients/getPatientById/createPatientForTenant, Invoice::listInvoices/recordPayment,
                 render_report_csv(), csv_safe_cell()  ─> delegate to the src/ classes above (old return contracts kept)
DB access:       services/repositories receive the shared PDO from db_connection() (app/Lib/LegacyDb.php)
                   └─> src/Database/ConnectionFactory.php (PDO, utf8mb4, ERRMODE_EXCEPTION, EMULATE_PREPARES=false)
Configuration:   app/Config/bootstrap.php ─> src/Config/EnvLoader.php (.env, never overrides real env)
Logging:         log_crm_event() ─> redact_log_context() ─> app/tmp/logs/app.log   (PII → [REDACTED], card → card_last4)
                 BillingService gets log_crm_event(...) injected and passes only card_last4
Framework shell: vendor/cakephp/cakephp (kamilwylegala/cakephp2-php8 @ b024bc1f) — routing, sessions, views
```

PSR-4 `src/` holds the infrastructure (`MedCare\Database\ConnectionFactory`, `MedCare\Config\EnvLoader`), three services (`MedCare\Service\PatientSearchService`, `BillingService`, `RevenueReportService`) and two repositories with their interfaces (`MedCare\Repository\PdoPatientRepository`, `PdoReportRepository`). All use `declare(strict_types=1);` and take no CakePHP objects, superglobals, session or HTML, so the service rules are unit-tested without a database.

---

## 3. Proposed implementation & rationale

**Chosen:** a two-step Strangler-Fig migration on a community PHP 8 fork of CakePHP 2.
- **Phase A (commit `9490dd3`):** fix PHP 8.3 compatibility and security **inside the existing CakePHP 2 structure**. All SQL moves to PDO behind the legacy function names.
- **Phase B (guide Phases 7, 8, 11):** extract patient search, billing and revenue reporting into PSR-4 services and repositories in `src/` (`strict_types`, injected PDO). The routes, views and sessions stay in CakePHP; the controllers delegate to the services; the old model methods remain as facades so existing callers and tests keep working.

**Why not a big-bang rewrite to CakePHP 5:**
1. **No safety net.** The legacy app had zero automated tests. Rewriting first would leave nothing to prove behaviour parity, and Finance needs cent-for-cent parity.
2. **Urgency.** MED-101 (PII leak), MED-102 (cross-clinic writes) and MED-103 (card data in logs, orphaned payments) are live security and compliance defects. A rewrite would hold them hostage to a multi-month project.
3. **Small, reviewable diffs.** 22 app files changed, +729/−431 lines (§4). Every change is traceable to a checklist row or a ticket, and each extraction phase came with its own tests.
4. **Reversible.** Routes, views and session handling are unchanged, so the PHP 5.6 pool can take traffic back (§7).

**Why keep the legacy function names (`db_query()` etc.) over PDO:** callers did not need rewriting, which kept the diff focused. Binding is now mandatory, because `db_escape()` was deleted, so SQL concatenation fails review instead of passing quietly.

**Trade-offs accepted:**
- The fork is unofficial (R-08).
- Appointments (MED-102), login and inline patient-creation validation still live in CakePHP models; that is the next extraction wave.
- PHPStan covers only `src/` (R-15). The three services are there now; `app/` (models, controllers, `LegacyHelpers`) is still unchecked.

**Deviations from the course guide** (all deliberate and recorded):

| Guide says | Done instead | Reason |
|---|---|---|
| Workspace `cakephppractice-migrated/` with its own `git init` and micro-commits | `migrated/` inside the root repository; phase A as one commit (`9490dd3`), phase B not yet committed | Folder name and commit layout chosen by the project owner |
| Phase 4: reproduce MED-101 on the PHP 5.6 container | Reproduced from the production log (`legacy:app/tmp/logs/app.log:4`) and by code reading | Docker is not installed on this workstation |
| Phase 7, 8, 11: controllers and models replaced by `PatientSearchService`, `BillingService`, `RevenueReportService` | Services done; the legacy `Patient`/`Invoice` methods and `render_report_csv()` are kept as facades over them | Keeps the old return contracts for remaining callers, and lets the existing acceptance tests (`Med101AcceptanceTest`, `InvoicePaymentTest`, `LegacyHelpersTest`) prove parity unchanged |
| Phase 8: leave GST order unchanged | GST after insurance | Product-owner decision, backed by the seed data |
| Phase 8: reject void invoices | Not rejected | Product-owner decision: ticket rules only |
| Test file names (`BaselineInvoiceHelperTest`, `PatientSearchRegressionTest`) | `LegacyHelpersTest`, `Med101AcceptanceTest` | Same assertions; named after the code under test. Mapping in Appendix A. |

---

## 4. Focused PHP 8.3 migration diff

### 4a. Diff stat (verbatim)

Run from `C:\project-migration`. `--ignore-cr-at-eol` stops line-ending-only differences from counting as changes. Git-ignored runtime files under `app/tmp/` are filtered out, and the total was recomputed from `--numstat` over the same files.

```text
$ git diff --no-index --ignore-cr-at-eol --stat=110 --stat-graph-width=20 -- claude-php-migration-capstone/app migrated/app | grep -v app/tmp/
 {claude-php-migration-capstone => migrated}/app/Config/bootstrap.php              |  17 +-
 {claude-php-migration-capstone => migrated}/app/Config/database.php               |   9 +-
 .../app/Controller/AppointmentsController.php                                     |  44 ++---
 {claude-php-migration-capstone => migrated}/app/Controller/BillingController.php  |  70 +++++--
 {claude-php-migration-capstone => migrated}/app/Controller/PatientsController.php |  63 +++---
 {claude-php-migration-capstone => migrated}/app/Controller/ReportsController.php  | 131 ++++++-------
 {claude-php-migration-capstone => migrated}/app/Controller/UsersController.php    |  10 +-
 {claude-php-migration-capstone => migrated}/app/Lib/LegacyDb.php                  | 141 ++++++++++----
 {claude-php-migration-capstone => migrated}/app/Lib/LegacyHelpers.php             | 206 ++++++++++++++++----
 {claude-php-migration-capstone => migrated}/app/Lib/LegacyTenantGuard.php         |  23 +--
 {claude-php-migration-capstone => migrated}/app/Model/Appointment.php             |  51 +++++
 {claude-php-migration-capstone => migrated}/app/Model/Invoice.php                 | 130 +++++-------
 {claude-php-migration-capstone => migrated}/app/Model/Patient.php                 | 159 ++++++++-------
 {claude-php-migration-capstone => migrated}/app/Model/User.php                    |  28 +--
 {claude-php-migration-capstone => migrated}/app/View/Appointments/index.ctp       |  12 +-
 {claude-php-migration-capstone => migrated}/app/View/Billing/index.ctp            |   8 +-
 /dev/null => migrated/app/View/Helper/AppHelper.php                               |  12 ++
 {claude-php-migration-capstone => migrated}/app/View/Patients/index.ctp           |  16 +-
 {claude-php-migration-capstone => migrated}/app/View/Reports/index.ctp            |  14 +-
 {claude-php-migration-capstone => migrated}/app/View/Users/dashboard.ctp          |   2 +-
 {claude-php-migration-capstone => migrated}/app/View/Users/login.ctp              |   4 +-
 {claude-php-migration-capstone => migrated}/app/webroot/index.php                 |  10 +-
 22 files changed, 729 insertions(+), 431 deletions(-)   [app/tmp runtime files excluded; recomputed with --numstat]
```

New files outside `app/`: `src/` (9 classes: 2 infrastructure, 3 services, 2 repositories, 2 repository interfaces), `tests/` (15 test files + `DatabaseTestCase` + the `InMemoryPatientRepository` test double + bootstrap + lint runner), `index.php`, `phpunit.xml.dist`, `phpstan.neon.dist`, `.env.example`, `.gitignore`, `docker/entrypoint.sh`. `src/` and `tests/` total 3,004 lines. `composer.json`: +49/−8.

### 4b. Key diff highlights

**MED-101: tenant leak and status filter** (`legacy:app/Model/Patient.php:30-43` → `src/Repository/PdoPatientRepository.php:34-51`, `src/Service/PatientSearchService.php:56-59`)
```diff
-             . "FROM patients WHERE tenant_id = " . $scopedTenantId;
-            $sql .= " AND first_name LIKE '%" . $safe . "%' OR last_name LIKE '%" . $safe . "%' OR mrn = '" . $safe . "'";
-        if ($status != '' && $status != 0) {
-            $sql .= " AND status = '" . db_escape($status) . "'";
+        $sql = 'SELECT ' . self::SEARCH_COLUMNS . ' FROM patients WHERE tenant_id = :tenant_id';
+            $sql .= ' AND (first_name LIKE :kw_first OR last_name LIKE :kw_last OR mrn = :kw_mrn)';
+        return ($status === '' || $status === '0') ? null : $status;   // PatientSearchService::normaliseStatus()
+        if ($status !== null) {
+            $sql .= ' AND status = :status';
```

**Strangler-Fig: thin controller** (`legacy:app/Controller/PatientsController.php:36-49` → `app/Controller/PatientsController.php:42`)
```diff
-        $patients = $this->Patient->searchPatients($tenantId, $keyword, $status);
-        $activeCount  = 0;
-        $pendingCount = 0;
-        foreach ($patients as $p) { if ($p['status'] == 'active') { $activeCount++; } elseif ($p['status'] == 'pending') { $pendingCount++; } }
+            $result = $this->patientSearchService()->search($tenantId, $keyword, $status);
+        // PatientSearchService: rejects tenant <= 0, '' / '0' = all statuses, trims the keyword, returns active/pending counts
```

**Silent tenant-0 bug on PHP 8** (`legacy:app/Lib/LegacyTenantGuard.php:10-15` → `app/Lib/LegacyTenantGuard.php`)
```diff
-    var $tenant_id;
-    function LegacyTenantGuard($tenant_id) {
+    private int $tenantId;
+    public function __construct(int $tenantId)
+    {
```

**MED-103: atomic, validated payment** (`legacy:app/Model/Invoice.php:58-82` → `src/Service/BillingService.php:83-191`, abridged)
```diff
-        $sql = "SELECT * FROM invoices WHERE id = $invoiceId AND tenant_id = $tenantId LIMIT 1";
-        // Step 1: Insert payment (no transaction!)
-        // Step 2: Update invoice totals (if this fails, payment is orphaned!)
-        db_query($updateSql);
+        if ($amountCents <= 0) { throw new InvalidArgumentException('Payment amount must be greater than zero'); }
+        $this->pdo->beginTransaction();
+                'SELECT total_due, amount_paid FROM invoices WHERE id = :id AND tenant_id = :tenant_id LIMIT 1 FOR UPDATE'
+            if ($amountCents > $remainingCents) { throw new InvalidArgumentException(sprintf('Payment exceeds …')); }
+            // INSERT payments, UPDATE invoices, INSERT audit_logs ('RECORD_PAYMENT') — all bound parameters
+            $this->pdo->commit();
+        } catch (Throwable $e) { if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); } throw $e; }
+                'card_last4' => self::cardLast4($cardLast4),   // only the last 4 digits reach the logger
```

**MED-103: GST after insurance** (`legacy:app/Lib/LegacyHelpers.php:54-58` → `app/Lib/LegacyHelpers.php:71-77`)
```diff
-function calculate_invoice_total($discount_percent = 0, $subtotal, $insurance_coverage = 0, $tax_rate = TAX_RATE) {
-    $tax_amount      = round($after_discount * $tax_rate, 2);
-    $total_due       = round($after_discount - $insurance_coverage + $tax_amount, 2);
+function calculate_invoice_total($discount_percent, $subtotal, $insurance_coverage = 0, $tax_rate = TAX_RATE)
+{
+    $taxable_amount  = max(0, $after_discount - $insurance_coverage);
+    $tax_amount      = round($taxable_amount * $tax_rate, 2);
+    $total_due       = round($taxable_amount + $tax_amount, 2);
```

**PCI: card data never logged** (`legacy:app/Lib/LegacyHelpers.php:86-90` → `app/Lib/LegacyHelpers.php:183-230`)
```diff
-    $line = sprintf("[%s] [%s] %s %s\n", $timestamp, strtoupper($level), $message, json_encode($context));
+    $line = sprintf(
+        "[%s] [%s] %s %s\n",
+        $timestamp,
+        strtoupper((string) $level),
+        mask_card_numbers($message),
+        json_encode(redact_log_context($context))
+    );
```

**MED-102: cross-clinic booking refused** (`legacy:app/Controller/AppointmentsController.php:19-30` → `app/Model/Appointment.php:26-36`)
```diff
-            // Note (MED-102): Missing check that $patientId and $doctorId belong to $tenantId!
+        $patient = db_fetch_one(db_query("SELECT id FROM patients WHERE id = :id AND tenant_id = :tenant_id LIMIT 1", …));
+        $doctor  = db_fetch_one(db_query("SELECT id FROM users WHERE id = :id AND tenant_id = :tenant_id LIMIT 1", …));
+        if ($patient === null || $doctor === null) { return array('error' => 'Patient or doctor does not belong to this clinic'); }
```

**MED-104 / MED-105: report on PHP 8.3 + RFC 4180 CSV** (`legacy:app/Controller/ReportsController.php:54-91` → `src/Service/RevenueReportService.php:36-100`)
```diff
-        while (list($k, $row) = each($rows)) {
-                    continue;
-            usort($doctorList, create_function('$a, $b', 'return $b["billed"] - $a["billed"];'));
-                $invList = implode($item['invoices'], '; ');
+        foreach ($this->reports->fetchInvoicesForReport($tenantId, $from, $to) as $row) {
+            if (!in_array((string) ($row['status'] ?? ''), self::REPORTED_STATUSES, true)) { continue; }   // void excluded
+        usort($doctors, static fn (array $a, array $b): int => $b['billed'] <=> $a['billed']);
+                self::csvSafeCell(implode('; ', $item['invoices'])),   // renderCsv(): fputcsv, CRLF, formula guard
```

The highlights are abridged: `…` marks elided arguments, and the `{ … }` one-liners condense multi-line blocks. The cited line ranges point to the full code.

---

## 5. Automated quality gates: actual output (verbatim)

Run from `C:\project-migration\migrated` on 2026-12-03, after the Phase 11 changes, in this order, against `medcare_php8_15`. Nothing below was edited. The only exceptions: `composer lint` is shown as its last 4 lines (its full output lists all 59 files with `OK`), and `--no-ansi` / `--colors=never` were used so the output reads as plain text.

### Runtime
```text
$ php -v
PHP 8.3.37 (cli) (built: Nov 18 2026 01:04:48) (NTS Visual C++ 2019 x64)
```

### Gate 1: Composer manifest
```text
$ composer validate --strict
./composer.json is valid
exit=0
```

### Gate 2: Syntax (`php -l` on every `.php` and `.ctp` under `app/`, `src/`, `tests/`)
```text
$ composer lint
> php tests/lint.php
OK    tests\bootstrap.php
OK    tests\lint.php

59 file(s) checked with PHP 8.3.37, 0 failure(s).
```

### Gate 3: PHPStan level 6 (`src/`)
```text
$ vendor/bin/phpstan analyse --no-progress

⚠️  You're running an old version of PHPStan.️

The last release in the 1.12.x series with new features
and bugfixes was released on July 17th 2025,
that's 504 days ago.

Since then more than 65 new PHPStan versions were released
with hundreds of new features, bugfixes, and other
quality of life improvements.

To learn about what you're missing out on, check out
this blog with articles about the latest major releases:
https://phpstan.org/blog

Upgrade today to PHPStan 2.2 or newer by using
"phpstan/phpstan": "^2.2" in your composer.json.

Note: Using configuration file C:\project-migration\migrated\phpstan.neon.dist.

 [OK] No errors                                                                                                        

exit=0
```
PHPStan prints a notice that a newer major version exists. `^1.11` is the version the course guide specifies; moving to 2.x is a backlog item. The gate result is `[OK] No errors`, now covering the three services and two repositories.

### Gate 4: Dependency vulnerabilities
```text
$ composer audit
No security vulnerability advisories found.
exit=0
```

### Gate 5: PHPUnit (unit + integration)
```text
$ vendor/bin/phpunit --testdox --colors=never
PHPUnit 11.5.58 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.3.37
Configuration: C:\project-migration\migrated\phpunit.xml.dist

...............................................................  63 / 128 ( 49%)
....................................[DB ERROR] recordPayment rolled back: SQLSTATE[23000]: Integrity constraint violation: 1452 Cannot add or update a child row: a foreign key constraint fails (`medcare_php8_15`.`payments`, CONSTRAINT `fk_pay_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`))
.[DB ERROR] recordPayment rolled back: Simulated failure while updating the invoice
.....................[DB ERROR] createPatientForTenant failed: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '1-MRN-TEST-P7C' for key 'uq_tenant_mrn'
..... 126 / 128 ( 98%)
..                                                              128 / 128 (100%)

Time: 01:09.534, Memory: 12.00 MB

Appointment Scheduling (MedCare\Tests\Integration\AppointmentScheduling)
 ✔ Other clinics patient is rejected
 ✔ Other clinics doctor is rejected
 ✔ Missing ids are rejected
 ✔ Own patient and doctor are scheduled

Billing Service (MedCare\Tests\Integration\BillingService)
 ✔ Paying the remaining balance marks the invoice paid and writes payment and audit
 ✔ Partial payment keeps status partial
 ✔ Rejected amounts throw and write nothing with data set "zero"
 ✔ Rejected amounts throw and write nothing with data set "negative"
 ✔ Rejected amounts throw and write nothing with data set "one cent over the balance"
 ✔ Rejected amounts throw and write nothing with data set "far over the balance"
 ✔ Already paid invoice is rejected
 ✔ Another tenants invoice is not found
 ✔ Foreign key failure mid transaction rolls everything back
 ✔ Real logger writes only card last 4 to app log
 ✔ App log contains no raw card numbers
 ✔ List invoices is tenant scoped and sorted by total due descending
 ✔ List invoices status filter

Billing Service (MedCare\Tests\Unit\BillingService)
 ✔ Non positive amount is rejected before any database call with data set "zero"
 ✔ Non positive amount is rejected before any database call with data set "negative"
 ✔ Non positive amount is rejected before any database call with data set "rounds to zero (0.004)"
 ✔ Card last 4 keeps only the last four digits with data set "spaced PAN"
 ✔ Card last 4 keeps only the last four digits with data set "dashed test card"
 ✔ Card last 4 keeps only the last four digits with data set "already last 4"
 ✔ Card last 4 keeps only the last four digits with data set "fewer than 4 digits"
 ✔ Card last 4 keeps only the last four digits with data set "no digits"
 ✔ Card last 4 keeps only the last four digits with data set "empty"

Capstone Workflow (MedCare\Tests\Integration\CapstoneWorkflow)
 ✔ Sunrise report matches the seed data
 ✔ Reports never mix clinics
 ✔ Date range filter
 ✔ Date range is bound not interpolated
 ✔ Void and unassigned invoices on real data
 ✔ Csv export of real data
 ✔ Search pay and report workflow

Connection Factory (MedCare\Tests\Unit\ConnectionFactory)
 ✔ Default options follow coding standards
 ✔ Dsn always uses utf 8mb 4
 ✔ Missing port falls back to 3306
 ✔ Empty host is rejected
 ✔ Empty database is rejected

Env Loader (MedCare\Tests\Unit\EnvLoader)
 ✔ Parse line
 ✔ Load sets missing variables but never overrides existing ones
 ✔ Missing file loads nothing

Invoice Payment (MedCare\Tests\Integration\InvoicePayment)
 ✔ List invoices is tenant scoped and sorted by total due descending
 ✔ List invoices status filter uses bound parameter
 ✔ Partial payment keeps status partial
 ✔ Successful payment writes an audit row without card data
 ✔ Invalid amounts are rejected without writing anything with data set "zero"
 ✔ Invalid amounts are rejected without writing anything with data set "negative"
 ✔ Invalid amounts are rejected without writing anything with data set "not a number"
 ✔ Invalid amounts are rejected without writing anything with data set "one cent over the balance"
 ✔ Invalid amounts are rejected without writing anything with data set "far over the balance"
 ✔ Already paid invoice rejects further payments
 ✔ Paying the remaining balance marks invoice paid
 ✔ Other tenants invoice is not found
 ✔ Foreign key failure leaves no orphan payment
 ✔ Failure after payment insert rolls back the payment
 ✔ Card number never reaches the log file
 ✔ Count billable items keeps legacy null behaviour

Legacy Helpers (MedCare\Tests\Unit\LegacyHelpers)
 ✔ Calculate invoice total applies tax after insurance with data set "standard (no discount, no insurance)"
 ✔ Calculate invoice total applies tax after insurance with data set "seed INV-2026-0001: discount + insurance, tax after insurance"
 ✔ Calculate invoice total applies tax after insurance with data set "seed INV-2026-0002: insurance only"
 ✔ Calculate invoice total applies tax after insurance with data set "seed INV-2026-0003: discount, tax rounding"
 ✔ Calculate invoice total applies tax after insurance with data set "seed INV-2026-0004: insurance only"
 ✔ Calculate invoice total applies tax after insurance with data set "insurance exceeds the bill: total floored at 0"
 ✔ Calculate invoice total uses tax rate constant by default
 ✔ Calculate invoice total has no optional before required parameter
 ✔ Sanitize input trims and accepts null
 ✔ Validate email matches legacy eregi pattern
 ✔ Validate phone matches legacy ereg pattern
 ✔ Parse and format tags
 ✔ Note encryption round trips and detects tampering
 ✔ Redact log context removes pii and keeps only card last 4
 ✔ Csv safe cell neutralises formula prefixes
 ✔ Render report csv is rfc 4180
 ✔ Render report csv with no doctors has header only
 ✔ Mask card numbers only touches card like digit runs

Legacy Tenant Guard (MedCare\Tests\Unit\LegacyTenantGuard)
 ✔ Constructor sets tenant id on php 8
 ✔ Uses real constructor and typed property

Med101Acceptance (MedCare\Tests\Integration\Med101Acceptance)
 ✔ Keyword search never leaks another tenant
 ✔ Other tenant only sees its own chua
 ✔ Mrn exact match stays tenant scoped
 ✔ Pending filter returns only pending patients
 ✔ Empty and zero status return all tenant patients alphabetically with data set "empty string"
 ✔ Empty and zero status return all tenant patients alphabetically with data set "legacy bookmark 0"
 ✔ Sql injection payload is treated as data
 ✔ Built query uses placeholders and parenthesised or

Patient Search Service (MedCare\Tests\Unit\PatientSearchService)
 ✔ Empty and zero status mean all statuses with data set "empty string"
 ✔ Empty and zero status mean all statuses with data set "legacy bookmark ?status=0"
 ✔ Pending is passed through as a filter
 ✔ Keyword is trimmed and tenant is passed through
 ✔ Result shape and counts
 ✔ Counts match legacy controller loop with data set "all statuses"
 ✔ Counts match legacy controller loop with data set "active filter"
 ✔ Counts match legacy controller loop with data set "pending filter"
 ✔ Counts match legacy controller loop with data set "inactive filter"
 ✔ Counts match legacy controller loop with data set "keyword"
 ✔ Counts match legacy controller loop with data set "no match"
 ✔ Never returns another tenants patients
 ✔ Invalid tenant is rejected before querying with data set "zero (no tenant in session)"
 ✔ Invalid tenant is rejected before querying with data set "negative"
 ✔ Normalise status

Pdo Behaviour (MedCare\Tests\Integration\PdoBehaviour)
 ✔ Native prepares return integers for int columns
 ✔ Row count is zero when update changes nothing
 ✔ Connection uses utf 8mb 4
 ✔ Transactional tables are inno db

Pdo Patient Repository (MedCare\Tests\Integration\PdoPatientRepository)
 ✔ Keyword search is tenant scoped
 ✔ Status filter and null means all
 ✔ Sql injection payload is treated as data
 ✔ Built query uses placeholders and parenthesised or
 ✔ Find by id never crosses tenants
 ✔ Create for tenant inserts active patient with null dob
 ✔ Legacy model facade keeps its contract
 ✔ Service end to end with data set "Chua, legacy ?status=0"
 ✔ Service end to end with data set "pending only"
 ✔ Service end to end with data set "keyword with whitespace"

Revenue Report Service (MedCare\Tests\Unit\RevenueReportService)
 ✔ Seed like data produces the expected summary
 ✔ Void invoices are excluded from every total
 ✔ Invoices without a doctor are grouped as unassigned
 ✔ Doctors are sorted by billed descending without cent truncation
 ✔ Empty report
 ✔ Tenant and date range are passed to the repository
 ✔ Invalid tenant is rejected before querying
 ✔ Render csv is rfc 4180 with formula cells neutralised
 ✔ Render csv with no doctors has header only
 ✔ Render csv of a built report
 ✔ Legacy helpers delegate to the service

User Auth (MedCare\Tests\Integration\UserAuth)
 ✔ Valid credentials return the same keys as before
 ✔ Wrong password is rejected
 ✔ Unknown user and injection payload are rejected

OK (128 tests, 469 assertions)
exit=0
```
The three `[DB ERROR] …` lines are **expected**. They are PHP error log entries written by the legacy facades during tests that force a failure:
- `InvoicePaymentTest::testForeignKeyFailureLeavesNoOrphanPayment` (an invalid `recorded_by` triggers the `fk_pay_user` constraint);
- `InvoicePaymentTest::testFailureAfterPaymentInsertRollsBackThePayment` (a simulated UPDATE failure);
- `PdoPatientRepositoryTest::testLegacyModelFacadeKeepsItsContract` (a deliberate duplicate test MRN, `MRN-TEST-P7C`).

All three tests pass, and no line contains card data or PII. The `BillingServiceTest` rollback tests log nothing, because the service rethrows the exception to its caller instead of logging it.

### Post-run data check
The integration tests write payments, audit rows, appointments, patients and invoices, then delete, restore or roll them back. A snapshot of `invoices` 1–4 and the row counts of `payments`, `audit_logs`, `appointments`, `patients` and `invoices` was compared before and after the run:
```text
DB identical to seed snapshot
```

### PCI / PII log audit (`app/tmp/logs/app.log` after the run)
```text
lines: 50
raw PAN (13-19 contiguous digits or 4111 pattern): 0
national_id pattern S#######X: 0
card_input key: 0
sample (last line):
[2026-12-03 16:09:26] [INFO] Patient created {"patient_id":778,"payload":{"mrn":"MRN-TEST-P7C","first_name":"Facade","last_name":"Check","gender":"F","dob":"[REDACTED]"}}
```

### HTTP smoke test (PHP built-in server)
Observed on 2026-12-03 after the Phase 11 changes, logged in as `admin_sunrise` unless noted:

| Check | Result |
|---|---|
| `/patients?q=Chua` | `Showing 1 patients (Active: 1, Pending: 0)`, only MRN-1001 |
| `/billing` | INV-2026-0003, INV-2026-0001, INV-2026-0002 (Sunrise only, highest `total_due` first) |
| `/reports` | Billed $187.75, Collected $71.68, Outstanding $116.07; Dr. Kevin Lim: INV-2026-0003, 0002, 0001 |
| `/reports?from=2026-10-12&to=2026-10-12` | $98.37 / $0.00 / $98.37; INV-2026-0003 only |
| `/reports?from=2026-10-31&to=2026-10-01` | empty report, $0.00 (legacy behaviour kept; question 5 in §1) |
| `/reports?export=csv` | `200`, `text/csv; charset=UTF-8`, `attachment; filename="clinic_report.csv"`, CRLF line endings; row `"Dr. Kevin Lim",187.75,71.68,"INV-2026-0003; INV-2026-0002; INV-2026-0001"` |
| `/reports` as `admin_harbor` | $65.40 / $65.40 / $0.00; Dr. Priya Patel, INV-2026-0004 only |
| PHP error log and server console | empty; no `Warning`, `Deprecated` or `Fatal` lines |

Also observed earlier the same day, in the Phase 7 and Phase 8 runs (the test payment was cleaned up afterwards):

| Check | Result |
|---|---|
| `/patients?status=pending`, `?status=0`, `?q=%20Chua%20`, SQL-injection keyword | only MRN-1003; all 4 Sunrise patients A–Z; MRN-1001; 0 rows |
| `/billing` preview 100 / 10% / 20 | `Preview Total Due: $76.30 (Tax: $6.30)` |
| `/billing` payment −50, 999, Harborview invoice | `Payment amount must be greater than zero`; `Payment exceeds the remaining balance of $17.70`; `Invoice not found` |
| `/billing` card payment $5.00 | recorded, status `partial`; the `app.log` line has `"card_last4":"4242"` only |
| `/appointments` booking a Harborview patient | rejected (phase A verification run) |

---

## 6. Pull-request summary

**Title:** PHP 8.3 migration of MedCare CRM + fixes for MED-101, MED-102 (security), MED-103, MED-104 + MED-105 service extraction

**Purpose.** Run MedCare CRM on PHP 8.3 without changing business behaviour, except for the ticketed fixes listed below.

**What changed:**
- Runtime: PHP `^8.3`. `ext-mysql` and `ext-mcrypt` removed; `ext-pdo`, `pdo_mysql`, `openssl`, `intl` and `mbstring` added.
- Framework: CakePHP 2 PHP 8 fork. PHPUnit 11 and PHPStan 1.12 added.
- All SQL uses PDO prepared statements with a bound `:tenant_id`. `db_escape()` is gone.
- All 13 PHP 8.3 compatibility items (§2a) are fixed.
- Ticket fixes: MED-101, MED-102 cross-clinic check, MED-103 (transaction, validation, audit row, GST order, card redaction) and MED-104 (report on 8.3, RFC 4180 CSV, formula guard).
- MED-105 Strangler-Fig extraction: `PatientSearchService`, `BillingService` and `RevenueReportService`, with `PdoPatientRepository` and `PdoReportRepository`, in `src/`. `PatientsController`, `BillingController` and `ReportsController` delegate to them. The `Patient`/`Invoice` model methods and `render_report_csv()` stay as facades.
- Tests: 128 PHPUnit tests (63 unit, 65 integration), up from 0 in the legacy app.

**User-visible behaviour changes.** The full list is in `MIGRATION_NOTES.md` §2, items 1–10. The ones users will notice:
- New error messages:
  - "Payment amount must be greater than zero"
  - "Payment exceeds the remaining balance of $X"
  - "Failed to record payment" (previously "Failed to insert payment")
  - "Patient or doctor does not belong to this clinic"
- The `/billing` preview total changes when insurance is present.
- The CSV uses CRLF line endings and prefixes formula-like cells with `'`.
- Database error text is no longer shown in the browser. If the database fails, `/patients`, `/billing` and `/reports` show a short error message instead of a silently empty list.
- `/reports?export=csv` returns HTTP 503 with a short message when the database fails, instead of a header-only CSV that could be mistaken for "no revenue".
- Patient search ignores leading and trailing spaces in the keyword (question 13 in §1).

**Multi-tenant verification**
| Path | Check | Test |
|---|---|---|
| Patient search | Tenant 1 cannot see MRN-2001 by name or by MRN; tenant 2 sees only its own; find-by-id never crosses clinics | `Med101AcceptanceTest` (3 tests), `PdoPatientRepositoryTest` (2 tests), `PatientSearchServiceTest` |
| Invoices | List is tenant-scoped; another tenant's invoice returns "Invoice not found" for payment | `InvoicePaymentTest` (2 tests), `BillingServiceTest` (2 tests) |
| Appointments | Another clinic's patient or doctor is rejected and nothing is written | `AppointmentSchedulingTest` (3 tests) |
| Reports | SQL binds `:tenant_id` (`src/Repository/PdoReportRepository.php:23`); each clinic's report holds only its own invoices; an injection payload in the date range cannot escape the tenant condition | `CapstoneWorkflowTest::testReportsNeverMixClinics`, `testDateRangeIsBoundNotInterpolated`, `testSearchPayAndReportWorkflow`; smoke test as `admin_harbor` |
| Every SQL `OR` | Only one in the code, parenthesised (`src/Repository/PdoPatientRepository.php:40`) | grep + `testBuiltQueryUsesPlaceholdersAndParenthesisedOr` (both `Med101AcceptanceTest` and `PdoPatientRepositoryTest`) |
| Service guards | `PatientSearchService` and `RevenueReportService` reject a tenant id ≤ 0 before querying | `testInvalidTenantIsRejectedBeforeQuerying` (both unit tests) |

**PCI / PII log audit**
- `redact_log_context()` redacts `national_id`, email, phone, address, DOB, notes, passwords and policy numbers. Card fields are reduced to `card_last4`, and CVV fields are dropped.
- Database error logs contain placeholders only, never bound values.
- `BillingService` passes only `card_last4` to the logger (`src/Service/BillingService.php:181`) and never writes card data to the database.
- Observed: the migrated `app.log` has 0 PAN-like digit runs and 0 NRIC patterns (§5). `testCardNumberNeverReachesTheLogFile`, `testRealLoggerWritesOnlyCardLast4ToAppLog` and `testAppLogContainsNoRawCardNumbers` pass.
- The legacy `app.log`, which holds the card and national ID data, was deliberately **not** copied to `migrated/`.

**Known limitations**
1. The service extraction covers patient search, billing and reporting. Appointments (MED-102), login and inline patient-creation validation still live in CakePHP models, and the `Patient`/`Invoice` facades stay until their last callers move.
2. MED-102's summary bar is not built (open questions 7–9 in §1).
3. Production MD5 password hashes need a migration path before cut-over (R-12).
4. The CakePHP fork is unofficial (R-08). PHPStan covers `src/` only (R-15): the services are checked, `app/` is not.
5. Non-strict `sql_mode` and the static crypto key remain (R-11, R-14).
6. No PHP 5.6 side-by-side run (no Docker here). Parity rests on the code reading, the seed data and the production log.
7. Phase A is one commit (`9490dd3`), so its history does not show the compatibility fixes, ticket fixes and tests as separate steps. Phase B (Phases 7, 8, 11) is not committed yet; plan: one commit per phase.

**Reviewer checklist**
- [x] Phase A committed (`9490dd3`, one commit)
- [ ] Phase B committed as three commits (Phase 7 patients, Phase 8 billing, Phase 11 reports)
- [ ] No credentials in the repository (`database/trainees_credentials.csv`, `database/dbs.md` and the course guide currently contain live DB credentials)
- [ ] Every query on `patients`, `appointments`, `invoices`, `payments`, `audit_logs` binds `:tenant_id`
- [ ] No string concatenation of request values into SQL (`grep -rn "\$this->request" app/Model` should be empty)
- [ ] `BillingService::recordPayment()`: every rejection after `beginTransaction()` goes through the rollback in its `catch` block
- [ ] No `log_crm_event()` call bypasses redaction; no `error_log()` prints bound values
- [ ] Finance countersigns the GST rule and the void-invoice rule
- [ ] Product confirms the trimmed patient-search keyword (question 13)
- [ ] All 5 gates are re-run on the reviewer's machine with the same results as §5
- [ ] `.env` is not committed (`.gitignore` covers it); no credentials in any file

---

## 7. Deployment & rollback plan

### 7a. Prerequisites
| # | Item | Owner |
|---|---|---|
| 1 | PHP 8.3 image (`docker/Dockerfile.php83`) with `pdo_mysql`, `intl`, `mbstring`, `openssl`; `composer install --no-dev` from the committed `composer.lock` (fork pinned to `b024bc1f`) | DevOps |
| 2 | Target DB schema = `database/schema_php8_tables.sql`: `utf8mb4`, InnoDB `audit_logs`, `dob NULL`, `password_hash VARCHAR(255)`. Data conversion from legacy: `'0000-00-00'` DOB → `NULL`, `utf8` → `utf8mb4`, MyISAM → InnoDB. | DBA |
| 3 | **Password hashes (R-12, blocker):** ship a dual-hash login before cut-over (accept MD5 once, rehash with `password_hash()`), or force a password reset. **Not implemented yet.** | Eng / Security |
| 4 | Per-environment `.env` (non-root DB account), with `LEGACY_CRYPTO_KEY` moved to the secret store | DevOps / Security |
| 5 | Finance sign-off on GST and void rules; Compliance sign-off on CSV neutralisation | Finance / Compliance |

### 7b. Rollout
| Stage | Duration | Action | Exit criteria |
|---|---|---|---|
| 1. Staging | 2–3 days | Deploy; run the 5 gates; run integration tests against a seeded staging DB; walk the smoke checklist (`MIGRATION_NOTES.md` §4 step 7); audit the log for PAN and NRIC | All gates green; 0 warnings in `php_errors.log`; 0 PAN or NRIC hits |
| 2. Dual-run | 1 billing cycle (≤ 1 week) | PHP 8.3 pool runs read-only against a production replica; compare `/reports` totals and invoice totals against the PHP 5.6 pool | **0 cent drift** on every invoice and report total |
| 3. Canary | 48 h | Route Sunrise Family Clinic (`SUNRISE-01`) to the PHP 8.3 pool, for example by clinic hostname at the load balancer (assumption: the routing method is not decided yet) | Rollback triggers below not hit; clinic manager UAT sign-off |
| 4. General availability | 1 week ramp | 25% → 50% → 100% of clinics | Same triggers, per step |

### 7c. Monitoring & rollback triggers
| Signal | Trigger → action |
|---|---|
| Cross-tenant access (any report, or a test probe showing another clinic's row) | **Immediate rollback** |
| Invoice or payment drift vs dual-run baseline | > 0 cents → **rollback** and freeze billing |
| `[DB ERROR] recordPayment rolled back` rate | Sustained spike (deadlocks) → investigate; rollback if payments cannot be recorded |
| HTTP 5xx | > 1% for 5 min → rollback |
| `php_errors.log` | Any `Fatal`; `Warning`/`Deprecated` > 0 → fix forward or rollback |
| Login failures | Spike after cut-over (R-12) → rollback |
| PAN or NRIC pattern in `app.log` | Any hit → rollback + compliance incident |

### 7d. Rollback procedure
1. Point the load balancer back at the PHP 5.6 pool (`medcare_cake_php56`). The routes and session cookie names are unchanged, so users only need to sign in again.
2. **Data compatibility during the rollback window.** Keep the window short and make no destructive schema changes until it closes:
   - Payment, audit and appointment rows written by PHP 8.3 are plain rows that the legacy app can read.
   - `dob = NULL` is readable by the legacy app. The legacy app writes `'0000-00-00'` on insert, which is why `sql_mode` stays non-strict until the legacy pool is retired (R-11).
   - **bcrypt hashes cannot be verified by the legacy MD5 login.** Keep the MD5 value alongside the new hash until rollback is no longer possible (part of the R-12 work).
   - The legacy connection uses `SET NAMES utf8`, so 4-byte characters (emoji) entered on PHP 8.3 would be mangled by the legacy app.
3. **Training-environment caveat.** The two apps use **separate** databases (`medcare_legacy_XX` and `medcare_php8_XX`). Rolling back there means that anything written to `medcare_php8_XX` is not visible to the legacy app. A production cut-over must use one shared database, or a replication and back-fill plan.
4. Do not drop legacy columns, tables or the PHP 5.6 image until 30 days after GA with no rollback.

---

## Appendix A: Test inventory (guide name → actual file)

| Guide | Actual | Tests |
|---|---|---|
| `tests/BaselineInvoiceHelperTest.php` | `tests/Unit/LegacyHelpersTest.php` | 18 (6 invoice-math cases, CSV, redaction, crypto, validators) |
| `tests/PatientSearchRegressionTest.php`, `tests/Integration/Med101AcceptanceTest.php` | `tests/Integration/Med101AcceptanceTest.php` (through the `Patient` facade) | 8 |
| `tests/Unit/PatientSearchServiceTest.php` | same file, with the `tests/Unit/InMemoryPatientRepository.php` double | 15 |
| — (Phase 7 repository) | `tests/Integration/PdoPatientRepositoryTest.php` | 10 |
| `tests/Integration/BillingServiceTest.php` | same file | 13 |
| — (Phase 8 rules without a database) | `tests/Unit/BillingServiceTest.php` | 9 |
| — (Phase 8 PDO pitfalls) | `tests/Integration/PdoBehaviourTest.php` | 4 |
| — (MED-103 through the `Invoice` facade) | `tests/Integration/InvoicePaymentTest.php` | 16 |
| `tests/Unit/RevenueReportServiceTest.php` | same file | 11 |
| `tests/Integration/CapstoneWorkflowTest.php` | same file | 7 |
| — (MED-102) | `tests/Integration/AppointmentSchedulingTest.php` | 4 |
| — | `tests/Integration/UserAuthTest.php` | 3 |
| — | `tests/Unit/LegacyTenantGuardTest.php`, `ConnectionFactoryTest.php`, `EnvLoaderTest.php` | 2 + 5 + 3 |

Total: 18 + 8 + 15 + 10 + 13 + 9 + 4 + 16 + 11 + 7 + 4 + 3 + 10 = **128**, matching the PHPUnit output in §5.
