<?php

declare(strict_types=1);

namespace MedCare\Tests\Integration;

use Appointment;

/**
 * MED-102 security fix: Appointment::scheduleForTenant() must refuse a patient_id or doctor_id
 * that belongs to another clinic. Seed data: tenant 1 = Sunrise (patient 1, doctor 2),
 * tenant 2 = Harborview (patient 5, doctor 5). Created appointments are deleted in tearDown().
 */
final class AppointmentSchedulingTest extends DatabaseTestCase
{
    private const SUNRISE = 1;
    private const SUNRISE_PATIENT = 1;
    private const SUNRISE_DOCTOR = 2;
    private const HARBOR_PATIENT = 5;
    private const HARBOR_DOCTOR = 5;

    private int $maxAppointmentId = 0;

    protected function setUp(): void
    {
        $this->maxAppointmentId = (int) self::pdo()->query('SELECT COALESCE(MAX(id), 0) FROM appointments')->fetchColumn();
    }

    protected function tearDown(): void
    {
        self::pdo()->prepare('DELETE FROM appointments WHERE id > :id')->execute([':id' => $this->maxAppointmentId]);
    }

    private function appointments(): Appointment
    {
        /** @var Appointment $model */
        $model = self::model('Appointment');
        return $model;
    }

    private function newAppointmentCount(): int
    {
        $stmt = self::pdo()->prepare('SELECT COUNT(*) FROM appointments WHERE id > :id');
        $stmt->execute([':id' => $this->maxAppointmentId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, mixed>
     */
    private static function form(int $patientId, int $doctorId): array
    {
        return [
            'action'           => 'schedule',
            'patient_id'       => (string) $patientId,
            'doctor_id'        => (string) $doctorId,
            'appointment_date' => '2026-12-20 10:00:00',
            'visit_type'       => 'follow_up',
            'chief_complaint'  => 'Synthetic follow-up visit',
            'consultation_fee' => '60.00',
        ];
    }

    public function testOtherClinicsPatientIsRejected(): void
    {
        $result = $this->appointments()->scheduleForTenant(self::SUNRISE, self::form(self::HARBOR_PATIENT, self::SUNRISE_DOCTOR));

        $this->assertSame(['error' => 'Patient or doctor does not belong to this clinic'], $result);
        $this->assertSame(0, $this->newAppointmentCount());
    }

    public function testOtherClinicsDoctorIsRejected(): void
    {
        $result = $this->appointments()->scheduleForTenant(self::SUNRISE, self::form(self::SUNRISE_PATIENT, self::HARBOR_DOCTOR));

        $this->assertSame(['error' => 'Patient or doctor does not belong to this clinic'], $result);
        $this->assertSame(0, $this->newAppointmentCount());
    }

    public function testMissingIdsAreRejected(): void
    {
        $result = $this->appointments()->scheduleForTenant(self::SUNRISE, ['action' => 'schedule']);

        $this->assertSame(['error' => 'Patient or doctor does not belong to this clinic'], $result);
        $this->assertSame(0, $this->newAppointmentCount());
    }

    public function testOwnPatientAndDoctorAreScheduled(): void
    {
        $result = $this->appointments()->scheduleForTenant(self::SUNRISE, self::form(self::SUNRISE_PATIENT, self::SUNRISE_DOCTOR));

        $this->assertArrayHasKey('id', $result);
        $row = self::pdo()->query('SELECT tenant_id, patient_id, doctor_id, status, visit_type, consultation_fee FROM appointments WHERE id = ' . (int) $result['id'])->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame(
            ['tenant_id' => 1, 'patient_id' => 1, 'doctor_id' => 2, 'status' => 'scheduled', 'visit_type' => 'follow_up', 'consultation_fee' => '60.00'],
            $row
        );
    }
}
