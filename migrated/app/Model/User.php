<?php
App::uses('AppModel', 'Model');

/**
 * User Model (PHP 8.3)
 *
 * Migrated from md5() + string-concatenated mysql_* query to a PDO prepared statement and
 * password_verify() against the bcrypt hashes stored in medcare_php8_XX.users.password_hash.
 * The returned array has the same keys as before (password_hash is never returned or logged).
 */
class User extends AppModel {
    public $useTable = 'users';

    public function authenticateLegacy($username, $password) {
        $sql = "SELECT id, tenant_id, username, full_name, role, email, password_hash "
             . "FROM users "
             . "WHERE username = :username "
             . "AND is_active = 1 LIMIT 1";

        $user = db_fetch_one(db_query($sql, array(':username' => (string) $username)));
        if ($user === null || !password_verify((string) $password, (string) $user['password_hash'])) {
            return false;
        }

        unset($user['password_hash']);
        db_query("UPDATE users SET last_login = NOW() WHERE id = :id", array(':id' => (int) $user['id']));
        return $user;
    }
}
