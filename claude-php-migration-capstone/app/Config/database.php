<?php
/**
 * MedCare CRM - Legacy CakePHP 2.10 Database Configuration (PHP 5.6)
 * Reads DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME from environment (.env).
 */
class DATABASE_CONFIG {

    public $default = array(
        'datasource' => 'Database/Mysql',
        'persistent' => false,
        'host'       => '127.0.0.1',
        'port'       => 3306,
        'login'      => 'root',
        'password'   => '',
        'database'   => 'medcare_crm',
        'prefix'     => '',
        'encoding'   => 'utf8',
    );

    public function __construct() {
        $host = getenv('DB_HOST');
        $port = getenv('DB_PORT');
        $user = getenv('DB_USER');
        $pass = getenv('DB_PASS');
        $name = getenv('DB_NAME');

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
