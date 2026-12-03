# Ticket MED-104: Monthly Clinic Revenue Report Fails on PHP 8.3 & CSV Export Crashes

- **Type**: Maintenance / Compatibility Ticket
- **Reported By**: Engineering Lead
- **Environment**: Staging PHP 8.3 Smoke Test (`app/tmp/logs/php_errors.log`)
- **Related Files**: `app/Controller/ReportsController.php`, `app/View/Reports/index.ctp`, `app/View/Helper/CrmHelper.php`, `app/Lib/LegacyHelpers.php`

## Reported Behaviour
During our PHP 8.3 staging test, loading `/reports` (`ReportsController::index()`) immediately fails with:
- `Fatal error: Call to undefined function mysql_connect()`
- `Fatal error: Call to undefined function each()`
- `Fatal error: Call to undefined function create_function()`
- Exporting CSV (`?export=csv`) fails with `TypeError` due to reversed `implode($item['invoices'], '; ')` arguments (and `CrmHelper::formatTags()` → `format_tags_legacy()` crashes the HTML table).
- Voided invoices trigger a PHP warning: `"continue" targeting switch is equivalent to "break"`.

## Expected Behaviour
- `/reports` (`ReportsController::index()`) runs cleanly on PHP 8.3 with zero warnings or fatal errors.
- Voided invoices (`status = 'void'`) are excluded from `grandTotal`, `collectedTotal`, and doctor summaries.
- Doctors are sorted in descending order of total billed revenue.
- CSV export downloads valid RFC-4180 CSV with `; `-separated invoice numbers.
