<?php

declare(strict_types=1);

final class Appointment
{
    public function __construct(private PDO $db)
    {
    }

    public function create(int $patientId, int $providerId, string $appointmentDate, ?string $reason = null): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO appointments (patient_id, provider_id, appointment_date, reason, status)
             VALUES (:patient_id, :provider_id, :appointment_date, :reason, :status)'
        );
        $statement->execute([
            'patient_id' => $patientId,
            'provider_id' => $providerId,
            'appointment_date' => $appointmentDate,
            'reason' => $reason,
            'status' => 'pending',
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM appointments WHERE id = :id');
        $statement->execute(['id' => $id]);
        $appointment = $statement->fetch(PDO::FETCH_ASSOC);

        return $appointment === false ? null : $appointment;
    }

    public function findByPatient(int $patientId): array
    {
        $statement = $this->db->prepare(
            'SELECT * FROM appointments WHERE patient_id = :patient_id ORDER BY appointment_date DESC'
        );
        $statement->execute(['patient_id' => $patientId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByProvider(int $providerId): array
    {
        $statement = $this->db->prepare(
            'SELECT * FROM appointments WHERE provider_id = :provider_id ORDER BY appointment_date DESC'
        );
        $statement->execute(['provider_id' => $providerId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateStatus(int $id, string $status): bool
    {
        $allowedStatuses = ['pending', 'confirmed', 'cancelled', 'completed'];
        if (!in_array($status, $allowedStatuses, true)) {
            throw new InvalidArgumentException('Invalid appointment status.');
        }

        $statement = $this->db->prepare(
            'UPDATE appointments SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $statement->execute(['status' => $status, 'id' => $id]);

        return $statement->rowCount() > 0;
    }

    public function delete(int $id): bool
    {
        $statement = $this->db->prepare('DELETE FROM appointments WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }
}