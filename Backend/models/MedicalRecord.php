<?php

declare(strict_types=1);

class MedicalRecord
{
    public function __construct(private PDO $db)
    {
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM medical_records WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);

        return $record === false ? null : $record;
    }

    public function findByPatientId(int $patientId): array
    {
        $statement = $this->db->prepare(
            'SELECT * FROM medical_records WHERE patient_id = :patient_id ORDER BY record_date DESC, id DESC'
        );
        $statement->execute(['patient_id' => $patientId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(array $data): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO medical_records (patient_id, doctor_id, record_date, diagnosis, treatment, notes)
             VALUES (:patient_id, :doctor_id, :record_date, :diagnosis, :treatment, :notes)'
        );
        $statement->execute([
            'patient_id' => $data['patient_id'],
            'doctor_id' => $data['doctor_id'] ?? null,
            'record_date' => $data['record_date'],
            'diagnosis' => $data['diagnosis'] ?? null,
            'treatment' => $data['treatment'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $statement = $this->db->prepare(
            'UPDATE medical_records
             SET patient_id = :patient_id, doctor_id = :doctor_id, record_date = :record_date,
                 diagnosis = :diagnosis, treatment = :treatment, notes = :notes
             WHERE id = :id'
        );

        return $statement->execute([
            'id' => $id,
            'patient_id' => $data['patient_id'],
            'doctor_id' => $data['doctor_id'] ?? null,
            'record_date' => $data['record_date'],
            'diagnosis' => $data['diagnosis'] ?? null,
            'treatment' => $data['treatment'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    public function delete(int $id): bool
    {
        $statement = $this->db->prepare('DELETE FROM medical_records WHERE id = :id');

        return $statement->execute(['id' => $id]);
    }
}