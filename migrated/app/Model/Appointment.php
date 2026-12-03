<?php
App::uses('AppModel', 'Model');

/**
 * Appointment Model (PHP 8.3)
 *
 * MED-102 (security fix): scheduling verifies that the submitted patient_id and doctor_id both
 * belong to the logged-in tenant before anything is inserted. Previously any clinic could book
 * another clinic's patient or doctor by posting their ids.
 */
class Appointment extends AppModel {
    public $useTable = 'appointments';

    /**
     * Schedule an appointment for $tenantId.
     *
     * @param int   $tenantId
     * @param array $data  patient_id, doctor_id, appointment_date, visit_type, chief_complaint, consultation_fee
     * @return array{id: int}|array{error: string}
     */
    public function scheduleForTenant($tenantId, array $data) {
        $tenantId  = (int) $tenantId;
        $patientId = (int) ($data['patient_id'] ?? 0);
        $doctorId  = (int) ($data['doctor_id'] ?? 0);

        $patient = db_fetch_one(db_query(
            "SELECT id FROM patients WHERE id = :id AND tenant_id = :tenant_id LIMIT 1",
            array(':id' => $patientId, ':tenant_id' => $tenantId)
        ));
        $doctor = db_fetch_one(db_query(
            "SELECT id FROM users WHERE id = :id AND tenant_id = :tenant_id LIMIT 1",
            array(':id' => $doctorId, ':tenant_id' => $tenantId)
        ));
        if ($patient === null || $doctor === null) {
            return array('error' => 'Patient or doctor does not belong to this clinic');
        }

        $sql = "INSERT INTO appointments "
             . "(tenant_id, patient_id, doctor_id, appointment_date, visit_type, status, chief_complaint, consultation_fee) "
             . "VALUES (:tenant_id, :patient_id, :doctor_id, :appointment_date, :visit_type, 'scheduled', :chief_complaint, :consultation_fee)";

        $ok = db_query($sql, array(
            ':tenant_id'        => $tenantId,
            ':patient_id'       => $patientId,
            ':doctor_id'        => $doctorId,
            ':appointment_date' => (string) ($data['appointment_date'] ?? ''),
            ':visit_type'       => (string) ($data['visit_type'] ?? ''),
            ':chief_complaint'  => sanitize_input($data['chief_complaint'] ?? ''),
            ':consultation_fee' => (float) ($data['consultation_fee'] ?? 0),
        ));

        if (!$ok) {
            return array('error' => 'Database error');
        }
        return array('id' => db_last_insert_id());
    }
}
