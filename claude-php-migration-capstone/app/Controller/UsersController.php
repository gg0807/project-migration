<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Login, Logout & Clinic Dashboard (CakePHP 2.10 / PHP 5.6)
 */
class UsersController extends AppController {
    public $uses = array('User');

    public function login() {
        $error = '';

        if ($this->request->is('post') && isset($this->request->data['username'])) {
            $user = $this->User->authenticateLegacy(
                $this->request->data['username'],
                $this->request->data['password']
            );
            if ($user) {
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
