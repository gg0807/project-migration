<?php

declare(strict_types=1);

namespace MedCare\Repository;

use PDO;

/**
 * PDO implementation of PatientRepositoryInterface.
 *
 * Extracted from app/Model/Patient.php (Strangler-Fig step, guide Phase 7). The SQL is the same
 * MED-101-fixed SQL the model ran: tenant_id is always bound, and the keyword OR branches are
 * wrapped in parentheses so they can never escape the tenant condition.
 *
 * Errors surface as PDOException (ConnectionFactory sets ERRMODE_EXCEPTION).
 */
final class PdoPatientRepository implements PatientRepositoryInterface
{
    private const SEARCH_COLUMNS = 'id, tenant_id, mrn, first_name, last_name, dob, gender, phone, email, insurance_provider, status';

    private const ALL_COLUMNS = 'id, tenant_id, mrn, first_name, last_name, dob, gender, national_id, phone, email, address, '
        . 'insurance_provider, insurance_policy_no, status, created_at, updated_at';

    /** Last SQL built by searchByTenant() (placeholders only, never values). */
    private ?string $lastQuery = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function searchByTenant(int $tenantId, string $keyword = '', ?string $status = null): array
    {
        $sql = 'SELECT ' . self::SEARCH_COLUMNS . ' FROM patients WHERE tenant_id = :tenant_id';
        $params = [':tenant_id' => $tenantId];

        if ($keyword !== '') {
            // MED-101: parentheses keep tenant_id applied to every OR branch.
            // Native prepares cannot reuse a named placeholder, hence three names.
            $sql .= ' AND (first_name LIKE :kw_first OR last_name LIKE :kw_last OR mrn = :kw_mrn)';
            $params[':kw_first'] = '%' . $keyword . '%';
            $params[':kw_last']  = '%' . $keyword . '%';
            $params[':kw_mrn']   = $keyword;
        }

        if ($status !== null) {
            $sql .= ' AND status = :status';
            $params[':status'] = $status;
        }

        $sql .= ' ORDER BY last_name ASC, first_name ASC';
        $this->lastQuery = $sql;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $patients = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['full_name'] = $row['first_name'] . ' ' . $row['last_name'];
            $patients[] = $row;
        }

        return $patients;
    }

    public function findByIdForTenant(int $tenantId, int $patientId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::ALL_COLUMNS . ' FROM patients WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $stmt->execute([':id' => $patientId, ':tenant_id' => $tenantId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function createForTenant(int $tenantId, array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO patients '
            . '(tenant_id, mrn, first_name, last_name, dob, gender, national_id, phone, email, address, insurance_provider, insurance_policy_no, status) '
            . 'VALUES (:tenant_id, :mrn, :first_name, :last_name, :dob, :gender, :national_id, :phone, :email, :address, '
            . ":insurance_provider, :insurance_policy_no, 'active')"
        );

        $stmt->execute([
            ':tenant_id'           => $tenantId,
            ':mrn'                 => (string) ($data['mrn'] ?? ''),
            ':first_name'          => (string) ($data['first_name'] ?? ''),
            ':last_name'           => (string) ($data['last_name'] ?? ''),
            ':dob'                 => self::nullableString($data['dob'] ?? null),
            ':gender'              => (string) ($data['gender'] ?? 'O'),
            ':national_id'         => self::nullableString($data['national_id'] ?? null),
            ':phone'               => self::nullableString($data['phone'] ?? null),
            ':email'               => self::nullableString($data['email'] ?? null),
            ':address'             => self::nullableString($data['address'] ?? null),
            ':insurance_provider'  => self::nullableString($data['insurance_provider'] ?? null),
            ':insurance_policy_no' => self::nullableString($data['insurance_policy_no'] ?? null),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function getLastQuery(): ?string
    {
        return $this->lastQuery;
    }

    /**
     * null stays null; everything else is cast to string ('' is kept, as the legacy model stored it).
     */
    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
