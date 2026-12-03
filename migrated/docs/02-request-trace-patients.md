# Phase 2 — Request Trace: `GET /patients?q=Chua&status=pending`

**Signed in as:** `admin_sunrise` (Sunrise Family Clinic, `tenant_id = 1`).
**Expected result (MED-101 acceptance):** no patient matches both "Chua" and `pending` in tenant 1, so the list is **empty**. Two simpler requests check each half on its own: `q=Chua` alone returns only `MRN-1001`, and `status=pending` alone returns only `MRN-1003`.

Each step below is traced twice: through the **legacy** code (`legacy:` = `../claude-php-migration-capstone/`) and through the **migrated** code (`migrated/`).

---

## A. Legacy path (PHP 5.6), with the defects found on it

| # | Step | Citation | What happens |
|---|---|---|---|
| 1 | Front controller | `legacy:app/webroot/index.php:42` | `$Dispatcher->dispatch(new CakeRequest(), new CakeResponse())` |
| 2 | Bootstrap | `legacy:app/Config/bootstrap.php:28-30` | Loads `LegacyDb.php`, `LegacyHelpers.php` and `LegacyTenantGuard.php` |
| 3 | Routing | `legacy:app/Config/routes.php:10` | `/patients` → `PatientsController::index()` |
| 4 | Session guard | `legacy:app/Controller/PatientsController.php:15-17` → `legacy:app/Controller/AppController.php:11-16` | `requireLogin()` redirects to `/login` unless `user_id` and `tenant_id` are in the session |
| 5 | Tenant from session | `legacy:app/Controller/PatientsController.php:19` → `legacy:app/Controller/AppController.php:18-20` | `currentTenantId()` = `(int) Session tenant_id` = **1** |
| 6 | Read query string | `legacy:app/Controller/PatientsController.php:33-34` | `$this->request->query['q']` and `['status']` are read without `isset`. Here both are present; when one is missing, PHP 5.6 logs `Undefined index` (`legacy:app/tmp/logs/php_errors.log:2-3`). |
| 7 | Model call | `legacy:app/Controller/PatientsController.php:36` | `searchPatients(1, 'Chua', 'pending')` |
| 8 | Tenant guard | `legacy:app/Model/Patient.php:27-28` → `legacy:app/Lib/LegacyTenantGuard.php:13-15` | The PHP 4 constructor runs on 5.6, so the scope is tenant 1 |
| 9 | SQL build (keyword) | `legacy:app/Model/Patient.php:33-37` | `… WHERE tenant_id = 1 AND first_name LIKE '%Chua%' OR last_name LIKE '%Chua%' OR mrn = 'Chua'`. `AND` binds tighter than `OR`, so the `last_name` and `mrn` branches **ignore `tenant_id`**. |
| 10 | SQL build (status) | `legacy:app/Model/Patient.php:42` | `'pending' != 0`: on PHP 5.6, `'pending'` converts to `0`, so the condition is **false** and the status filter is skipped |
| 11 | Order + dynamic property | `legacy:app/Model/Patient.php:46,49` | `ORDER BY last_name ASC, first_name ASC`; `$this->last_query` is an undeclared property |
| 12 | DB call | `legacy:app/Model/Patient.php:51-52` → `legacy:app/Lib/LegacyDb.php:21,37,49` | `mysql_connect`, `mysql_query`, `mysql_fetch_assoc`. On a failed query the full SQL, including the search terms, goes to the error log (`legacy:app/Lib/LegacyDb.php:39`). |
| 13 | Row formatting | `legacy:app/Model/Patient.php:56-60` | `reset()` + `while (list(…) = each($rows))` |
| 14 | Inline stats | `legacy:app/Controller/PatientsController.php:39-47` | Active and pending counts are computed in the controller (fat controller) |
| 15 | View | `legacy:app/View/Patients/index.ctp` | `htmlspecialchars()` on each column |
| **Result** | | `legacy:app/tmp/logs/app.log:4` | **2 rows**: `MRN-1001` (tenant 1) **and** `MRN-2001` (tenant 2). The status filter is ignored. |

### Running the legacy code on PHP 8.3

| Step | What changes on 8.3 | Citation | Kind |
|---|---|---|---|
| 2 | Every request emits `Deprecated: Optional parameter $discount_percent declared before required parameter $subtotal` when the helper file is compiled | `legacy:app/Lib/LegacyHelpers.php:54` | Hypothesis: documented PHP 8.0 behaviour; legacy not run on 8.3 here |
| 6 | A missing `q` or `status` key raises `Warning: Undefined array key` | `legacy:app/Controller/PatientsController.php:33-34` | Read |
| 8 | `LegacyTenantGuard()` is no longer a constructor, so `$tenant_id` stays `null` and `getTenantId()` returns **0** | `legacy:app/Lib/LegacyTenantGuard.php:13,18` | Read; the migrated equivalent is tested in `LegacyTenantGuardTest` |
| 10 | `'pending' != 0` becomes **true**: the behaviour flips between runtimes | `legacy:app/Model/Patient.php:42` | Read |
| 11 | Dynamic property: deprecated since 8.2 | `legacy:app/Model/Patient.php:49` | Read |
| 12 | **Fatal**: `Call to undefined function mysql_connect()` | `legacy:app/Lib/LegacyDb.php:21`, `legacy:app/tmp/logs/php_errors.log:4` | **Observed in the staging log** |
| 13 | `each()` was removed in 8.0 (fatal), but the request never gets here because step 12 fails first | `legacy:app/Model/Patient.php:57` | Read |

---

## B. Migrated path (PHP 8.3)

| # | Step | Citation | What happens now |
|---|---|---|---|
| 1 | Front controller | `app/webroot/index.php:27-32,50` | A `cli-server` block (lets the built-in `php -S` server serve static files), then `dispatch()` |
| 2 | Bootstrap | `app/Config/bootstrap.php:18,28-31` | Loads `.env` without overriding real environment variables. `DB_NAME` comes from `ConnectionFactory::databaseName()`, where `DB_NAME_MIGRATED` wins. |
| 3 | Routing | `app/Config/routes.php:10` | Unchanged |
| 4–5 | Session guard + tenant | `app/Controller/PatientsController.php:14-18`, `app/Controller/AppController.php:11-20` | Unchanged; tenant 1 comes from the session |
| 6 | Read query string | `app/Controller/PatientsController.php:31-32` | `(string) ($this->request->query['q'] ?? '')`: no warnings |
| 8 | Tenant guard | `app/Model/Patient.php:33-34` → `app/Lib/LegacyTenantGuard.php:12` | `__construct(int)` with `private int $tenantId` |
| 9 | SQL build (keyword) | `app/Model/Patient.php:40-50` | `WHERE tenant_id = :tenant_id AND (first_name LIKE :kw_first OR last_name LIKE :kw_last OR mrn = :kw_mrn)`. Three placeholder names are needed because native prepares cannot reuse one. |
| 10 | SQL build (status) | `app/Model/Patient.php:53-56` | `$status !== '' && $status !== '0'` → `AND status = :status`. `''` and `'0'` (legacy bookmarks) still mean "all statuses". |
| 11 | Order + declared property | `app/Model/Patient.php:22,58,60` | Order unchanged; `private ?string $lastQuery`, read through `getLastQuery()` |
| 12 | DB call | `app/Lib/LegacyDb.php:22-49,75-91` | PDO with `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false` and `utf8mb4`. Errors log the SQL with placeholders only, never the bound values. |
| 13 | Row formatting | `app/Model/Patient.php` (`foreach`) | `each()` replaced |
| 14 | Inline stats | `app/Controller/PatientsController.php:37-45` | Unchanged on purpose: extraction is Phase 7 and out of scope |
| 15 | View | `app/View/Patients/index.ctp:11,15,39-45` | `htmlspecialchars((string) …)`: nullable columns such as `dob` no longer raise PHP 8.1 deprecations |
| **Result** | | `tests/Integration/Med101AcceptanceTest.php:34-56` | Observed in tests and the HTTP smoke test: `q=Chua` returns only `MRN-1001`, and `status=pending` returns only `MRN-1003`. The combined request returns 0 rows; this follows from the seed data (MRN-1001 is `active`) and was not run as its own test. |

---

## C. Defects on this path

| # | Defect | Kind | Legacy location | Fixed at |
|---|---|---|---|---|
| 1 | `OR` without parentheses → cross-tenant leak | Security | `legacy:app/Model/Patient.php:36` | `app/Model/Patient.php:46` |
| 2 | Loose `$status != 0` → status filter skipped on 5.6, behaviour flips on 8.x | Logic / runtime parity | `legacy:app/Model/Patient.php:42` | `app/Model/Patient.php:53` |
| 3 | PHP 4 constructor → tenant scope 0 on PHP 8 | PHP 8 blocker (silent) | `legacy:app/Lib/LegacyTenantGuard.php:13` | `app/Lib/LegacyTenantGuard.php:12` |
| 4 | `mysql_*` | PHP 7 blocker (fatal) | `legacy:app/Lib/LegacyDb.php:21-67` | `app/Lib/LegacyDb.php` |
| 5 | `each()` | PHP 8 blocker (fatal) | `legacy:app/Model/Patient.php:57` | `app/Model/Patient.php` |
| 6 | Dynamic property | PHP 8.2 deprecation | `legacy:app/Model/Patient.php:49` | `app/Model/Patient.php:22,60` |
| 7 | Undefined query keys | PHP 8 warning | `legacy:app/Controller/PatientsController.php:33-34` | `app/Controller/PatientsController.php:31-32` |
| 8 | SQL built by concatenation + `db_escape()` | Security (SQLi surface) | `legacy:app/Model/Patient.php:31-43` | bound parameters |
| 9 | Full SQL with user input logged on error | Privacy | `legacy:app/Lib/LegacyDb.php:39` | `app/Lib/LegacyDb.php:87` |
| 10 | Stats computed in the controller | Maintainability | `legacy:app/Controller/PatientsController.php:39-47` | **Not changed**: Phase 7 backlog |
