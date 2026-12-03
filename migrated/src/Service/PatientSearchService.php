<?php

declare(strict_types=1);

namespace MedCare\Service;

use InvalidArgumentException;
use MedCare\Repository\PatientRepositoryInterface;

/**
 * Patient directory search for one clinic: filtering rules and summary counts.
 *
 * Extracted from PatientsController::index() and Patient::searchPatients() (guide Phase 7).
 * Pure PHP: no CakePHP, superglobals, session or HTML, so it is unit-testable without a database.
 */
final class PatientSearchService
{
    public function __construct(private readonly PatientRepositoryInterface $patients)
    {
    }

    /**
     * @return array{patients: list<array<string, mixed>>, total: int, active_count: int, pending_count: int}
     * @throws InvalidArgumentException when $tenantId is not a positive id
     */
    public function search(int $tenantId, string $keyword = '', string $status = ''): array
    {
        if ($tenantId <= 0) {
            throw new InvalidArgumentException('A valid tenant id is required to search patients.');
        }

        $patients = $this->patients->searchByTenant($tenantId, trim($keyword), self::normaliseStatus($status));

        $activeCount  = 0;
        $pendingCount = 0;
        foreach ($patients as $patient) {
            $patientStatus = (string) ($patient['status'] ?? '');
            if ($patientStatus === 'active') {
                $activeCount++;
            } elseif ($patientStatus === 'pending') {
                $pendingCount++;
            }
        }

        return [
            'patients'      => $patients,
            'total'         => count($patients),
            'active_count'  => $activeCount,
            'pending_count' => $pendingCount,
        ];
    }

    /**
     * MED-101: '' (no filter) and '0' (legacy ?status=0 bookmarks) both mean "all statuses".
     */
    public static function normaliseStatus(string $status): ?string
    {
        return ($status === '' || $status === '0') ? null : $status;
    }
}
