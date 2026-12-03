<?php
/**
 * MedCare CRM - CakePHP 2 (PHP 8 fork) Database Configuration (PHP 8.3)
 * Reads DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME from environment (.env).
 * Database/Mysql is CakePHP's PDO-based datasource (pdo_mysql).
 */
class DATABASE_CONFIG {

    public $default = array(
        'datasource' => 'Database/Mysql',
        'persistent' => false,
        'host'       => '127.0.0.1',
        'port'       => 3306,
        'login'      => '',          // never fall back to root
        'password'   => '',
        'database'   => 'medcare_crm',
        'prefix'     => '',
        'encoding'   => 'utf8mb4',
    );

    public function __construct() {
        $host = getenv('DB_HOST');
        $port = getenv('DB_PORT');
        $user = getenv('DB_USER');
        $pass = getenv('DB_PASS');
        $name = defined('DB_NAME') ? DB_NAME : getenv('DB_NAME'); // DB_NAME_MIGRATED wins (bootstrap.php)

        if ($host !== false && $host !== '') {
            $this->default['host'] = $host;
        }
        if ($port !== false && $port !== '') {
            $this->default['port'] = (int)$port;
        }
        if ($user !== false && $user !== '') {
            $this->default['login'] = $user;
        }
        if ($pass !== false) {
            $this->default['password'] = $pass;
        }
        if ($name !== false && $name !== '') {
            $this->default['database'] = $name;
        }
    }
}
