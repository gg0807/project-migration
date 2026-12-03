<?php

declare(strict_types=1);

namespace MedCare\Repository;

/**
 * Patient persistence, always scoped to one clinic (tenant).
 *
 * Every method takes an explicit $tenantId and must never return or change another tenant's rows
 * (docs/coding-standards.md #3).
 */
interface PatientRepositoryInterface
{
    /**
     * Patients of $tenantId, ordered by last name then first name.
     *
     * @param string      $keyword matched with LIKE against first/last name, or exactly against the MRN; '' = no keyword filter
     * @param string|null $status  exact status to filter on; null = all statuses
     * @return list<array<string, mixed>> rows including a computed 'full_name'
     */
    public function searchByTenant(int $tenantId, string $keyword = '', ?string $status = null): array;

    /**
     * @return array<string, mixed>|null null when the patient does not exist or belongs to another tenant
     */
    public function findByIdForTenant(int $tenantId, int $patientId): ?array;

    /**
     * Inserts an 'active' patient for $tenantId. Input must already be validated by the caller.
     *
     * @param array<string, mixed> $data
     * @return int the new patient id
     */
    public function createForTenant(int $tenantId, array $data): int;
}
