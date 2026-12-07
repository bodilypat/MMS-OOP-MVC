<?php

declare(strict_types=1);

/** PDO data-access model for prescription records. */
final class Prescription
{
	public function __construct(private PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	}

	/** Insert a prescription and return its generated ID. */
	public function create(array $data): int
	{
		$sql = 'INSERT INTO prescriptions
			(patient_id, doctor_id, medication_name, dosage, frequency, duration,
			 quantity, instructions, prescribed_at, status)
			VALUES (:patient_id, :doctor_id, :medication_name, :dosage, :frequency,
			 :duration, :quantity, :instructions, :prescribed_at, :status)';
		$statement = $this->db->prepare($sql);
		$statement->execute([
			'patient_id' => $data['patient_id'],
			'doctor_id' => $data['doctor_id'],
			'medication_name' => $data['medication_name'],
			'dosage' => $data['dosage'],
			'frequency' => $data['frequency'],
			'duration' => $data['duration'] ?? null,
			'quantity' => $data['quantity'] ?? null,
			'instructions' => $data['instructions'] ?? null,
			'prescribed_at' => $data['prescribed_at'] ?? date('Y-m-d H:i:s'),
			'status' => $data['status'] ?? 'active',
		]);

		return (int) $this->db->lastInsertId();
	}

	public function findById(int $id): ?array
	{
		$statement = $this->db->prepare(
			'SELECT * FROM prescriptions WHERE prescription_id = :id LIMIT 1'
		);
		$statement->execute(['id' => $id]);
		$record = $statement->fetch();

		return $record === false ? null : $record;
	}

	public function findByPatient(int $patientId): array
	{
		$statement = $this->db->prepare(
			'SELECT * FROM prescriptions WHERE patient_id = :patient_id ORDER BY prescribed_at DESC'
		);
		$statement->execute(['patient_id' => $patientId]);

		return $statement->fetchAll();
	}

	public function findByDoctor(int $doctorId): array
	{
		$statement = $this->db->prepare(
			'SELECT * FROM prescriptions WHERE doctor_id = :doctor_id ORDER BY prescribed_at DESC'
		);
		$statement->execute(['doctor_id' => $doctorId]);

		return $statement->fetchAll();
	}

	/** Update provided editable fields; returns whether a row was changed. */
	public function update(int $id, array $data): bool
	{
		$allowed = [
			'medication_name', 'dosage', 'frequency', 'duration',
			'quantity', 'instructions', 'status',
		];
		$assignments = [];
		$parameters = ['id' => $id];

		foreach ($allowed as $field) {
			if (array_key_exists($field, $data)) {
				$assignments[] = $field . ' = :' . $field;
				$parameters[$field] = $data[$field];
			}
		}

		if ($assignments === []) {
			return false;
		}

		$statement = $this->db->prepare(
			'UPDATE prescriptions SET ' . implode(', ', $assignments)
			. ' WHERE prescription_id = :id'
		);
		$statement->execute($parameters);

		return $statement->rowCount() > 0;
	}

	public function delete(int $id): bool
	{
		$statement = $this->db->prepare(
			'DELETE FROM prescriptions WHERE prescription_id = :id'
		);
		$statement->execute(['id' => $id]);

		return $statement->rowCount() > 0;
	}
}
