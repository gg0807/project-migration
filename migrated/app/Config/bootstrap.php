<?php
/**
 * MedCare CRM - CakePHP 2 (PHP 8 fork) Bootstrap & Constants (PHP 8.3)
 * Note: notices/deprecations are still hidden at runtime as in the legacy build;
 * PHPUnit and the smoke test run with full error reporting to surface them.
 */

error_reporting(E_ALL ^ E_NOTICE ^ E_DEPRECATED);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Singapore');

if (file_exists(ROOT . DS . 'vendor' . DS . 'autoload.php')) {
    require_once ROOT . DS . 'vendor' . DS . 'autoload.php';
}

// Load ROOT/.env when running outside Docker (real environment variables always win).
if (class_exists('MedCare\\Config\\EnvLoader')) {
    \MedCare\Config\EnvLoader::load(ROOT . DS . '.env');
}

define('APP_NAME', 'MedCare CRM');
define('APP_VERSION', '5.7.2-legacy'); // Product version (often confused with PHP version!)
define('TAX_RATE', 0.09);              // 9% GST

define('DB_HOST', getenv('DB_HOST'));
define('DB_PORT', getenv('DB_PORT'));
define('DB_USER', getenv('DB_USER'));
define('DB_PASS', getenv('DB_PASS'));
// DB_NAME_MIGRATED (if set) wins over DB_NAME - see ConnectionFactory::databaseName()
define('DB_NAME', class_exists('MedCare\\Database\\ConnectionFactory')
    ? \MedCare\Database\ConnectionFactory::databaseName()
    : getenv('DB_NAME'));

define('LOG_FILE', APP . 'tmp' . DS . 'logs' . DS . 'app.log');
define('LEGACY_CRYPTO_KEY', 'medcare_static_key_2015'); // OPEN QUESTION: move to a secret store

require_once APP . 'Lib' . DS . 'LegacyDb.php';
require_once APP . 'Lib' . DS . 'LegacyHelpers.php';
require_once APP . 'Lib' . DS . 'LegacyTenantGuard.php';
