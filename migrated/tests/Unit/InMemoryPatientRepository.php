<?php

declare(strict_types=1);

namespace MedCare\Tests\Unit;

use MedCare\Repository\PatientRepositoryInterface;

/**
 * Test double: keeps patients in memory and records every searchByTenant() call,
 * so PatientSearchService can be tested without a database.
 */
final class InMemoryPatientRepository implements PatientRepositoryInterface
{
    /** @var list<array{tenantId: int, keyword: string, status: ?string}> */
    public array $searchCalls = [];

    /** @var list<array<string, mixed>> */
    private array $rows;

    private int $nextId;

    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(array $rows = [])
    {
        $this->rows = $rows;
        $this->nextId = 1 + max([0, ...array_map(static fn (array $row): int => (int) $row['id'], $rows)]);
    }

    public function searchByTenant(int $tenantId, string $keyword = '', ?string $status = null): array
    {
        $this->searchCalls[] = ['tenantId' => $tenantId, 'keyword' => $keyword, 'status' => $status];

        $matches = array_values(array_filter(
            $this->rows,
            static function (array $row) use ($tenantId, $keyword, $status): bool {
                if ((int) $row['tenant_id'] !== $tenantId) {
                    return false;
                }
                if ($keyword !== ''
                    && stripos((string) $row['first_name'], $keyword) === false
                    && stripos((string) $row['last_name'], $keyword) === false
                    && (string) $row['mrn'] !== $keyword
                ) {
                    return false;
                }
                return $status === null || $row['status'] === $status;
            }
        ));

        usort($matches, static fn (array $a, array $b): int => [$a['last_name'], $a['first_name']] <=> [$b['last_name'], $b['first_name']]);

        return array_map(static function (array $row): array {
            $row['full_name'] = $row['first_name'] . ' ' . $row['last_name'];
            return $row;
        }, $matches);
    }

    public function findByIdForTenant(int $tenantId, int $patientId): ?array
    {
        foreach ($this->rows as $row) {
            if ((int) $row['id'] === $patientId && (int) $row['tenant_id'] === $tenantId) {
                return $row;
            }
        }
        return null;
    }

    public function createForTenant(int $tenantId, array $data): int
    {
        $id = $this->nextId++;
        $this->rows[] = ['id' => $id, 'tenant_id' => $tenantId, 'status' => 'active'] + $data;
        return $id;
    }
}
