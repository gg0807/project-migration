# AI Ticket Workflow (Phase 9) — MedCare CRM

This is the team's standard way to take a ticket through Claude: **Triage → Analysis → Implementation → Verification & PR**. Each stage limits what Claude is given and ends at a human decision gate. The rules in `CLAUDE.md` apply at every stage.

## 1. Stage context matrix

| Stage | Give Claude | Never give Claude | Claude produces | Human gate (owner) |
|---|---|---|---|---|
| **1. Triage** | Sanitised ticket (`tickets/*.md`), `docs/architecture.md`, **redacted** log lines | Raw PII, card PAN or CVV, national IDs, DOBs, clinical notes, `.env` values, production DB dumps | Restated problem, severity proposal, affected workflow | Severity and priority sign-off (Product / Eng lead) |
| **2. Analysis** | The above, plus `CLAUDE.md`, the touched controllers, models and helpers, and the relevant schema tables | Unrelated modules; a whole-repo dump | The 8-part analysis (template §3a), with Verified separated from Hypothesis, and clarification questions | Approve the option and answer the questions (Product / Finance / Compliance as relevant) |
| **3. Implementation** | The approved option, `docs/coding-standards.md`, baseline tests, and the answers from gate 2 | Unapproved scope ("while I'm here…"), new business rules that nobody answered | A small diff plus tests written from the acceptance criteria | Line-by-line diff review (peer engineer) |
| **4. Verification & PR** | `git diff`, and the **actual** output of `composer validate --strict`, `composer lint`, `phpstan`, `phpunit`, `composer audit` | Assumed or paraphrased results ("tests should pass") | PR summary (template §3d) quoting real output | UAT and release sign-off (QA / clinic manager / Finance) |

**Redaction rule for logs.** Before any log line goes into a prompt:
- Replace national IDs with `[REDACTED_ID]`.
- Replace email, phone and address with `[REDACTED]`.
- Reduce card data to `card_last4`.

`log_crm_event()` already does this for new log lines (`app/Lib/LegacyHelpers.php:183-230`). **Historical** logs from the legacy system (`legacy:app/tmp/logs/app.log`) are not redacted and must be cleaned by hand first.

## 2. Ground rules for every prompt
1. Name the files Claude may read. Say explicitly whether it may modify files.
2. Demand `file:line` citations, and demand that Verified findings, Hypotheses and Missing Requirements be kept separate.
3. Forbid inventing business rules: an unknown becomes a question, not an assumption.
4. Forbid claiming that tests or analysis passed unless the command was run in the session and its output is shown.
5. Keep PHP 8.3 compatibility changes and Strangler-Fig refactors in separate commits.

## 3. Prompt templates

### 3a. Analysis (read-only)
> Read `CLAUDE.md`, `tickets/<ID>.md`, `docs/architecture.md`, and only these files: `<list>`. **Do not modify anything.**
> Produce the 8-part analysis: (1) summary, (2) evidence with `file:line` and redacted log lines, (3) missing information as numbered questions, each naming the stakeholder who must answer it, (4) root cause, split into Verified and Hypothesis, (5) options: minimal fix vs PHP 8.3 modernisation vs extraction, (6) impact on users, data and other modules, (7) test plan derived from the acceptance criteria, (8) recommendation.
> Do not invent business rules. Do not claim tests passed.

### 3b. Implementation
> Implement option `<X>` for `<ID>` as approved, applying these answers: `<answers>`. Follow `docs/coding-standards.md`: bound `:tenant_id`, PDO prepared statements, a transaction for multi-table writes, and no PII or card data in logs.
> Write or extend tests first from the acceptance criteria, then the code. Keep the diff minimal; do not refactor unrelated code. List every behaviour change.

### 3c. Verification
> Run `composer validate --strict`, `composer lint`, `vendor/bin/phpstan analyse`, `vendor/bin/phpunit --testdox`, `composer audit`. Paste the output verbatim. If anything fails, stop and report it; do not edit tests to make them pass.

### 3d. PR summary
> From `git diff` and the verification output above, write: purpose, tickets, behaviour changes, multi-tenant check, PCI/PII log check, test evidence (verbatim counts), known limitations, rollback note, and a reviewer checklist.

---

## 4. Worked example — MED-104

*Evidence-Based Technical Recommendation, 8 sections. Stages 1 and 2 ran read-only against the legacy code; stage 3 ran in `migrated/`.*

### 4.1 Summary
On PHP 8.3, `/reports` fails fatally before rendering, and `?export=csv` would fail with a `TypeError`. Voided invoices raise a warning. The CSV is not valid RFC 4180. Severity: **High for the migration**, because it blocks the release, though the PHP 5.6 production system is not affected. Impact on the business: clinic managers lose the monthly revenue report on PHP 8.3.

### 4.2 Evidence
| Symptom (ticket) | Evidence |
|---|---|
| `mysql_connect()` undefined | `legacy:app/tmp/logs/php_errors.log:4`; call at `legacy:app/Lib/LegacyDb.php:21`, reached from `legacy:app/Controller/ReportsController.php:47` |
| `each()` undefined | `legacy:app/tmp/logs/php_errors.log:5`; `legacy:app/Controller/ReportsController.php:54-55` |
| `create_function()` undefined | `legacy:app/tmp/logs/php_errors.log:6`; `legacy:app/Controller/ReportsController.php:79` |
| `implode()` `TypeError` | `legacy:app/Controller/ReportsController.php:90` (`implode($item['invoices'], '; ')`); HTML path `legacy:app/View/Helper/CrmHelper.php:9-11` → `legacy:app/Lib/LegacyHelpers.php:45` |
| `continue` targeting `switch` | `legacy:app/Controller/ReportsController.php:57-59`. Only a warning: because nothing follows the `switch`, the void row was skipped anyway. |
| Not in the ticket, found in analysis | `legacy:app/Controller/ReportsController.php:30-31` undefined `from`/`to` keys; `:35` SQL concatenation; `:79` comparator `$b - $a` truncated to int (doctors < $1 apart compare equal); `:87-91` CSV uses `\n`, does not escape `"` inside doctor names, and does not neutralise formulas |

### 4.3 Missing information / clarification questions
| # | Question | Owner | Status |
|---|---|---|---|
| 1 | Should CSV cells starting with `=`, `+`, `-` or `@` be neutralised against formula injection (Excel/Sheets)? | Compliance | **Answered: neutralise** with a leading `'` (OWASP) |
| 2 | `from > to`: show an error, swap the dates, or return an empty report? | Product | **Open**. Current behaviour is the legacy one: empty report. |
| 3 | Only one of `from`/`to` given: filter open-ended or ignore? | Product | Legacy behaviour kept (ignored); flagged |
| 4 | Validate the date format (`YYYY-MM-DD`)? | Product / Eng | **Open**. Bound as a string, so it is not an injection risk. Hypothesis: with a non-strict `sql_mode` an invalid date simply matches nothing. |
| 5 | Option A (procedural fix) or Option B (`RevenueReportService` extraction)? | Eng lead | **Answered: A now**, B in the MED-105 extraction wave |

### 4.4 Root cause
**Verified:** PHP 7.0 and 8.0 removed APIs (`mysql_*`, `each`, `create_function`, reversed `implode`), and PHP 7.3 deprecated `continue` targeting `switch`. The report was hand-building CSV text instead of using `fputcsv`.
**Hypothesis:** none required; every symptom maps to a line above.

### 4.5 Options
| | A — Procedural compatibility fix | B — Extract `RevenueReportService` + `PdoReportRepository` |
|---|---|---|
| Change | `?? ''`, bound `:tenant_id`/`:from`/`:to`, `foreach`, `continue 2`, `<=>` closure, `fputcsv` helper | A + move aggregation, sort and CSV into `src/` with unit tests and a thin controller |
| Diff size | ~70 lines in one controller + a helper | New classes, interfaces and tests; controller rewritten |
| Risk | Low; same structure | Medium; more code moves |
| Unblocks release | Yes | Yes, later |

### 4.6 Impact
- Report totals: unchanged. Void invoices were already skipped.
- Doctor order: now correct when doctors are < $1 apart.
- CSV: same columns and header, CRLF line endings, quotes only where needed, `"` doubled, formula cells prefixed with `'`.
- Downstream spreadsheets that parse the file positionally keep working.

### 4.7 Test plan
- Unit tests:
  - `render_report_csv()` exact bytes, covering CRLF, quoting, `""` escaping and the `'=` prefix.
  - Empty report gives the header only.
  - `csv_safe_cell()` neutralises every prefix while leaving normal names and invoice numbers alone.
- Smoke test on PHP 8.3: `/reports`, and `/reports?export=csv` with no warnings in the server console.
- Tenant check: the report SQL binds `:tenant_id`.

### 4.8 Recommendation
Implement **Option A** now; plan Option B with MED-105.

**Outcome.**
- Done in `app/Controller/ReportsController.php:28-88` and `app/Lib/LegacyHelpers.php:92-125`.
- `LegacyHelpersTest` CSV tests pass, and the smoke test confirmed CRLF output and no warnings (see `CAPSTONE_SUBMISSION.md` §5).
- Questions 2 and 4 remain open (`MIGRATION_NOTES.md` Q3).
