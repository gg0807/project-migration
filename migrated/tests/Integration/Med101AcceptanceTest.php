<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use Patient;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * MED-101 acceptance criteria against Patient::searchPatients() on PHP 8.3 + PDO.
 */
final class Med101AcceptanceTest extends DatabaseTestCase
{
    private const SUNRISE = 1;
    private const HARBOR  = 2;

    private function patients(): Patient
    {
        /** @var Patient $model */
        $model = self::model('Patient');
        return $model;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return list<string>
     */
    private static function mrns(array $rows): array
    {
        return array_map(static fn (array $row): string => (string) $row['mrn'], $rows);
    }

    public function testKeywordSearchNeverLeaksAnotherTenant(): void
    {
        $rows = $this->patients()->searchPatients(self::SUNRISE, 'Chua', '');

        $this->assertSame(['MRN-1001'], self::mrns($rows), 'Sunrise must not see Harborview MRN-2001');
        $this->assertSame('Daniel Chua', $rows[0]['full_name']);
    }

    public function testOtherTenantOnlySeesItsOwnChua(): void
    {
        $this->assertSame(['MRN-2001'], self::mrns($this->patients()->searchPatients(self::HARBOR, 'Chua', '')));
    }

    public function testMrnExactMatchStaysTenantScoped(): void
    {
        $this->assertSame([], $this->patients()->searchPatients(self::SUNRISE, 'MRN-2001', ''));
        $this->assertSame(['MRN-1001'], self::mrns($this->patients()->searchPatients(self::SUNRISE, 'MRN-1001', '')));
    }

    public function testPendingFilterReturnsOnlyPendingPatients(): void
    {
        $this->assertSame(['MRN-1003'], self::mrns($this->patients()->searchPatients(self::SUNRISE, '', 'pending')));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allStatusesProvider(): array
    {
        return ['empty string' => [''], 'legacy bookmark 0' => ['0']];
    }

    #[DataProvider('allStatusesProvider')]
    public function testEmptyAndZeroStatusReturnAllTenantPatientsAlphabetically(string $status): void
    {
        $rows = $this->patients()->searchPatients(self::SUNRISE, '', $status);

        $expected = self::pdo()
            ->query('SELECT mrn FROM patients WHERE tenant_id = ' . self::SUNRISE . ' ORDER BY last_name ASC, first_name ASC')
            ->fetchAll(\PDO::FETCH_COLUMN);

        $this->assertSame($expected, self::mrns($rows));
        foreach (['MRN-1001', 'MRN-1002', 'MRN-1003', 'MRN-1004'] as $seedMrn) {
            $this->assertContains($seedMrn, self::mrns($rows));
        }
        foreach ($rows as $row) {
            $this->assertSame(self::SUNRISE, (int) $row['tenant_id']);
        }
    }

    public function testSqlInjectionPayloadIsTreatedAsData(): void
    {
        $this->assertSame([], $this->patients()->searchPatients(self::SUNRISE, "' OR '1'='1", ''));
        $this->assertSame([], $this->patients()->searchPatients(self::SUNRISE, '', "pending' OR '1'='1"));
    }

    public function testBuiltQueryUsesPlaceholdersAndParenthesisedOr(): void
    {
        $model = $this->patients();
        $model->searchPatients(self::SUNRISE, 'Chua', 'active');

        $sql = (string) $model->getLastQuery();
        $this->assertStringContainsString('WHERE tenant_id = :tenant_id AND (first_name LIKE :kw_first OR last_name LIKE :kw_last OR mrn = :kw_mrn)', $sql);
        $this->assertStringContainsString('ORDER BY last_name ASC, first_name ASC', $sql);
        $this->assertStringNotContainsString('Chua', $sql);
    }
}
