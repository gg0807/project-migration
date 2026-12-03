# MedCare CRM — Product Migration Roadmaps (Phase 12)

These roadmaps build on the risk register (`docs/01-product-inventory-and-risk-register.md` §7) and the verified results in `CAPSTONE_SUBMISSION.md` (§5: 59 tests passing, all gates green on 2026-12-03).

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
| Git history for `migrated/` | ⏳ | Not yet a repository |
| PSR-4 service and repository layer | ⏳ | `src/` holds infrastructure only |

---

## Roadmap 1 — Patient & Appointment Portal

**Scope:** `UsersController`, `PatientsController`, `AppointmentsController`, `User`, `Patient`, `Appointment`, `LegacyTenantGuard`, authentication.

### Validated pilot scope
| Component | Status | Notes |
|---|---|---|
| `LegacyTenantGuard` (`__construct(int)`, typed property) | ✅ | `LegacyTenantGuardTest` |
| Patient search: MED-101 leak + `pending`/`'0'` filter, PDO | ✅ | `Med101AcceptanceTest` (8) |
| `Patient::createPatientForTenant()`: PDO, empty DOB → `NULL`, redacted log | 🟡 | Migrated and lint/PHP 8.3-clean, but **not covered by an automated test or the smoke run** |
| `AppointmentsController`: PDO, MED-102 cross-clinic check | ✅ | `AppointmentSchedulingTest` (4) |
| Login: `password_verify` against bcrypt, session ID renewed | 🟡 | `UserAuthTest` (3). **Works only for bcrypt hashes: no MD5 → bcrypt transition yet.** |
| `PatientSearchService` / `PdoPatientRepository` (guide Phase 7) | ⏳ | Not extracted |
| MED-102 summary bar + follow-up filter | ⏳ | Blocked on product questions |

### Remaining waves
| Wave | Work | Depends on | Effort |
|---|---|---|---|
| 1A | **Dual-hash login**: if the stored hash is 32 hex chars, verify with MD5 once, then `password_hash()` and update; add a rate limit on failed logins; tests | DB workstream D2 (`VARCHAR(255)` column) | 2 ed |
| 1B | Tests for `createPatientForTenant()`: validation, `NULL` DOB, tenant ID forced from the session, log redaction | — | 1 ed |
| 1C | Extract `PatientRepositoryInterface`, `PdoPatientRepository` and `PatientSearchService` (search + active/pending counts) into `src/`; thin `PatientsController`; unit tests with an in-memory double; PHPStan now covers it | 1B | 3 ed |
| 1D | Answer MED-102 Q1/Q2/Q4 (fees for cancelled/no-show, doctor visibility, role check on `doctor_id`), then build the summary bar + `follow_up` filter in an `AppointmentService` | Product answers | 3 ed |
| 1E | Appointment input validation: date format, fee ≥ 0, `visit_type` in the allowed list | 1D | 1 ed |
| 1F | Retire the CakePHP shell for this product: thin front controller + PSR-4 controllers, or move to CakePHP 5 routes | 1C, 1D, Roadmap 2 wave 2C | 8–12 ed |

**Total remaining:** ~18–22 ed.

### UAT criteria (clinic managers, `SUNRISE-01` and `HARBOR-02`)
- 0 cross-tenant rows across search, MRN lookup and the appointment list, tested from **both** clinics.
- `status=pending`, `status=0` and an empty status behave as the ticket specifies; the patient directory is A–Z.
- Booking with another clinic's patient or doctor is refused; normal bookings succeed.
- Every existing user can sign in after cut-over (MD5 users are upgraded silently).

### Staged rollout
Canary `SUNRISE-01` for 48 h → `HARBOR-02` → all clinics in steps of 25%. Wave 1A must be live before the first production user signs in on PHP 8.3.

### Monitoring
- `php_errors.log`: 0 `Fatal`/`Warning`/`Deprecated`.
- HTTP 5xx rate < 1%.
- Login failure rate compared with the 7-day baseline, plus the count of MD5 hashes remaining (should trend to 0).
- Any `[DB ERROR]` on the patient or appointment SQL.

### Rollback
Route traffic back to the PHP 5.6 pool. Keep the schema backward compatible during the window: keep MD5 values until rollback is no longer possible, and allow both `NULL` and zero DOB. Do not drop legacy columns until 30 days after GA.

---

## Roadmap 2 — Billing, Payments & Revenue Reporting

**Scope:** `BillingController`, `ReportsController`, `Invoice`, `CrmHelper`, `LegacyHelpers` (`calculate_invoice_total`, CSV, logging).

### Validated pilot scope
| Component | Status | Notes |
|---|---|---|
| `Invoice::recordPayment()`: transaction, `FOR UPDATE`, ≤ 0 / overpayment rejection, audit row, cents arithmetic | ✅ | `InvoicePaymentTest` (16), including FK and simulated-failure rollback |
| `Invoice::listInvoices()`: PDO, tenant scope, `<=>` sort | ✅ | `InvoicePaymentTest` |
| `calculate_invoice_total()`: GST after insurance, floor 0 | ✅ code / ⏳ sign-off | `LegacyHelpersTest` (6 cases); **Finance countersignature pending** |
| PCI: no raw card data in `app.log` | ✅ | Log audit + `testCardNumberNeverReachesTheLogFile` |
| `ReportsController` on PHP 8.3 (MED-104), RFC 4180 CSV, formula guard | 🟡 | CSV unit tests ✅; the report aggregation itself is only smoke-tested (no automated test) |
| `CrmHelper::formatTags()` | ✅ | Via the fixed `format_tags_legacy()` |
| `BillingService` / `RevenueReportService` (guide Phases 8, 11) | ⏳ | Not extracted |
| End-to-end UAT of `BillingController` | ⏳ | Not done |

### Remaining waves
| Wave | Work | Depends on | Effort |
|---|---|---|---|
| 2A | Finance sign-off on the GST rule and the void-invoice rule; decide deadlock handling (auto-retry ×3 vs user resubmit) | — | 0.5 ed + meeting |
| 2B | Extract `MedCare\Service\BillingService` (injected `PDO`) from `Invoice::recordPayment()`/`listInvoices()`; the existing `InvoicePaymentTest` becomes its integration suite; add unit tests on the cents logic | 2A | 3 ed |
| 2C | Extract `RevenueReportService` + `PdoReportRepository` (`buildDoctorSummary()`, `renderCsv()`); add `RevenueReportServiceTest` (void excluded, Unassigned doctor, descending sort, cents-apart doctors) and `CapstoneWorkflowTest` | — | 3 ed |
| 2D | MED-104 open items: `from > to` and date-format validation, as Product decides | Product answers | 0.5 ed |
| 2E | Historical log clean-up: redact `card_input` and national IDs in archived PHP 5.6 `app.log` files; confirm with Compliance | Compliance | 1 ed |
| 2F | Move `LEGACY_CRYPTO_KEY` to the secret store; key rotation procedure | Ops | 1 ed |

**Total remaining:** ~9 ed plus sign-off time.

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
- CSV export latency p95.
- Log scan for PAN and NRIC patterns, alerting on any hit.

### Rollback
Switch back to the PHP 5.6 pool immediately if any invoice or payment drift exceeds 0, or on any PAN found in logs. Payments written on PHP 8.3 stay valid rows. Freeze billing during the switch.

---

## Linked Database Workstream

`medcare_legacy_XX` (MySQL 5.7 / `utf8` / MyISAM `audit_logs` / `'0000-00-00'` DOB / MD5) → `medcare_php8_XX` (MariaDB 12 / `utf8mb4` / InnoDB / `NULL` DOB / bcrypt-ready).

| Step | Change | Required by | Risk / note | Effort |
|---|---|---|---|---|
| D1 | `audit_logs` MyISAM → InnoDB | Roadmap 2 (the audit row in the payment transaction) | Table lock during `ALTER`; run off-peak | 0.5 ed |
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
| 1 | git history; 1A dual-hash; 1B tests | 2A sign-off; 2D | D7 decision; D2; D1 |
| 2–3 | 1C service extraction | 2B, 2C service extraction | D5; D3 |
| 4 | Staging + dual-run | Staging + dual-run (1 billing cycle) | D4 (maintenance window) |
| 5 | Canary `SUNRISE-01` | Canary `SUNRISE-01` (feature flag) | — |
| 6–7 | GA | GA; 2E log clean-up; 2F | — |
| 8+ | 1D/1E (after product answers); 1F shell retirement | — | D6 after the legacy pool is retired |
