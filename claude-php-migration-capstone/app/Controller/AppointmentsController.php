<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Appointments Controller (CakePHP 2.10 / PHP 5.6)
 * Used in Phase 3 Change Request (MED-102): Follow-up scheduling & consultation fee summary.
 */
class AppointmentsController extends AppController {
    public $uses = array('Appointment');

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $notice   = '';

        if ($this->request->is('post') && $this->request->data['action'] == 'schedule') {
            $patientId = (int)$this->request->data['patient_id'];
            $doctorId  = (int)$this->request->data['doctor_id'];
            $apptDate  = db_escape($this->request->data['appointment_date']);
            $visitType = db_escape($this->request->data['visit_type']);
            $complaint = db_escape(sanitize_input($this->request->data['chief_complaint']));
            $fee       = (float)$this->request->data['consultation_fee'];

            // Note (MED-102): Missing check that $patientId and $doctorId belong to $tenantId!
            $sql = "INSERT INTO appointments "
                 . "(tenant_id, patient_id, doctor_id, appointment_date, visit_type, status, chief_complaint, consultation_fee) "
                 . "VALUES ($tenantId, $patientId, $doctorId, '$apptDate', '$visitType', 'scheduled', '$complaint', $fee)";

            if (db_query($sql)) {
                $notice = 'Appointment scheduled.';
            } else {
                $notice = 'Could not schedule appointment.';
            }
        }

        $filterStatus = isset($this->request->query['status']) ? db_escape($this->request->query['status']) : '';
        $sql = "SELECT a.*, p.mrn, p.first_name, p.last_name, u.full_name AS doctor_name "
             . "FROM appointments a "
             . "JOIN patients p ON p.id = a.patient_id "
             . "JOIN users u ON u.id = a.doctor_id "
             . "WHERE a.tenant_id = $tenantId";

        if ($filterStatus != '') {
            $sql .= " AND a.status = '$filterStatus'";
        }
        $sql .= " ORDER BY a.appointment_date DESC";

        $appointments = db_fetch_all(db_query($sql));

        $this->set(compact('tenantId', 'notice', 'filterStatus', 'appointments'));
    }
}
