<?php
App::uses('AppModel', 'Model');

class AuditLog extends AppModel {
    public $useTable = 'audit_logs';
}
