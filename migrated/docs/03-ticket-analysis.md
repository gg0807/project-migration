# Phase 3 / 9 — 8-Part Ticket Analyses (MED-101 … MED-105)

**Method.** Each ticket follows the same 8 parts: (1) Summary, (2) Evidence, (3) Missing information, (4) Root cause, split into *Verified* and *Hypothesis*, (5) Solution options, (6) Impact, (7) Test plan, (8) Recommendation. An **Outcome** line then records what was actually done in `migrated/`.

**Conventions:**
- `legacy:` = `../claude-php-migration-capstone/`; any other path is in `migrated/`.
- Only sanitised tickets, code and redacted logs were used. No card numbers, national IDs or `.env` values appear here.
- **Product-owner decisions** recorded below were taken by the project owner during the migration session (2026-12-03). Each one names the stakeholder who should countersign it before release.

---

## MED-101 — Patient search leaks other clinics' patients & ignores "pending"

**1. Summary.** At Sunrise (`tenant_id = 1`), searching "Chua" returns Harborview's `MRN-2001`, and `status=pending` returns every status. Severity: **High**, a confidentiality breach of patient PII.

**2. Evidence**
- `legacy:app/Model/Patient.php:36`: `AND first_name LIKE … OR last_name LIKE … OR mrn = …` without parentheses.
- `legacy:app/Model/Patient.php:42`: `if ($status != '' && $status != 0)`.
- `legacy:app/tmp/logs/app.log:4`: *"Search query returned 2 rows for tenant_id=1 keyword="Chua" (expected 1; tenant_id=2 row leaked)"*.
- Seed data (Observed, `medcare_php8_15`): tenant 1 has MRN-1001 Chua *active*, 1002 *active*, 1003 Koh *pending* and 1004 *inactive*; tenant 2 has MRN-2001 Chua *active* and 2002 *pending*.
- Same path, PHP 8 blockers: `legacy:app/Lib/LegacyTenantGuard.php:13`, `legacy:app/Model/Patient.php:49,57`, `legacy:app/Controller/PatientsController.php:33-34`.

**3. Missing information**
- Is the leak confined to search, or do other screens build `WHERE tenant_id = … OR …` too? (Answered by a grep of `app/Model`, `app/Controller` and `app/Lib`: the only SQL `OR` in the migrated code is the parenthesised group at `app/Model/Patient.php:46`.)
- Has the leaked data been accessed in production? Logs from before 2026-10-14 are needed for a privacy incident assessment. **Not an engineering decision.**
- Should LIKE wildcards (`%`, `_`) typed by users be escaped? The legacy code did not escape them, and neither does the migrated code.

**4. Root cause**
| Verified | Hypothesis |
|---|---|
| SQL operator precedence: `AND` binds tighter than `OR`, so the `last_name` and `mrn` branches are not tenant-scoped. | — |
| PHP 5.6 casts `'pending'` to `0` in `'pending' != 0`, so the filter is skipped. PHP 8.0 compares as strings, so the result flips. | Bookmarks containing `status=0` exist in the field. The ticket says so; no usage data was seen. |
| On PHP 8 the PHP 4 constructor is ignored, so the guard returns tenant `0`. Not the cause of MED-101, but it would mask the fix with *0 rows* once on PHP 8. | — |

**5. Options**
- **A. Minimal**: parenthesise the `OR` group and use a strict status check; keep `db_escape()`.
- **B. PHP 8.3 compatible**: A, plus bound PDO parameters, `__construct` guard, a declared property and `foreach`.
- **C. Strangler-Fig**: B, plus extracting `PatientSearchService` and `PdoPatientRepository` into `src/` (guide Phase 7).

**6. Impact.** One model method changes. Output shape (keys, `full_name`, sort order) is unchanged. The only visible changes are the two fixes. Risk is low; the regression surface is the patient list and the dashboard counts.

**7. Test plan.**
- "Chua" as tenant 1 returns `[MRN-1001]`; as tenant 2 it returns `[MRN-2001]`.
- MRN exact match stays tenant-scoped.
- `pending` returns `[MRN-1003]`.
- `''` and `'0'` return all 4 Sunrise patients in alphabetical order.
- SQLi payloads `' OR '1'='1` in the keyword and the status return 0 rows and no SQL error.
- The built SQL contains placeholders and the parenthesised group.

**8. Recommendation.** Option **B** now, with **C** scheduled in ROADMAPS (Product A, wave 2).

**Outcome.** Option B was implemented (`app/Model/Patient.php:40-60`, `app/Lib/LegacyTenantGuard.php:12`). `tests/Integration/Med101AcceptanceTest.php` has 8 tests, all passing (`CAPSTONE_SUBMISSION.md` §5). Option C has not been done.

---

## MED-102 — Follow-up appointment summary & cross-tenant validation

**1. Summary.** This is two things in one ticket:
- **(a)** A change request: a summary bar showing scheduled count, projected fees and a `follow_up` filter.
- **(b)** A security bug found in QA: `POST /appointments` (`action=schedule`) accepts a `patient_id` and `doctor_id` from any clinic.

**2. Evidence**
- `legacy:app/Controller/AppointmentsController.php:19-30`: the INSERT uses posted IDs as-is. The developer's own note is at `:27`.
- `legacy:app/Controller/AppointmentsController.php:19`: `$this->request->data['action']` is read without `isset`.
- `legacy:app/Controller/AppointmentsController.php:22-24,30`: values are concatenated into SQL.
- The list query *is* tenant-scoped (`legacy:app/Controller/AppointmentsController.php:44`). Only the write path is exposed.

**3. Missing information**
- Q1 (ticket): should `cancelled` and `no_show` be excluded from projected fees?
- Q2 (ticket): may doctors see all clinic appointments, or only their own?
- Q3 (ticket): PDO directly, or `LegacyDb` first? Resolved by the migration: `LegacyDb` is now a PDO wrapper, so both answers coincide.
- **Q4 (new):** must `doctor_id` reference a user with `role = 'doctor'`? Today any user of the same clinic passes, including a receptionist.
- **Q5 (new):** should `appointment_date` be validated? Under the non-strict `sql_mode`, an empty date is stored as a zero date (Hypothesis; not tested).

**4. Root cause**
| Verified | Hypothesis |
|---|---|
| No ownership check on foreign IDs posted from the form. Tenant scoping was applied to reads only. | Exploitability needs only a logged-in user of *any* clinic. This is plausible, because the IDs are sequential integers, but it was not penetration-tested. |

**5. Options**
- **A.** Check ownership inline in the controller.
- **B.** Move scheduling into `Appointment::scheduleForTenant()`, which checks that both IDs belong to the tenant before a bound INSERT.
- **C.** B, plus an `AppointmentService` and the summary bar, once Q1, Q2 and Q4 are answered.

**6. Impact.**
- (b) affects only invalid requests, which are now rejected with *"Patient or doctor does not belong to this clinic"*. Valid bookings are unchanged.
- (a) is new UI and needs Q1 and Q2 answered first.

**7. Test plan.**
- Tenant 1 posting Harborview patient 5 → error, 0 rows.
- Tenant 1 posting Harborview doctor 5 → error, 0 rows.
- Missing IDs → error.
- Own patient 1 and doctor 2 → row created with `status = 'scheduled'`, and the given visit type and fee.

**8. Recommendation.** Ship **B** now because it is a security fix, and keep the summary bar blocked on Q1, Q2 and Q4.

**Outcome.**
- Implemented: B (`app/Model/Appointment.php:21-56`, `app/Controller/AppointmentsController.php:27`). `tests/Integration/AppointmentSchedulingTest.php` has 4 tests, all passing.
- Not implemented: the summary bar, by product-owner decision ("bugs only").
- Q4 and Q5 are open.

---

## MED-103 — Orphaned payment, unvalidated amounts, GST order, card data in logs

**1. Summary.** There are four defects in billing:
- (i) A deadlock left a payment row without the matching invoice update.
- (ii) Negative payments and overpayments are accepted.
- (iii) GST is computed before insurance is deducted, and the total can go negative.
- (iv) The raw card input is written to `app.log` (PCI DSS).

Severity: **High**, covering financial integrity and compliance.

**2. Evidence**
- (i) `legacy:app/Model/Invoice.php:67-82`: separate `INSERT payments` and `UPDATE invoices`, with no transaction and an unchecked UPDATE result. `legacy:app/tmp/logs/app.log:5` shows the deadlock on `UPDATE invoices SET amount_paid = 32.7 … WHERE id = 2`, which implies a 17.70 payment on INV-2026-0002. Also, `audit_logs` is MyISAM on the legacy schema (`legacy:database/schema_legacy_tables.sql:146`).
- (ii) `legacy:app/Model/Invoice.php:54,76-77`: `(float)$amount` is never range-checked.
- (iii) `legacy:app/Lib/LegacyHelpers.php:57-58`: tax is applied to `after_discount`, then insurance is subtracted. The stored seed invoices only reconcile with *tax after insurance*:

  | Invoice | Subtotal / disc % / insurance | Legacy formula total | **Stored `total_due`** | Tax-after-insurance total |
  |---|---|---|---|---|
  | INV-2026-0001 | 80.00 / 10 / 20.00 | 58.48 | **56.68** | 56.68 |
  | INV-2026-0002 | 60.00 / 0 / 30.00 | 35.40 | **32.70** | 32.70 |
  | INV-2026-0003 | 95.00 / 5 / 0.00 | 98.37 | **98.37** | 98.37 |
  | INV-2026-0004 | 110.00 / 0 / 50.00 | 69.90 | **65.40** | 65.40 |

  Stored values were Observed in `medcare_php8_15`. The legacy formula column was computed by hand from `legacy:app/Lib/LegacyHelpers.php:55-58`.
- (iv) `legacy:app/Model/Invoice.php:85-90` and `legacy:app/Lib/LegacyHelpers.php:86-90`. `legacy:app/tmp/logs/app.log:1` contains a `card_input` value.

**3. Missing information**
- GST order needs Finance confirmation; the ticket itself demands it. The seed data is strong evidence but not sign-off.
- **Void invoices:** may they receive payments? The ticket is silent. The course guide suggests rejecting them.
- Refunds and negative adjustments: are they a separate workflow? If so, rejecting `≤ 0` is safe.
- Deadlock retry: should the app retry automatically, or show an error and let the user resubmit?
- Should the previously logged card data be purged from historical logs? This is a compliance task outside the code.

**4. Root cause**
| Verified | Hypothesis |
|---|---|
| No transaction, and the result of the UPDATE is ignored → orphaned payment on any UPDATE failure. | The production deadlock was caused by two concurrent payments on the same invoice. The log shows one deadlock; the concurrent writer was not identified. |
| Float arithmetic plus no validation → negative payments and overpayments. | — |
| The tax formula does not match the stored invoices (table above). | The stored invoices were produced by a different, correct component. Unknown. |
| `log_crm_event()` writes context verbatim. | — |

**5. Options**
- **A. In place**: harden `Invoice::recordPayment()` with a PDO transaction, `SELECT … FOR UPDATE`, validation in integer cents, an audit row in the same transaction, and a redacting logger. Change the GST order only after the decision.
- **B. Strangler-Fig**: as A, but in a new `MedCare\Service\BillingService` (guide Phase 8), with the controller delegating to it.

**6. Impact**
- Payments now fail closed: any error leaves no rows.
- New user-visible errors: *"Payment amount must be greater than zero"*, *"Payment exceeds the remaining balance of $X"*, *"Failed to record payment"*.
- The `/billing` **preview** total changes when insurance is present. Stored invoices are not recalculated.
- Every payment adds an audit row.
- Card data leaves the log, except `card_last4`.

**7. Test plan.**
- Partial payment keeps the status `partial`.
- Paying exactly the remaining 17.70 sets the status to `paid` and fills `paid_at`.
- These inputs are rejected with 0 payment rows, 0 audit rows and the invoice unchanged: 0, −50, `abc`, 17.71 (one cent over), 999, and any payment on a paid invoice.
- Another tenant's invoice returns "not found".
- An FK failure (bad `recorded_by`) rolls back.
- A simulated failure *after* the payment INSERT rolls back the payment.
- The audit row carries no card digits, and the log carries `card_last4` only.
- Invoice math reproduces all 4 seed invoices, and the total is floored at 0.

**8. Recommendation.** Option **A** now. Use B as the next structural step.

**Outcome**
- Implemented: Option A (`app/Model/Invoice.php:51-167`, `app/Lib/LegacyHelpers.php:71-90,183-230`, `app/Controller/BillingController.php:32`).
- Product-owner decisions:
  - **GST after insurance, floored at 0.** Finance should countersign.
  - **Void invoices follow the ticket rules only**: they are not rejected for being void.
- Tests: `InvoicePaymentTest` has 16 cases (12 test methods, one of which runs 5 data sets) and `LegacyHelpersTest` covers the 6 invoice-math cases, all passing.
- Deviations from the course guide:
  - The guide says to leave the tax order unchanged; it was changed by decision.
  - The guide says to reject void invoices; they are not rejected.
  - The guide says `BillingService`; the logic stayed in the model.

---

## MED-104 — Revenue report fails on PHP 8.3, CSV export crashes

The full 8-section **Evidence-Based Technical Recommendation** for this ticket is the worked example in [`docs/ai-ticket-workflow.md` §4](ai-ticket-workflow.md#4-worked-example--med-104). Summary:

| Part | Content |
|---|---|
| Evidence | `legacy:app/tmp/logs/php_errors.log:4-6` (fatal errors for `mysql_connect`, `each`, `create_function`). `legacy:app/Controller/ReportsController.php:30-31` (undefined keys), `:47` (`mysql_*`), `:55` (`each`), `:59` (`continue` in `switch`), `:79` (`create_function`, int-truncating comparator), `:87-91` (hand-built CSV, `\n` line endings, unescaped quotes, reversed `implode`). Also `legacy:app/View/Helper/CrmHelper.php:9-11` → `legacy:app/Lib/LegacyHelpers.php:45`. |
| Missing info | CSV formula injection (decided: neutralise); `from > to` (**open**); only one bound given (legacy behaviour kept: no filter); date format validation (**open**). |
| Recommendation | Option A, the procedural compatibility fix, now. Option B (`RevenueReportService`) is deferred to the MED-105 extraction wave. |
| Outcome | Done: `app/Controller/ReportsController.php:28-88`, `render_report_csv()` + `csv_safe_cell()` (`app/Lib/LegacyHelpers.php:92-125`). CSV tests in `LegacyHelpersTest`; the smoke test confirmed CRLF line endings and no warnings. |

---

## MED-105 — Capstone: modernise patient search & billing/revenue reporting

**1. Summary.** This is an umbrella ticket: MED-101, MED-103 and MED-104 fixes, PDO everywhere, Strangler-Fig PSR-4 extraction, all PHP 8.3 blockers, and no PII or card data in logs. It also lists the 7 deliverables.

**2. Evidence.** The union of the four analyses above, plus the risk register (`docs/01-product-inventory-and-risk-register.md` §7).

**3. Missing information**
- Is extraction (requirement 3) a release gate, or a follow-up?
- Which DB cut-over strategy (one shared DB, or a new `medcare_php8` DB)? This decides the rollback plan.
- How will production MD5 hashes be migrated (risk R-12)?

**4. Root cause.** Not a single defect: years of PHP 5-era code (`mysql_*`, string SQL, fat controllers) and no automated tests.

**5. Options**
- **A.** Compatibility and security fixes inside the CakePHP 2 shell (on the PHP 8 fork).
- **B.** A, plus PSR-4 services and repositories under `src/` (Strangler-Fig).
- **C.** A big-bang rewrite to CakePHP 5. Rejected: high risk, no test baseline, and it blocks the urgent security fixes behind a long rewrite.

**6. Impact.** All 8 routes and 7 tables are touched. Behaviour changes are limited to the documented list (`MIGRATION_NOTES.md` §2, items 1–10).

**7. Test plan.** Unit tests (no DB) plus integration tests against `medcare_php8_XX` seed data; every test restores what it changes. Gates: `composer validate --strict`, `php -l`, PHPStan, PHPUnit, `composer audit`.

**8. Recommendation.** Deliver A completely and verified first, then B in waves per product (ROADMAPS).

**Outcome by requirement**
| # | Requirement | Status |
|---|---|---|
| 1 | MED-101 fixes | ✅ Done and tested |
| 2 | PDO, transactions, tenant scoping everywhere | ✅ Done and tested |
| 3 | PSR-4 service extraction | ❌ **Not done.** Product-owner decision: bugs-only scope. `src/` has infrastructure only (`ConnectionFactory`, `EnvLoader`). |
| 4 | All listed PHP 8.3 incompatibilities | ✅ Done (13/13; see `CAPSTONE_SUBMISSION.md` §2) |
| 5 | No PII or card data in `app.log` | ✅ Done; log audited (0 PAN-like digit runs, 0 NRIC patterns) |
