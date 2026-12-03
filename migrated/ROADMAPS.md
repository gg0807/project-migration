# MedCare CRM — Product Migration Roadmaps (Phase 12)

These roadmaps build on the risk register (`docs/01-product-inventory-and-risk-register.md` §7) and the verified results in `CAPSTONE_SUBMISSION.md` (§5: 128 tests passing, all gates green on 2026-12-03, after the Phase 7, 8 and 11 service extraction).

**Legend:**
- ✅ done and verified by tests or a smoke run
- 🟡 done in part
- ⏳ not started

Effort figures are **estimates** in engineer-days (ed) for one engineer who knows the codebase. They include tests and review, but not UAT calendar time.

## What the pilot validated (shared by both products)

| Item | Status | Evidence |
|---|---|---|
| PHP 8.3 runtime, CakePHP 2 PHP 8 fork, PDO wrapper with bound parameters | ✅ | Gates in `CAPSTONE_SUBMISSION.md` §5 |
| `.env` loading, `ConnectionFactory` (`utf8mb4`, exceptions, native prepares) | ✅ | `ConnectionFactoryTest`, `EnvLoaderTest` |
| Log redaction (PII → `[REDACTED]`, card → `card_last4`) | ✅ | `LegacyHelpersTest`, migrated `app.log` audit |
| PDO behaviour on the target DB (native int types, `rowCount()` on no-op updates, `utf8mb4`, InnoDB on all transactional tables) | ✅ | `PdoBehaviourTest` (4) |
| PSR-4 service and repository layer (`strict_types`, injected PDO, no CakePHP or superglobals) | ✅ | `PatientSearchService`, `BillingService`, `RevenueReportService`, `PdoPatientRepository`, `PdoReportRepository`; PHPStan level 6 clean on `src/` |
| Legacy facades (`Patient`, `Invoice`, `render_report_csv()`) delegating to the services | ✅ | The pre-extraction suites (`Med101AcceptanceTest`, `InvoicePaymentTest`, `LegacyHelpersTest`) pass unchanged through them |
| Git history for `migrated/` | 🟡 | Phase A committed as one commit (`9490dd3`); the Phase 7, 8 and 11 extraction is **not committed yet** (planned: one commit per phase) |

---

## Roadmap 1 — Patient & Appointment Portal

**Scope:** `UsersController`, `PatientsController`, `AppointmentsController`, `User`, `Patient`, `Appointment`, `LegacyTenantGuard`, authentication.

### Validated pilot scope
| Component | Status | Notes |
|---|---|---|
| `LegacyTenantGuard` (`__construct(int)`, typed property) | ✅ | `LegacyTenantGuardTest` |
| Patient search: MED-101 leak + `pending`/`'0'` filter, PDO | ✅ | `Med101AcceptanceTest` (8), `PdoPatientRepositoryTest` (10) |
| `PatientSearchService` / `PdoPatientRepository` (guide Phase 7): thin `PatientsController`, tenant id ≤ 0 rejected, counts moved out of the controller | ✅ | `PatientSearchServiceTest` (15, in-memory double), `PdoPatientRepositoryTest`, smoke test |
| Patient-search keyword trimmed (guide Phase 7) | ✅ code / ⏳ sign-off | **Product to confirm** (`CAPSTONE_SUBMISSION.md` §1 question 13) |
| `Patient::createPatientForTenant()`: PDO via `PdoPatientRepository::createForTenant()`, empty DOB → `NULL`, redacted log | 🟡 | `PdoPatientRepositoryTest::testLegacyModelFacadeKeepsItsContract` covers invalid email, `NULL` DOB, cross-clinic lookup and duplicate MRN. **Not covered:** phone validation, the controller forcing the session tenant, a log-redaction assertion. Validation still lives in the model. |
| `AppointmentsController`: PDO, MED-102 cross-clinic check | ✅ | `AppointmentSchedulingTest` (4) |
| Login: `password_verify` against bcrypt, session ID renewed | 🟡 | `UserAuthTest` (3). **Works only for bcrypt hashes: no MD5 → bcrypt transition yet.** |
| MED-102 summary bar + follow-up filter | ⏳ | Blocked on product questions |

### Remaining waves
| Wave | Work | Depends on | Effort |
|---|---|---|---|
| 1A | **Dual-hash login**: if the stored hash is 32 hex chars, verify with MD5 once, then `password_hash()` and update; add a rate limit on failed logins; tests | DB workstream D2 (`VARCHAR(255)` column) | 2 ed |
| 1B | Remaining tests for `createPatientForTenant()`: phone validation, tenant id forced from the session (controller level), log-redaction assertion | — | 0.5 ed |
| 1C | Move inline patient creation (validation, `NULL` DOB, redacted log) into a `src/` service on top of `PdoPatientRepository::createForTenant()`; retire the `Patient` model facade | 1B | 2 ed |
| 1D | Answer MED-102 Q1/Q2/Q4 (fees for cancelled/no-show, doctor visibility, role check on `doctor_id`), then build the summary bar + `follow_up` filter in an `AppointmentService` | Product answers | 3 ed |
| 1E | Appointment input validation: date format, fee ≥ 0, `visit_type` in the allowed list | 1D | 1 ed |
| 1F | Retire the CakePHP shell for this product: thin front controller + PSR-4 controllers, or move to CakePHP 5 routes | 1C, 1D, Roadmap 2 wave 2G | 8–12 ed |

Done in the pilot (formerly wave 1C): `PatientRepositoryInterface`, `PdoPatientRepository` and `PatientSearchService` extracted into `src/`, with a thin `PatientsController` and unit tests on an in-memory double.

**Total remaining:** ~17–21 ed.

### UAT criteria (clinic managers, `SUNRISE-01` and `HARBOR-02`)
- 0 cross-tenant rows across search, MRN lookup and the appointment list, tested from **both** clinics.
- `status=pending`, `status=0` and an empty status behave as the ticket specifies; the patient directory is A–Z; a keyword with surrounding spaces behaves as Product confirmed (question 13).
- Booking with another clinic's patient or doctor is refused; normal bookings succeed.
- Every existing user can sign in after cut-over (MD5 users are upgraded silently).

### Staged rollout
Canary `SUNRISE-01` for 48 h → `HARBOR-02` → all clinics in steps of 25%. Wave 1A must be live before the first production user signs in on PHP 8.3.

### Monitoring
- `php_errors.log`: 0 `Fatal`/`Warning`/`Deprecated`.
- HTTP 5xx rate < 1%.
- Login failure rate compared with the 7-day baseline, plus the count of MD5 hashes remaining (should trend to 0).
- Any `[DB ERROR]` on the patient or appointment SQL, including `Patient search failed` (users then see "patient search is temporarily unavailable").

### Rollback
Route traffic back to the PHP 5.6 pool. Keep the schema backward compatible during the window: keep MD5 values until rollback is no longer possible, and allow both `NULL` and zero DOB. Do not drop legacy columns until 30 days after GA.

---

## Roadmap 2 — Billing, Payments & Revenue Reporting

**Scope:** `BillingController`, `ReportsController`, `Invoice`, `CrmHelper`, `LegacyHelpers` (`calculate_invoice_total`, CSV, logging).

### Validated pilot scope
| Component | Status | Notes |
|---|---|---|
| `BillingService::recordPayment()` (guide Phase 8): transaction, `FOR UPDATE`, ≤ 0 / overpayment rejection, audit row, cents arithmetic; `BillingController` delegates to it | ✅ | `BillingServiceTest` (13 integration incl. FK rollback, 9 unit); `InvoicePaymentTest` (16) through the `Invoice` facade, incl. simulated-failure rollback |
| `BillingService::listInvoices()`: PDO, tenant scope, `<=>` sort | ✅ | `BillingServiceTest`, `InvoicePaymentTest` |
| Void invoices can still take payments | ✅ as decided / ⏳ sign-off | Product-owner decision (ticket rules only); the guide suggests rejecting them. **Finance to confirm** (wave 2A) |
| `calculate_invoice_total()`: GST after insurance, floor 0 | ✅ code / ⏳ sign-off | `LegacyHelpersTest` (6 cases); **Finance countersignature pending** |
| PCI: no raw card data in `app.log`; `BillingService` passes only `card_last4` to the logger | ✅ | Log audit, `testCardNumberNeverReachesTheLogFile`, `testRealLoggerWritesOnlyCardLast4ToAppLog`, `testAppLogContainsNoRawCardNumbers` |
| `RevenueReportService` + `PdoReportRepository` (guide Phase 11, MED-104/105): void excluded, Unassigned doctor, `<=>` sort, RFC 4180 CSV with formula guard; thin `ReportsController` | ✅ | `RevenueReportServiceTest` (11), `CapstoneWorkflowTest` (7, incl. search → pay → report), `LegacyHelpersTest` CSV cases, smoke test |
| CSV export when the DB fails | ✅ | Returns HTTP 503 with a short message instead of a header-only CSV |
| `CrmHelper::formatTags()` | ✅ | Via the fixed `format_tags_legacy()` |
| End-to-end UAT of `BillingController` | 🟡 | Smoke-tested (preview, rejections, card payment); Finance UAT not done |

### Remaining waves
| Wave | Work | Depends on | Effort |
|---|---|---|---|
| 2A | Finance sign-off on the GST rule and the void-invoice rule; decide deadlock handling (auto-retry ×3 vs user resubmit). If auto-retry is chosen, add it to `BillingService::recordPayment()` with a test (+1 ed) | — | 0.5 ed + meeting |
| 2D | MED-104 open items: `from > to` and date-format validation in `RevenueReportService`, as Product decides | Product answers | 0.5 ed |
| 2E | Historical log clean-up: redact `card_input` and national IDs in archived PHP 5.6 `app.log` files; confirm with Compliance | Compliance | 1 ed |
| 2F | Move `LEGACY_CRYPTO_KEY` to the secret store; key rotation procedure | Ops | 1 ed |
| 2G | Retire the legacy facades: `Invoice::listInvoices()`/`recordPayment()` (now called only by `InvoicePaymentTest`) and `render_report_csv()`/`csv_safe_cell()`; fold any assertion not already in `BillingServiceTest`/`RevenueReportServiceTest` into them | 2A | 0.5 ed |

Done in the pilot (formerly waves 2B and 2C): `BillingService` and `RevenueReportService` + `PdoReportRepository` extracted into `src/`, with `BillingServiceTest`, `RevenueReportServiceTest` and `CapstoneWorkflowTest`.

**Total remaining:** ~3.5 ed plus sign-off time (+1 ed if Finance chooses automatic deadlock retry).

### UAT criteria (Finance & Compliance)
- **Cent-for-cent parity:** every invoice total and the `/reports` totals equal the PHP 5.6 pool's in the dual run, except the documented GST change, which applies to the preview only.
- Rejected payments (≤ 0, over balance, paid invoice) write nothing. Each accepted payment writes exactly 1 payment row + 1 audit row.
- 0 raw card numbers and 0 national IDs in `app.log` after a full UAT cycle.
- The CSV opens cleanly in Excel and Google Sheets, with no formula execution.

### Staged rollout
Dual-run the reports against a production replica for one billing cycle (0 drift) → canary `SUNRISE-01` behind a feature flag on the payment form → all clinics.

### Monitoring
- Count of `[DB ERROR] recordPayment rolled back` (deadlocks and constraint failures).
- Payments-without-audit-row check: a nightly query should return 0.
- Invoices where `amount_paid > total_due` should be 0.
- CSV export latency p95, and any HTTP 503 on `/reports?export=csv` (`[DB ERROR] Revenue report failed`).
- Log scan for PAN and NRIC patterns, alerting on any hit.

### Rollback
Switch back to the PHP 5.6 pool immediately if any invoice or payment drift exceeds 0, or on any PAN found in logs. Payments written on PHP 8.3 stay valid rows. Freeze billing during the switch.

---

## Linked Database Workstream

`medcare_legacy_XX` (MySQL 5.7 / `utf8` / MyISAM `audit_logs` / `'0000-00-00'` DOB / MD5) → `medcare_php8_XX` (MariaDB 12 / `utf8mb4` / InnoDB / `NULL` DOB / bcrypt-ready).

| Step | Change | Required by | Risk / note | Effort |
|---|---|---|---|---|
| D1 | `audit_logs` MyISAM → InnoDB | Roadmap 2 (the audit row in the payment transaction) | Table lock during `ALTER`; run off-peak. Already InnoDB in `medcare_php8_XX` (`PdoBehaviourTest`); still needed on the production legacy DB | 0.5 ed |
| D2 | `users.password_hash` `VARCHAR(64)` → `VARCHAR(255)` | Roadmap 1, wave 1A | Additive; safe for rollback | 0.25 ed |
| D3 | `patients.dob`: `'0000-00-00'` → `NULL`, column `DEFAULT NULL` | Roadmap 1 | The legacy app still inserts zero dates → keep non-strict mode until the legacy pool is retired | 0.5 ed |
| D4 | `utf8` → `utf8mb4` (all tables, connection) | Both | Index length limits on `VARCHAR(255)` keys must be checked; full backup first | 1 ed |
| D5 | `payments.fk_pay_user` and the other FKs enforced and verified | Roadmap 2 | Clean orphan rows first | 0.5 ed |
| D6 | Strict `sql_mode` (`STRICT_TRANS_TABLES`, `NO_ZERO_DATE`) | After the legacy pool is retired | Turns silent truncation into errors; run the full test suite first | 0.5 ed + soak |
| D7 | **Cut-over model decision**: one shared DB migrated in place, or a new DB with replication and back-fill | Both rollouts | Today's training setup uses two separate DBs, so rollback would lose writes made in the other DB | decision |

**Order:** D7 (decision) → D2 → D1 → D5 → D3 → D4 → app canaries → retire legacy pool → D6.

---

## Combined timeline (indicative)

| Weeks | Product 1 | Product 2 | Database |
|---|---|---|---|
| 0 (done) | Phase 7 extraction (`PatientSearchService`) | Phase 8, 11 extraction (`BillingService`, `RevenueReportService`) | — |
| 1 | Remove credentials from the repository; commit the extraction (one commit per phase); 1A dual-hash; 1B tests | 2A sign-off; 2D | D7 decision; D2; D1 |
| 2–3 | 1C patient-creation service | 2G facade retirement; deadlock retry if chosen in 2A | D5; D3 |
| 4 | Staging + dual-run | Staging + dual-run (1 billing cycle) | D4 (maintenance window) |
| 5 | Canary `SUNRISE-01` | Canary `SUNRISE-01` (feature flag) | — |
| 6–7 | GA | GA; 2E log clean-up; 2F | — |
| 8+ | 1D/1E (after product answers); 1F shell retirement | — | D6 after the legacy pool is retired |
