# MedCare CRM (CakePHP 2.10) - Legacy Architecture Notes

## Overview
MedCare CRM (`v5.7.2-legacy`) is a multi-tenant clinic management application originally built on **CakePHP 2.10**, **PHP 5.6**, and **MySQL 5.7**.
Each clinic is isolated by a `tenant_id` stored in CakePHP `Session` (`tenant_id`) at login.

## Entry & MVC Endpoints (`app/Config/routes.php`, `app/Controller/`)
- `/` / `/login` → `UsersController::login()` (`app/Controller/UsersController.php`) — Session login and navigation.
- `/logout` → `UsersController::logout()` — Session destruction.
- `/dashboard` → `UsersController::dashboard()` — Authenticated clinic menu.
- `/patients` → `PatientsController::index()` (`app/Controller/PatientsController.php`) — Patient directory, search, and inline patient creation.
- `/appointments` → `AppointmentsController::index()` (`app/Controller/AppointmentsController.php`) — Appointment listing and scheduling.
- `/billing` → `BillingController::index()` (`app/Controller/BillingController.php`) — Invoice list, total preview, and payment recording.
- `/reports` → `ReportsController::index()` (`app/Controller/ReportsController.php`) — Clinic revenue and doctor utilization report with CSV export.

## Core Layers (`app/`)
- `app/Config/bootstrap.php` & `core.php` — Global constants (`TAX_RATE`, DB env vars, `APP_VERSION`), CakePHP error/session/cache config, and legacy `app/Lib/` includes.
- `app/Config/database.php` — `DATABASE_CONFIG` (`Database/Mysql`) reading `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME`.
- `app/Lib/LegacyDb.php` — Procedural `mysql_*` wrapper using a global `$db_conn` resource (used alongside CakePHP models).
- `app/Lib/LegacyHelpers.php` — Input sanitization (`get_magic_quotes_gpc`), POSIX regex validation (`ereg`/`eregi`), `split()`, reversed `implode()`, `calculate_invoice_total()`, `mcrypt` encryption, and unredacted file logging (`app/tmp/logs/app.log`).
- `app/Lib/LegacyTenantGuard.php` — Legacy helper using PHP 4 `var` property and PHP 4-style constructor `LegacyTenantGuard()`.
- `app/Controller/AppController.php` — Session guard (`requireLogin()`, `currentTenantId()`, `currentUserId()`, `currentUserRole()`).
- `app/Model/User.php` — Legacy `md5()` authentication query.
- `app/Model/Patient.php` — Patient search, lookup, and creation (contains `MED-101` defects, dynamic `$this->last_query`, and `each()`).
- `app/Model/Invoice.php` — Invoice listing (`create_function()`) and payment recording (missing transaction & PCI log hazard, `MED-103`).
- `app/View/Helper/CrmHelper.php` — View helper calling `format_tags_legacy()`.

## Critical Compliance & Security Boundaries
1. **Multi-Tenant Isolation**: Every query on `patients`, `appointments`, `invoices`, `payments`, and `audit_logs` MUST scope strictly to the authenticated `tenant_id`.
2. **PCI DSS & PII**: Patient `national_id`, DOB, clinical notes, and payment card details MUST NEVER be logged in plain text or pasted into external AI prompts, embeddings, or chat logs.
3. **Database Integrity**: Payment recording (`payments` insert + `invoices` update) must be atomic.
