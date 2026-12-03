<?php
App::uses('AppModel', 'Model');

/**
 * Legacy Patient Model (CakePHP 2.10 / PHP 5.6 style)
 *
 * Intentional issues for Capstone training:
 *  - Dynamic property ($this->last_query) -> deprecated in PHP 8.2
 *  - Removed each() loop -> removed in PHP 8.0
 *  - Legacy mysql_* calls via LegacyDb (db_query / db_fetch_all / db_escape)
 *  - Ticket MED-101 BUG 1: Multi-tenant data isolation leak when keyword search is used (unparenthesised OR)
 *  - Ticket MED-101 BUG 2: Loose comparison ($status != 0) behaves differently in PHP 8.0
 *    (In PHP 5.6, 'pending' == 0 evaluates to TRUE; in PHP 8.0 it evaluates to FALSE!)
 */
class Patient extends AppModel {
    public $useTable = 'patients';

    /**
     * Search patients by keyword and optional status filter.
     *
     * @param int    $tenantId
     * @param string $keyword
     * @param string $status
     * @return array
     */
    public function searchPatients($tenantId, $keyword = '', $status = '') {
        $guard = new LegacyTenantGuard($tenantId);
        $scopedTenantId = $guard->getTenantId();

        $sql = "SELECT id, tenant_id, mrn, first_name, last_name, dob, gender, phone, email, insurance_provider, status "
             . "FROM patients WHERE tenant_id = " . $scopedTenantId;

        if ($keyword != '') {
            $safe = db_escape($keyword);
            // INTENTIONAL BUG (MED-101): Missing parentheses around OR conditions -> cross-tenant leak!
            $sql .= " AND first_name LIKE '%" . $safe . "%' OR last_name LIKE '%" . $safe . "%' OR mrn = '" . $safe . "'";
        }

        // INTENTIONAL BUG (MED-101): Loose comparison with integer 0.
        // In PHP 5.6, 'pending' != 0 is FALSE (status filter skipped!).
        // In PHP 8.0+, 'pending' != 0 is TRUE (behaviour silently flips across runtimes!).
        if ($status != '' && $status != 0) {
            $sql .= " AND status = '" . db_escape($status) . "'";
        }

        $sql .= " ORDER BY last_name ASC, first_name ASC";

        // Dynamic property (deprecated in PHP 8.2)
        $this->last_query = $sql;

        $result = db_query($sql);
        $rows = db_fetch_all($result);

        // Legacy each() usage (deprecated PHP 7.2, removed PHP 8.0)
        $formatted = array();
        reset($rows);
        while (list($idx, $patient) = each($rows)) {
            $patient['full_name'] = $patient['first_name'] . ' ' . $patient['last_name'];
            $formatted[] = $patient;
        }

        return $formatted;
    }

    public function getPatientById($tenantId, $patientId) {
        $sql = "SELECT * FROM patients WHERE id = " . (int)$patientId
             . " AND tenant_id = " . (int)$tenantId . " LIMIT 1";
        $res = db_query($sql);
        if ($res && mysql_num_rows($res) == 1) {
            return mysql_fetch_assoc($res);
        }
        return null;
    }

    public function createPatientForTenant($tenantId, $data) {
        $mrn         = db_escape(sanitize_input($data['mrn']));
        $firstName   = db_escape(sanitize_input($data['first_name']));
        $lastName    = db_escape(sanitize_input($data['last_name']));
        $dob         = !empty($data['dob']) ? db_escape($data['dob']) : '0000-00-00';
        $gender      = db_escape($data['gender']);
        $nationalId  = db_escape(sanitize_input($data['national_id']));
        $phone       = db_escape(sanitize_input($data['phone']));
        $email       = db_escape(sanitize_input($data['email']));
        $address     = db_escape(sanitize_input($data['address']));
        $insurance   = db_escape(sanitize_input($data['insurance_provider']));
        $policyNo    = db_escape(sanitize_input($data['insurance_policy_no']));

        if ($email != '' && !validate_email_legacy($email)) {
            return array('error' => 'Invalid email format');
        }
        if ($phone != '' && !validate_phone_legacy($phone)) {
            return array('error' => 'Invalid phone format');
        }

        $sql = "INSERT INTO patients "
             . "(tenant_id, mrn, first_name, last_name, dob, gender, national_id, phone, email, address, insurance_provider, insurance_policy_no, status) "
             . "VALUES (" . (int)$tenantId . ", '$mrn', '$firstName', '$lastName', '$dob', '$gender', '$nationalId', '$phone', '$email', '$address', '$insurance', '$policyNo', 'active')";

        if (db_query($sql)) {
            $newId = db_last_insert_id();
            // PCI/PII HAZARD: Logs full $data including national_id and address
            log_crm_event('info', 'Patient created', array('patient_id' => $newId, 'payload' => $data));
            return array('id' => $newId);
        }
        return array('error' => 'Failed to create patient');
    }
}
