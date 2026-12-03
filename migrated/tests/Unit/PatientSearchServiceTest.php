<?php

declare(strict_types=1);

namespace MedCare\Tests\Unit;

use InvalidArgumentException;
use MedCare\Service\PatientSearchService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PatientSearchService against an in-memory repository (no database needed).
 * Rows mirror database/seed_php8_tables.sql, plus two extra statuses for the counts.
 */
final class PatientSearchServiceTest extends TestCase
{
    private InMemoryPatientRepository $repository;
    private PatientSearchService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryPatientRepository([
            ['id' => 1, 'tenant_id' => 1, 'mrn' => 'MRN-1001', 'first_name' => 'Daniel',  'last_name' => 'Chua',  'status' => 'active'],
            ['id' => 2, 'tenant_id' => 1, 'mrn' => 'MRN-1002', 'first_name' => 'Siti',    'last_name' => 'Nadia', 'status' => 'active'],
            ['id' => 3, 'tenant_id' => 1, 'mrn' => 'MRN-1003', 'first_name' => 'Raymond', 'last_name' => 'Koh',   'status' => 'pending'],
            ['id' => 4, 'tenant_id' => 1, 'mrn' => 'MRN-1004', 'first_name' => 'Grace',   'last_name' => 'Wong',  'status' => 'inactive'],
            ['id' => 7, 'tenant_id' => 1, 'mrn' => 'MRN-1005', 'first_name' => 'Ahmad',   'last_name' => 'Tan',   'status' => 'archived'],
            ['id' => 5, 'tenant_id' => 2, 'mrn' => 'MRN-2001', 'first_name' => 'Liam',    'last_name' => 'Chua',  'status' => 'active'],
            ['id' => 6, 'tenant_id' => 2, 'mrn' => 'MRN-2002', 'first_name' => 'Farah',   'last_name' => 'Aziz',  'status' => 'pending'],
        ]);
        $this->service = new PatientSearchService($this->repository);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allStatusesProvider(): array
    {
        return ['empty string' => [''], 'legacy bookmark ?status=0' => ['0']];
    }

    #[DataProvider('allStatusesProvider')]
    public function testEmptyAndZeroStatusMeanAllStatuses(string $status): void
    {
        $result = $this->service->search(1, 'Chua', $status);

        $this->assertNull($this->lastSearch()['status']);
        $this->assertSame(['MRN-1001'], self::mrns($result['patients']));
    }

    public function testPendingIsPassedThroughAsAFilter(): void
    {
        $result = $this->service->search(1, '', 'pending');

        $this->assertSame('pending', $this->lastSearch()['status']);
        $this->assertSame(['MRN-1003'], self::mrns($result['patients']));
    }

    public function testKeywordIsTrimmedAndTenantIsPassedThrough(): void
    {
        $this->service->search(2, "  Chua \t", '');

        $this->assertSame(['tenantId' => 2, 'keyword' => 'Chua', 'status' => null], $this->lastSearch());
    }

    public function testResultShapeAndCounts(): void
    {
        $result = $this->service->search(1);

        $this->assertSame(['patients', 'total', 'active_count', 'pending_count'], array_keys($result));
        $this->assertSame(['MRN-1001', 'MRN-1003', 'MRN-1002', 'MRN-1005', 'MRN-1004'], self::mrns($result['patients']));
        $this->assertSame(5, $result['total']);
        $this->assertSame(2, $result['active_count']);
        $this->assertSame(1, $result['pending_count']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function legacyCountCasesProvider(): array
    {
        return [
            'all statuses'    => ['', ''],
            'active filter'   => ['', 'active'],
            'pending filter'  => ['', 'pending'],
            'inactive filter' => ['', 'inactive'],
            'keyword'         => ['Chua', ''],
            'no match'        => ['Nobody', ''],
        ];
    }

    /**
     * The counts must equal what the legacy inline loop in PatientsController::index() computed.
     */
    #[DataProvider('legacyCountCasesProvider')]
    public function testCountsMatchLegacyControllerLoop(string $keyword, string $status): void
    {
        $result = $this->service->search(1, $keyword, $status);

        // Legacy loop (claude-php-migration-capstone/app/Controller/PatientsController.php:39-47)
        $activeCount  = 0;
        $pendingCount = 0;
        foreach ($result['patients'] as $p) {
            if ($p['status'] == 'active') {
                $activeCount++;
            } elseif ($p['status'] == 'pending') {
                $pendingCount++;
            }
        }

        $this->assertSame($activeCount, $result['active_count']);
        $this->assertSame($pendingCount, $result['pending_count']);
        $this->assertSame(count($result['patients']), $result['total']);
    }

    public function testNeverReturnsAnotherTenantsPatients(): void
    {
        foreach ($this->service->search(1, 'Chua')['patients'] as $patient) {
            $this->assertSame(1, $patient['tenant_id']);
        }
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidTenantProvider(): array
    {
        return ['zero (no tenant in session)' => [0], 'negative' => [-1]];
    }

    #[DataProvider('invalidTenantProvider')]
    public function testInvalidTenantIsRejectedBeforeQuerying(int $tenantId): void
    {
        try {
            $this->service->search($tenantId, 'Chua');
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('tenant', $e->getMessage());
        }

        $this->assertSame([], $this->repository->searchCalls, 'The repository must not be queried without a tenant');
    }

    public function testNormaliseStatus(): void
    {
        $this->assertNull(PatientSearchService::normaliseStatus(''));
        $this->assertNull(PatientSearchService::normaliseStatus('0'));
        $this->assertSame('pending', PatientSearchService::normaliseStatus('pending'));
        $this->assertSame('00', PatientSearchService::normaliseStatus('00'), 'Only the exact legacy bookmark value 0 means all');
    }

    /**
     * @return array{tenantId: int, keyword: string, status: ?string}
     */
    private function lastSearch(): array
    {
        $this->assertNotEmpty($this->repository->searchCalls, 'searchByTenant() was not called');
        return $this->repository->searchCalls[array_key_last($this->repository->searchCalls)];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<string>
     */
    private static function mrns(array $rows): array
    {
        return array_map(static fn (array $row): string => (string) $row['mrn'], $rows);
    }
}
