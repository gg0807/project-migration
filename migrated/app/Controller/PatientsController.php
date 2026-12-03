<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Patients Directory Controller (PHP 8.3)
 *
 * PHP 8.3 changes: request keys read with ?? '' (no "Undefined array key" warnings).
 * Structure is unchanged; extracting the inline stats into a service is a later Strangler-Fig step.
 */
class PatientsController extends AppController {
    public $uses = array('Patient');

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

        $patients = $this->Patient->searchPatients($tenantId, $keyword, $status);

        // Inline stats calculation (unchanged)
        $activeCount  = 0;
        $pendingCount = 0;
        foreach ($patients as $p) {
            if ($p['status'] == 'active') {
                $activeCount++;
            } elseif ($p['status'] == 'pending') {
                $pendingCount++;
            }
        }

        $this->set(compact('tenantId', 'message', 'keyword', 'status', 'patients', 'activeCount', 'pendingCount'));
    }
}
