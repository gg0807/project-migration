<?php
App::uses('AppModel', 'Model');

/**
 * Legacy User Model (PHP 5.6 + MD5 password authentication via LegacyDb)
 */
class User extends AppModel {
    public $useTable = 'users';

    public function authenticateLegacy($username, $password) {
        // Legacy vulnerability: MD5 without salt + string concatenation via mysql_*
        $escapedUser = db_escape($username);
        $passwordMd5 = md5($password);

        $sql = "SELECT id, tenant_id, username, full_name, role, email "
             . "FROM users "
             . "WHERE username = '" . $escapedUser . "' "
             . "AND password_hash = '" . $passwordMd5 . "' "
             . "AND is_active = 1 LIMIT 1";

        $res = db_query($sql);
        if ($res && mysql_num_rows($res) == 1) {
            $user = mysql_fetch_assoc($res);
            db_query("UPDATE users SET last_login = NOW() WHERE id = " . (int)$user['id']);
            return $user;
        }
        return false;
    }
}
