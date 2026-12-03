<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use MedCare\Repository\PdoPatientRepository;
use MedCare\Service\PatientSearchService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PdoPatientRepository and PatientSearchService against the medcare_php8_XX seed data.
 * The create test runs inside a transaction that is rolled back, so no rows are left behind.
 */
final class PdoPatientRepositoryTest extends DatabaseTestCase
{
    private const SUNRISE = 1;
    private const HARBOR  = 2;

    private function repository(): PdoPatientRepository
    {
        return new PdoPatientRepository(self::pdo());
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return list<string>
     */
    private static function mrns(array $rows): array
    {
        return array_values(array_map(static fn (array $row): string => (string) $row['mrn'], $rows));
    }

    public function testKeywordSearchIsTenantScoped(): void
    {
        $rows = $this->repository()->searchByTenant(self::SUNRISE, 'Chua');

        $this->assertSame(['MRN-1001'], self::mrns($rows));
        $this->assertSame('Daniel Chua', $rows[0]['full_name']);
        $this->assertSame(['MRN-2001'], self::mrns($this->repository()->searchByTenant(self::HARBOR, 'Chua')));
        $this->assertSame([], $this->repository()->searchByTenant(self::SUNRISE, 'MRN-2001'));
    }

    public function testStatusFilterAndNullMeansAll(): void
    {
        $this->assertSame(['MRN-1003'], self::mrns($this->repository()->searchByTenant(self::SUNRISE, '', 'pending')));

        $expected = self::pdo()
            ->query('SELECT mrn FROM patients WHERE tenant_id = ' . self::SUNRISE . ' ORDER BY last_name ASC, first_name ASC')
            ->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertSame($expected, self::mrns($this->repository()->searchByTenant(self::SUNRISE, '', null)));
    }

    public function testSqlInjectionPayloadIsTreatedAsData(): void
    {
        $this->assertSame([], $this->repository()->searchByTenant(self::SUNRISE, "' OR '1'='1"));
        $this->assertSame([], $this->repository()->searchByTenant(self::SUNRISE, '', "pending' OR '1'='1"));
    }

    public function testBuiltQueryUsesPlaceholdersAndParenthesisedOr(): void
    {
        $repository = $this->repository();
        $repository->searchByTenant(self::SUNRISE, 'Chua', 'active');

        $sql = (string) $repository->getLastQuery();
        $this->assertStringContainsString('WHERE tenant_id = :tenant_id AND (first_name LIKE :kw_first OR last_name LIKE :kw_last OR mrn = :kw_mrn)', $sql);
        $this->assertStringContainsString('AND status = :status', $sql);
        $this->assertStringContainsString('ORDER BY last_name ASC, first_name ASC', $sql);
        $this->assertStringNotContainsString('Chua', $sql);
    }

    public function testFindByIdNeverCrossesTenants(): void
    {
        $patient = $this->repository()->findByIdForTenant(self::SUNRISE, 1);
        $this->assertNotNull($patient);
        $this->assertSame('MRN-1001', $patient['mrn']);

        $this->assertNull($this->repository()->findByIdForTenant(self::SUNRISE, 5), 'Patient 5 belongs to Harborview');
        $this->assertNull($this->repository()->findByIdForTenant(self::HARBOR, 1), 'Patient 1 belongs to Sunrise');
        $this->assertNull($this->repository()->findByIdForTenant(self::SUNRISE, 999999));
    }

    public function testCreateForTenantInsertsActivePatientWithNullDob(): void
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $repository = $this->repository();
            $id = $repository->createForTenant(self::SUNRISE, [
                'mrn'        => 'MRN-TEST-P7',
                'first_name' => 'Phase',
                'last_name'  => 'Seven',
                'dob'        => null,
                'gender'     => 'O',
            ]);

            $this->assertGreaterThan(0, $id);
            $row = $repository->findByIdForTenant(self::SUNRISE, $id);
            $this->assertNotNull($row);
            $this->assertSame('active', $row['status']);
            $this->assertNull($row['dob']);
            $this->assertNull($repository->findByIdForTenant(self::HARBOR, $id));
        } finally {
            $pdo->rollBack();
        }

        $this->assertNull($this->repository()->findByIdForTenant(self::SUNRISE, $id), 'Rolled back: no test rows left');
    }

    /**
     * The legacy Patient model now delegates to the repository; its contract must not change.
     */
    public function testLegacyModelFacadeKeepsItsContract(): void
    {
        /** @var \Patient $model */
        $model = self::model('Patient');

        $this->assertSame(['error' => 'Invalid email format'], $model->createPatientForTenant(self::SUNRISE, [
            'mrn' => 'MRN-TEST-P7B', 'first_name' => 'Bad', 'last_name' => 'Email', 'email' => 'not-an-email',
        ]));

        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $created = $model->createPatientForTenant(self::SUNRISE, [
                'mrn' => 'MRN-TEST-P7C', 'first_name' => 'Facade', 'last_name' => 'Check', 'gender' => 'F', 'dob' => '',
            ]);
            $this->assertArrayHasKey('id', $created);

            $row = $model->getPatientById(self::SUNRISE, $created['id']);
            $this->assertIsArray($row);
            $this->assertSame('MRN-TEST-P7C', $row['mrn']);
            $this->assertNull($row['dob'], 'Empty DOB is stored as NULL');
            $this->assertNull($model->getPatientById(self::HARBOR, $created['id']));

            // Duplicate MRN in the same tenant: logged, returned as the legacy error array, not thrown.
            $this->assertSame(['error' => 'Failed to create patient'], $model->createPatientForTenant(self::SUNRISE, [
                'mrn' => 'MRN-TEST-P7C', 'first_name' => 'Facade', 'last_name' => 'Duplicate', 'gender' => 'F',
            ]));
        } finally {
            $pdo->rollBack();
        }
    }

    /**
     * @return array<string, array{string, string, list<string>, int, int}>
     */
    public static function serviceCasesProvider(): array
    {
        return [
            'Chua, legacy ?status=0'  => ['Chua', '0', ['MRN-1001'], 1, 0],
            'pending only'            => ['', 'pending', ['MRN-1003'], 0, 1],
            'keyword with whitespace' => ['  Chua  ', '', ['MRN-1001'], 1, 0],
        ];
    }

    /**
     * @param list<string> $expectedMrns
     */
    #[DataProvider('serviceCasesProvider')]
    public function testServiceEndToEnd(string $keyword, string $status, array $expectedMrns, int $active, int $pending): void
    {
        $result = (new PatientSearchService($this->repository()))->search(self::SUNRISE, $keyword, $status);

        $this->assertSame($expectedMrns, self::mrns($result['patients']));
        $this->assertSame(count($expectedMrns), $result['total']);
        $this->assertSame($active, $result['active_count']);
        $this->assertSame($pending, $result['pending_count']);
    }
}
