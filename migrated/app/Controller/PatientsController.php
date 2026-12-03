<?php
App::uses('AppController', 'Controller');

use MedCare\Repository\PdoPatientRepository;
use MedCare\Service\PatientSearchService;

/**
 * MedCare CRM - Patients Directory Controller (PHP 8.3)
 *
 * PHP 8.3 changes: request keys read with ?? '' (no "Undefined array key" warnings).
 * Strangler-Fig (guide Phase 7): search, status filtering and the summary counts moved to
 * MedCare\Service\PatientSearchService; this controller only handles the request and the view.
 * Inline patient creation still goes through the Patient model (later wave, see ROADMAPS.md).
 */
class PatientsController extends AppController {
    public $uses = array('Patient');

    private ?PatientSearchService $patientSearch = null;

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $message  = '';

        // Handle inline patient creation
        if ($this->request->is('post') && ($this->request->data['action'] ?? '') === 'create_patient') {
            $res = $this->Patient->createPatientForTenant($tenantId, (array) $this->request->data);
            if (isset($res['error'])) {
                $message = 'Error: ' . $res['error'];
            } else {
                $message = 'Patient created with ID #' . $res['id'];
            }
        }

        $keyword = (string) ($this->request->query['q'] ?? '');
        $status  = (string) ($this->request->query['status'] ?? '');

        try {
            $result = $this->patientSearchService()->search($tenantId, $keyword, $status);
        } catch (PDOException $e) {
            // Details go to the PHP error log only; never show DB errors in the browser.
            error_log('[DB ERROR] Patient search failed: ' . $e->getMessage());
            $result  = array('patients' => array(), 'total' => 0, 'active_count' => 0, 'pending_count' => 0);
            $message = 'Error: patient search is temporarily unavailable.';
        }

        $this->set(array(
            'tenantId'     => $tenantId,
            'message'      => $message,
            'keyword'      => $keyword,
            'status'       => $status,
            'result'       => $result,
            'patients'     => $result['patients'],
            'activeCount'  => $result['active_count'],
            'pendingCount' => $result['pending_count'],
        ));
    }

    /**
     * Built on the shared LegacyDb PDO connection; protected so it is not routable as an action.
     */
    protected function patientSearchService(): PatientSearchService {
        return $this->patientSearch ??= new PatientSearchService(new PdoPatientRepository(db_connection()));
    }
}
