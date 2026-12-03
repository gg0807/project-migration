<?php
/**
 * MedCare CRM - project-root front controller (standard CakePHP 2 layout).
 *
 * Lets the app run when the web root is the project folder, e.g. `php -S localhost:8083`
 * started from here, or a host such as Herd. Apache keeps using .htaccess -> app/webroot.
 *
 * CAKE_CORE_INCLUDE_PATH is deliberately not defined here: app/webroot/index.php points it
 * at vendor/cakephp/cakephp/lib (Composer install).
 */
define('APP_DIR', 'app');
define('DS', DIRECTORY_SEPARATOR);
define('ROOT', __DIR__);
define('WEBROOT_DIR', 'webroot');
define('WWW_ROOT', ROOT . DS . APP_DIR . DS . WEBROOT_DIR . DS);

require ROOT . DS . APP_DIR . DS . WEBROOT_DIR . DS . 'index.php';
