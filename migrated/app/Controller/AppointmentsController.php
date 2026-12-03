<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Appointments Controller (PHP 8.3)
 *
 * PHP 8.3 changes: PDO prepared statements instead of db_escape() + interpolation,
 * request keys read with ?? ''.
 *
 * MED-102: scheduling goes through Appointment::scheduleForTenant(), which rejects a patient_id or
 * doctor_id from another clinic. (The MED-102 summary bar is a separate change request, not built.)
 */
class AppointmentsController extends AppController {
    public $uses = array('Appointment');

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $notice   = '';
        $data     = (array) $this->request->data;

        if ($this->request->is('post') && ($data['action'] ?? '') === 'schedule') {
            // MED-102: the model checks patient_id / doctor_id belong to $tenantId before inserting
            $res = $this->Appointment->scheduleForTenant($tenantId, $data);
            if (isset($res['error'])) {
                $notice = 'Could not schedule appointment: ' . $res['error'] . '.';
            } else {
                $notice = 'Appointment scheduled.';
            }
        }

        $filterStatus = (string) ($this->request->query['status'] ?? '');
        $sql = "SELECT a.*, p.mrn, p.first_name, p.last_name, u.full_name AS doctor_name "
             . "FROM appointments a "
             . "JOIN patients p ON p.id = a.patient_id "
             . "JOIN users u ON u.id = a.doctor_id "
             . "WHERE a.tenant_id = :tenant_id";
        $params = array(':tenant_id' => $tenantId);

        if ($filterStatus !== '') {
            $sql .= " AND a.status = :status";
            $params[':status'] = $filterStatus;
        }
        $sql .= " ORDER BY a.appointment_date DESC";

        $appointments = db_fetch_all(db_query($sql, $params));

        $this->set(compact('tenantId', 'notice', 'filterStatus', 'appointments'));
    }
}
