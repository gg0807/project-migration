<?php
App::uses('AppController', 'Controller');

/**
 * MedCare CRM - Patients Directory Controller (Monolithic Legacy Controller)
 * Used in:
 *  - Phase 2: Request tracing from front controller -> controller -> model -> DB
 *  - Phase 3 & 4: Ticket MED-101 (cross-tenant leak + status=='0' comparison bug)
 *  - Phase 7: Extract business logic from a fat CakePHP controller/model into testable services
 */
class PatientsController extends AppController {
    public $uses = array('Patient');

    public function index() {
        if ($this->requireLogin() !== true) {
            return;
        }

        $tenantId = $this->currentTenantId();
        $message  = '';

        // Handle inline patient creation (mixed controller + validation + view)
        if ($this->request->is('post') && $this->request->data['action'] == 'create_patient') {
            $res = $this->Patient->createPatientForTenant($tenantId, $this->request->data);
            if (isset($res['error'])) {
                $message = 'Error: ' . $res['error'];
            } else {
                $message = 'Patient created with ID #' . $res['id'];
            }
        }

        // Legacy undefined index access (generates PHP 8.x Warning: Undefined array key)
        $keyword = $this->request->query['q'];
        $status  = $this->request->query['status'];

        $patients = $this->Patient->searchPatients($tenantId, $keyword, $status);

        // Inline stats calculation (should be extracted to a service in Phase 7)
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
