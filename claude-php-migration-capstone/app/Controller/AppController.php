<?php
App::uses('Controller', 'Controller');

/**
 * MedCare CRM - Legacy CakePHP 2.10 Base Controller (PHP 5.6)
 */
class AppController extends Controller {
    public $components = array('Session');
    public $helpers = array('Html', 'Form', 'Crm');

    protected function requireLogin() {
        if (!$this->Session->check('user_id') || !$this->Session->check('tenant_id')) {
            return $this->redirect('/login');
        }
        return true;
    }

    protected function currentTenantId() {
        return $this->Session->check('tenant_id') ? (int)$this->Session->read('tenant_id') : 0;
    }

    protected function currentUserId() {
        return $this->Session->check('user_id') ? (int)$this->Session->read('user_id') : 0;
    }

    protected function currentUserRole() {
        return $this->Session->check('role') ? $this->Session->read('role') : '';
    }

    public function beforeRender() {
        parent::beforeRender();
        $this->set('currentTenantId', $this->currentTenantId());
        $this->set('currentUserId', $this->currentUserId());
        $this->set('currentFullName', $this->Session->read('full_name'));
        $this->set('currentRole', $this->currentUserRole());
    }
}
