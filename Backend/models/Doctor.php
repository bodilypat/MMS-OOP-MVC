<?php

declare(strict_types=1);

class Doctor
{
	public function __construct(private PDO $db)
	{
	}

	/** @return array<int, array<string, mixed>> */
	public function all(): array
	{
		$statement = $this->db->query(
			'SELECT id, name, specialization, phone, email, license_number FROM doctors ORDER BY name'
		);

		return $statement->fetchAll(PDO::FETCH_ASSOC);
	}

	/** @return array<string, mixed>|null */
	public function find(int $id): ?array
	{
		$statement = $this->db->prepare(
			'SELECT id, name, specialization, phone, email, license_number FROM doctors WHERE id = :id'
		);
		$statement->execute(['id' => $id]);
		$doctor = $statement->fetch(PDO::FETCH_ASSOC);

		return $doctor === false ? null : $doctor;
	}

	/** @param array{name: string, specialization: string, phone?: ?string, email?: ?string, license_number: string} $data */
	public function create(array $data): int
	{
		$statement = $this->db->prepare(
			'INSERT INTO doctors (name, specialization, phone, email, license_number) '
			. 'VALUES (:name, :specialization, :phone, :email, :license_number)'
		);
		$statement->execute([
			'name' => $data['name'],
			'specialization' => $data['specialization'],
			'phone' => $data['phone'] ?? null,
			'email' => $data['email'] ?? null,
			'license_number' => $data['license_number'],
		]);

		return (int) $this->db->lastInsertId();
	}

	/** @param array{name: string, specialization: string, phone?: ?string, email?: ?string, license_number: string} $data */
	public function update(int $id, array $data): bool
	{
		$statement = $this->db->prepare(
			'UPDATE doctors SET name = :name, specialization = :specialization, '
			. 'phone = :phone, email = :email, license_number = :license_number WHERE id = :id'
		);

		return $statement->execute([
			'id' => $id,
			'name' => $data['name'],
			'specialization' => $data['specialization'],
			'phone' => $data['phone'] ?? null,
			'email' => $data['email'] ?? null,
			'license_number' => $data['license_number'],
		]);
	}

	public function delete(int $id): bool
	{
		$statement = $this->db->prepare('DELETE FROM doctors WHERE id = :id');

		return $statement->execute(['id' => $id]);
	}
}
