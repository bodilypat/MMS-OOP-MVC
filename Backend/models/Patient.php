<?php

declare(strict_types=1);

/** PDO-backed model for managing patient records. */
final class Patient
{
	private PDO $db;

	private const FIELDS = [
		'first_name',
		'last_name',
		'date_of_birth',
		'gender',
		'phone',
		'email',
		'address',
		'emergency_contact_name',
		'emergency_contact_phone',
	];

	public function __construct(PDO $db)
	{
		$this->db = $db;
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	}

	/** Create a patient and return the generated ID. */
	public function create(array $data): int
	{
		$record = $this->validatedFields($data);
		foreach (['first_name', 'last_name'] as $required) {
			if (!isset($record[$required]) || trim((string) $record[$required]) === '') {
				throw new InvalidArgumentException($required . ' is required.');
			}
		}

		$columns = array_keys($record);
		$placeholders = array_map(static fn (string $field): string => ':' . $field, $columns);
		$sql = 'INSERT INTO patients (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')';
		$this->db->prepare($sql)->execute($record);

		return (int) $this->db->lastInsertId();
	}

	/** Return a patient by ID, or null when it does not exist. */
	public function findById(int $id): ?array
	{
		$statement = $this->db->prepare('SELECT * FROM patients WHERE id = :id');
		$statement->execute(['id' => $id]);
		$patient = $statement->fetch();

		return $patient === false ? null : $patient;
	}

	/** Return a page of patients, newest first. */
	public function all(int $limit = 50, int $offset = 0): array
	{
		$statement = $this->db->prepare(
			'SELECT * FROM patients ORDER BY id DESC LIMIT :limit OFFSET :offset'
		);
		$statement->bindValue(':limit', max(1, min($limit, 200)), PDO::PARAM_INT);
		$statement->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
		$statement->execute();

		return $statement->fetchAll();
	}

	/** Update supplied fields; returns false if the patient is absent. */
	public function update(int $id, array $data): bool
	{
		$record = $this->validatedFields($data);
		if ($record === []) {
			throw new InvalidArgumentException('At least one patient field is required.');
		}

		$assignments = [];
		foreach ($record as $field => $value) {
			$assignments[] = $field . ' = :' . $field;
		}
		$record['id'] = $id;
		$statement = $this->db->prepare(
			'UPDATE patients SET ' . implode(', ', $assignments) . ' WHERE id = :id'
		);
		$statement->execute($record);

		return $statement->rowCount() > 0 || $this->findById($id) !== null;
	}

	public function delete(int $id): bool
	{
		$statement = $this->db->prepare('DELETE FROM patients WHERE id = :id');
		$statement->execute(['id' => $id]);

		return $statement->rowCount() > 0;
	}

	private function validatedFields(array $data): array
	{
		$unknown = array_diff(array_keys($data), self::FIELDS);
		if ($unknown !== []) {
			throw new InvalidArgumentException('Unsupported patient field: ' . reset($unknown));
		}

		if (isset($data['email']) && $data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
			throw new InvalidArgumentException('Invalid email address.');
		}

		if (isset($data['date_of_birth']) && $data['date_of_birth'] !== '') {
			$date = DateTime::createFromFormat('!Y-m-d', (string) $data['date_of_birth']);
			if ($date === false || $date->format('Y-m-d') !== $data['date_of_birth']) {
				throw new InvalidArgumentException('date_of_birth must use YYYY-MM-DD format.');
			}
		}

		return $data;
	}
}
