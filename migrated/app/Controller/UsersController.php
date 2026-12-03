<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Login, Logout & Clinic Dashboard (PHP 8.3)
 *
 * PHP 8.3 changes: password read with ?? ''; the session ID is regenerated on login
 * (session fixation hardening). Session keys and redirects are unchanged.
 */
class UsersController extends AppController {
    public $uses = array('User');

    public function login() {
        $error = '';

        if ($this->request->is('post') && isset($this->request->data['username'])) {
            $user = $this->User->authenticateLegacy(
                (string) $this->request->data['username'],
                (string) ($this->request->data['password'] ?? '')
            );
            if ($user) {
                $this->Session->renew();
                $this->Session->write('user_id', $user['id']);
                $this->Session->write('tenant_id', $user['tenant_id']);
                $this->Session->write('username', $user['username']);
                $this->Session->write('full_name', $user['full_name']);
                $this->Session->write('role', $user['role']);
                return $this->redirect('/patients');
            } else {
                $error = 'Invalid clinic credentials.';
            }
        }

        $this->set('error', $error);
    }

    public function dashboard() {
        if ($this->requireLogin() !== true) {
            return;
        }
    }

    public function logout() {
        $this->Session->destroy();
        return $this->redirect('/login');
    }
}
