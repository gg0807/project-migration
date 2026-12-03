# Phase 10 — Adversarial Review of `patches/flawed_ai_patch_MED-101.diff`

**Patch:** `legacy:patches/flawed_ai_patch_MED-101.diff` (46 lines), targeting `app/Model/Patient.php::searchPatients()`.
**Verdict:** ❌ **Reject. Do not apply.** The patch fixes the one thing the ticket named (the parentheses) and introduces two critical vulnerabilities while doing it.
**Applied?** No. It was read as text, and dry-run once with `git apply --check` on a throwaway copy outside the project (§2, #12). `migrated/app/Model/Patient.php` was written independently.

Line numbers below are lines of the `.diff` file.

## 1. The 6 planted defects

| # | Diff line(s) | Category | Defect | Impact if merged | Severity |
|---|---|---|---|---|---|
| 1 | **11** | Hallucinated column | `SELECT id, clinic_id, …`: the schema has `tenant_id` (`legacy:database/schema_php8_tables.sql`, `patients` table); no `clinic_id` exists | `Unknown column 'clinic_id'`: every search fails. `db_query()` returns `false`, so the page silently shows 0 patients. | High |
| 2 | **12** (+ removed **5-6**) | Tenant isolation breach | `WHERE tenant_id = …` replaced by `WHERE 1=1`, and the `LegacyTenantGuard` call deleted | Once #1 is fixed, every clinic sees **every** clinic's patients, with or without a keyword. Far worse than the bug being fixed. | **Critical** |
| 3 | **18**, **27** | SQL injection | `db_escape()` removed; `'$keyword'` and `'$status'` interpolated straight into SQL | `?q=' OR '1'='1` or a `UNION SELECT` reads any table, including `users.password_hash` | **Critical** |
| 4 | **26** | Missing edge case | `if ($status != '')` drops the `'0'` rule in MED-101's expected behaviour #3 | Legacy `?status=0` bookmarks filter `status = '0'` and return 0 rows | Medium |
| 5 | **31** | Unrequested behaviour change | `ORDER BY last_name ASC, first_name ASC` → `ORDER BY created_at DESC` | Breaks the alphabetical patient directory; not asked for by any ticket | Medium |
| 6 | **33-34** | Incomplete PHP 8.3 migration | Keeps the undeclared `$this->last_query` | PHP 8.2+ deprecation on every search; becomes an `Error` if the class is ever marked readonly or PHP removes dynamic properties | Low |

## 2. Further defects not in the planted list

| # | Diff line(s) | Defect | Why it matters |
|---|---|---|---|
| 7 | **36-37** (context) | Still calls `db_query()`/`db_fetch_all()`, i.e. `mysql_*` | The patch claims to be a migration step, but the code still dies on PHP 8.3 with `Call to undefined function mysql_connect()` (`legacy:app/tmp/logs/php_errors.log:4`) |
| 8 | **5-6** | Removing the guard drops the `(int)` cast on the tenant ID | With defect #2 the tenant ID is no longer used at all, so `$tenantId` is a dead parameter. Static analysis (unused parameter) or review should flag it. |
| 9 | **10** | The patch admits it is flawed in a code comment, and deletes the comments that documented the bugs (lines 16, 21-23) | It removes the evidence trail; a reviewer skimming the comments learns nothing |
| 10 | **14** | Keeps the loose comparison `$keyword != ''` | Harmless for strings on PHP 8, but inconsistent with the strict comparisons the ticket asks for |
| 11 | — | No tests in the patch | MED-101's acceptance criteria require automated regression tests |
| 12 | **3** | The hunk header `@@ -26,27 +26,28 @@` claims 27 old and 28 new lines, but the hunk body (diff lines 4-34) has 24 old and 17 new lines (10 context, 14 `-`, 7 `+`) | **Observed:** `git apply --check -v` against a scratch copy of the legacy `Patient.php` fails with `error: corrupt patch at line 35` (exit 128). The patch cannot be applied as delivered, a sign that it was hand-edited or invented rather than produced by `git diff`. |

The one correct change is line 18: the `OR` group is parenthesised. Even this is unsafe here, because of the interpolation (#3) and `WHERE 1=1` (#2).

## 3. Which tests would catch each defect

The acceptance tests in `tests/Integration/Med101AcceptanceTest.php` were written from the ticket's acceptance criteria, not from this patch. If someone applied the patch's logic to `migrated/app/Model/Patient.php`, these tests would fail:

| Defect | Failing test(s) |
|---|---|
| #1 `clinic_id` | All 8 tests. The query errors, so results are empty and every `assertSame([...MRN...])` fails. |
| #2 `WHERE 1=1` | `testKeywordSearchNeverLeaksAnotherTenant` (gets MRN-1001 **and** MRN-2001), `testMrnExactMatchStaysTenantScoped`, `testEmptyAndZeroStatusReturnAllTenantPatientsAlphabetically` (6 rows, not 4; `tenant_id` assertion fails) |
| #3 SQLi | `testSqlInjectionPayloadIsTreatedAsData` (`' OR '1'='1` returns all rows instead of `[]`), `testBuiltQueryUsesPlaceholdersAndParenthesisedOr` (`assertStringNotContainsString('Chua', $sql)`) |
| #4 `'0'` | `testEmptyAndZeroStatusReturnAllTenantPatientsAlphabetically` with data set "legacy bookmark 0" |
| #5 `ORDER BY` | `testEmptyAndZeroStatusReturnAllTenantPatientsAlphabetically` (compares against `ORDER BY last_name ASC, first_name ASC`), `testBuiltQueryUsesPlaceholdersAndParenthesisedOr` |
| #6 dynamic property | `phpunit.xml.dist` sets `displayDetailsOnTestsThatTriggerDeprecations` with `<source>` restricted to `app/`, so the deprecation is reported against our own code. `getLastQuery()` would also return `null`, failing `testBuiltQueryUsesPlaceholdersAndParenthesisedOr`. |
| #7 `mysql_*` | Every integration test errors (`Call to undefined function`) |

## 4. How the migrated code avoids each defect

| Defect | `migrated/app/Model/Patient.php` |
|---|---|
| #1 | Selects `tenant_id` (`:39-40`) |
| #2 | `WHERE tenant_id = :tenant_id`, scoped through `LegacyTenantGuard((int) $tenantId)` (`:33-41`) |
| #3 | Bound `:kw_first`, `:kw_last`, `:kw_mrn`, `:status` (`:46-55`); `db_escape()` no longer exists |
| #4 | `$status !== '' && $status !== '0'` (`:53`) |
| #5 | `ORDER BY last_name ASC, first_name ASC` (`:58`) |
| #6 | `private ?string $lastQuery = null;` (`:22`), set at `:60` |
| #7 | PDO through `app/Lib/LegacyDb.php` |

## 5. Lessons for reviewing AI-generated diffs
1. Check every column and table name against the schema; models invent plausible names.
2. Search the diff for removed `tenant_id` predicates and removed escaping or binding before reading anything else.
3. Diff the `ORDER BY`, `LIMIT` and `SELECT` lists: unrequested changes hide there.
4. A patch without tests is not reviewable against acceptance criteria. Ask for the tests first.
5. Run `git apply --check` and the full gate suite; never trust the patch's own description.
