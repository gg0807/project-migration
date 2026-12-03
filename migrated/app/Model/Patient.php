<?php
App::uses('AppModel', 'Model');

/**
 * Patient Model (PHP 8.3)
 *
 * Changes from the PHP 5.6 version:
 *  - Declared property $lastQuery (dynamic properties are deprecated in PHP 8.2)
 *  - each() loop -> foreach
 *  - mysql_* / db_escape() interpolation -> PDO prepared statements
 *  - MED-101: OR search conditions are parenthesised so tenant_id always applies
 *  - MED-101: status filter uses strict string checks ('' and '0' still mean "all statuses")
 *  - Empty DOB stored as NULL (the php8 schema forbids '0000-00-00')
 *  - Logged payloads are redacted by log_crm_event()
 */
class Patient extends AppModel {
    public $useTable = 'patients';

    /**
     * Last SQL statement built by searchPatients() (placeholders only, no values).
     */
    private ?string $lastQuery = null;

    /**
     * Search patients by keyword and optional status filter (always scoped to $tenantId).
     *
     * @param int    $tenantId
     * @param string $keyword
     * @param string $status
     * @return array
     */
    public function searchPatients($tenantId, $keyword = '', $status = '') {
        $guard = new LegacyTenantGuard((int) $tenantId);
        $scopedTenantId = $guard->getTenantId();

        $keyword = (string) ($keyword ?? '');
        $status  = (string) ($status ?? '');

        $sql = "SELECT id, tenant_id, mrn, first_name, last_name, dob, gender, phone, email, insurance_provider, status "
             . "FROM patients WHERE tenant_id = :tenant_id";
        $params = array(':tenant_id' => $scopedTenantId);

        if ($keyword !== '') {
            // MED-101: parentheses keep the tenant_id condition applied to every OR branch.
            // Native prepares cannot reuse a named placeholder, hence three names.
            $sql .= " AND (first_name LIKE :kw_first OR last_name LIKE :kw_last OR mrn = :kw_mrn)";
            $params[':kw_first'] = '%' . $keyword . '%';
            $params[':kw_last']  = '%' . $keyword . '%';
            $params[':kw_mrn']   = $keyword;
        }

        // MED-101: '' and '0' (legacy bookmarks) mean "all statuses"; anything else filters.
        if ($status !== '' && $status !== '0') {
            $sql .= " AND status = :status";
            $params[':status'] = $status;
        }

        $sql .= " ORDER BY last_name ASC, first_name ASC";

        $this->lastQuery = $sql;

        $rows = db_fetch_all(db_query($sql, $params));

        $formatted = array();
        foreach ($rows as $patient) {
            $patient['full_name'] = $patient['first_name'] . ' ' . $patient['last_name'];
            $formatted[] = $patient;
        }

        return $formatted;
    }

    public function getLastQuery(): ?string {
        return $this->lastQuery;
    }

    public function getPatientById($tenantId, $patientId) {
        $sql = "SELECT * FROM patients WHERE id = :id AND tenant_id = :tenant_id LIMIT 1";
        return db_fetch_one(db_query($sql, array(
            ':id'        => (int) $patientId,
            ':tenant_id' => (int) $tenantId,
        )));
    }

    public function createPatientForTenant($tenantId, $data) {
        $data = (array) $data;

        $mrn        = sanitize_input($data['mrn'] ?? '');
        $firstName  = sanitize_input($data['first_name'] ?? '');
        $lastName   = sanitize_input($data['last_name'] ?? '');
        $dob        = !empty($data['dob']) ? (string) $data['dob'] : null;
        $gender     = (string) ($data['gender'] ?? '');
        $nationalId = sanitize_input($data['national_id'] ?? '');
        $phone      = sanitize_input($data['phone'] ?? '');
        $email      = sanitize_input($data['email'] ?? '');
        $address    = sanitize_input($data['address'] ?? '');
        $insurance  = sanitize_input($data['insurance_provider'] ?? '');
        $policyNo   = sanitize_input($data['insurance_policy_no'] ?? '');

        if ($email !== '' && !validate_email_legacy($email)) {
            return array('error' => 'Invalid email format');
        }
        if ($phone !== '' && !validate_phone_legacy($phone)) {
            return array('error' => 'Invalid phone format');
        }

        $sql = "INSERT INTO patients "
             . "(tenant_id, mrn, first_name, last_name, dob, gender, national_id, phone, email, address, insurance_provider, insurance_policy_no, status) "
             . "VALUES (:tenant_id, :mrn, :first_name, :last_name, :dob, :gender, :national_id, :phone, :email, :address, :insurance_provider, :insurance_policy_no, 'active')";

        $ok = db_query($sql, array(
            ':tenant_id'           => (int) $tenantId,
            ':mrn'                 => $mrn,
            ':first_name'          => $firstName,
            ':last_name'           => $lastName,
            ':dob'                 => $dob,
            ':gender'              => $gender,
            ':national_id'         => $nationalId,
            ':phone'               => $phone,
            ':email'               => $email,
            ':address'             => $address,
            ':insurance_provider'  => $insurance,
            ':insurance_policy_no' => $policyNo,
        ));

        if ($ok) {
            $newId = db_last_insert_id();
            // log_crm_event() redacts national_id, email, phone, address, dob, policy no. before writing
            log_crm_event('info', 'Patient created', array('patient_id' => $newId, 'payload' => $data));
            return array('id' => $newId);
        }
        return array('error' => 'Failed to create patient');
    }
}
