<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap: boots CakePHP 2 (PHP 8 fork) exactly like app/webroot/index.php does,
 * so app/Config/bootstrap.php loads .env, defines the app constants (TAX_RATE, LOG_FILE, DB_*)
 * and requires app/Lib/*. No HTTP request is dispatched.
 */

define('DS', DIRECTORY_SEPARATOR);
define('ROOT', dirname(__DIR__));
define('APP_DIR', 'app');
define('WEBROOT_DIR', 'webroot');
define('WWW_ROOT', ROOT . DS . APP_DIR . DS . WEBROOT_DIR . DS);
define('CAKE_CORE_INCLUDE_PATH', ROOT . DS . 'vendor' . DS . 'cakephp' . DS . 'cakephp' . DS . 'lib');
define('APP_PATH', ROOT . DS . APP_DIR . DS);
define('CORE_PATH', CAKE_CORE_INCLUDE_PATH . DS);

$autoload = ROOT . DS . 'vendor' . DS . 'autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php not found - run `composer install` first.\n");
    exit(1);
}
require $autoload;

require CAKE_CORE_INCLUDE_PATH . DS . 'Cake' . DS . 'bootstrap.php';

// app/Config/bootstrap.php hides notices/deprecations for the web runtime; tests must see everything.
error_reporting(E_ALL);
