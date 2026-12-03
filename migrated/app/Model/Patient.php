<?php
App::uses('AppModel', 'Model');

use MedCare\Repository\PdoPatientRepository;
use MedCare\Service\PatientSearchService;

/**
 * Patient Model (PHP 8.3)
 *
 * Changes from the PHP 5.6 version:
 *  - Declared properties only (dynamic properties are deprecated in PHP 8.2)
 *  - each() loop -> foreach
 *  - mysql_* / db_escape() interpolation -> PDO prepared statements
 *  - MED-101: OR search conditions are parenthesised so tenant_id always applies
 *  - MED-101: status filter uses strict string checks ('' and '0' still mean "all statuses")
 *  - Empty DOB stored as NULL (the php8 schema forbids '0000-00-00')
 *  - Logged payloads are redacted by log_crm_event()
 *
 * Strangler-Fig (guide Phase 7): the SQL now lives in MedCare\Repository\PdoPatientRepository.
 * This model is a facade that keeps the legacy contract for remaining callers: database errors
 * are logged and returned as an empty result / null / ['error' => ...] instead of thrown.
 * New code should use MedCare\Service\PatientSearchService directly.
 */
class Patient extends AppModel {
    public $useTable = 'patients';

    private ?PdoPatientRepository $repository = null;

    /**
     * Search patients by keyword and optional status filter (always scoped to $tenantId).
     *
     * @param int    $tenantId
     * @param string $keyword
     * @param string $status
     * @return array<int, array<string, mixed>>
     */
    public function searchPatients($tenantId, $keyword = '', $status = '') {
        $guard = new LegacyTenantGuard((int) $tenantId);

        try {
            return $this->repository()->searchByTenant(
                $guard->getTenantId(),
                (string) ($keyword ?? ''),
                PatientSearchService::normaliseStatus((string) ($status ?? ''))
            );
        } catch (PDOException $e) {
            // SQL text only (placeholders), never the bound values: they may contain PII.
            error_log('[DB ERROR] ' . $e->getMessage() . ' | SQL: ' . $this->getLastQuery());
            return array();
        }
    }

    /**
     * Last SQL statement built by searchPatients() (placeholders only, no values).
     */
    public function getLastQuery(): ?string {
        return $this->repository?->getLastQuery();
    }

    public function getPatientById($tenantId, $patientId) {
        try {
            return $this->repository()->findByIdForTenant((int) $tenantId, (int) $patientId);
        } catch (PDOException $e) {
            error_log('[DB ERROR] getPatientById failed: ' . $e->getMessage());
            return null;
        }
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

        try {
            $newId = $this->repository()->createForTenant((int) $tenantId, array(
                'mrn'                 => $mrn,
                'first_name'          => $firstName,
                'last_name'           => $lastName,
                'dob'                 => $dob,
                'gender'              => $gender,
                'national_id'         => $nationalId,
                'phone'               => $phone,
                'email'               => $email,
                'address'             => $address,
                'insurance_provider'  => $insurance,
                'insurance_policy_no' => $policyNo,
            ));
        } catch (PDOException $e) {
            // Message only: never the submitted values (PII).
            error_log('[DB ERROR] createPatientForTenant failed: ' . $e->getMessage());
            return array('error' => 'Failed to create patient');
        }

        // log_crm_event() redacts national_id, email, phone, address, dob, policy no. before writing
        log_crm_event('info', 'Patient created', array('patient_id' => $newId, 'payload' => $data));
        return array('id' => $newId);
    }

    /**
     * Repository on the shared LegacyDb connection (tests swap it via db_set_connection()).
     */
    private function repository(): PdoPatientRepository {
        return $this->repository ??= new PdoPatientRepository(db_connection());
    }
}
