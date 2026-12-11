<?php
/**
 * OOP-MVC Medical Management System
 * controller/PrescriptionController.php
 * Handles CRUD operations for prescriptions in the medical management system.
 */
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use PDOException;

/** Prescription API controller. Authentication middleware must set $_SESSION['user']. */
final class PrescriptionController
{
	private const READ_ROLES = ['clinician', 'pharmacist', 'admin', 'patient'];
	private const WRITE_ROLES = ['clinician', 'pharmacist', 'admin'];

	public function __construct(private readonly PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	}

	public function index(): never
	{
		$user = $this->authenticatedUser();
		$this->authorize($user, self::READ_ROLES);
		$patientId = $user['role'] === 'patient'
			? $user['id']
			: filter_input(INPUT_GET, 'patient_id', FILTER_VALIDATE_INT);
		if (!$patientId || $patientId < 1) {
			$this->respond(['error' => 'A valid patient_id is required'], 422);
		}

		try {
			$statement = $this->db->prepare(
				'SELECT id, patient_id, prescriber_id, medication_name, dosage, frequency,
						instructions, start_date, end_date, status, created_at, updated_at
				 FROM prescriptions WHERE patient_id = :patient_id ORDER BY created_at DESC'
			);
			$statement->execute(['patient_id' => $patientId]);
			$this->respond(['data' => $statement->fetchAll()]);
		} catch (PDOException) {
			$this->respond(['error' => 'Unable to retrieve prescriptions'], 500);
		}
	}

	public function show(int $id): never
	{
		$user = $this->authenticatedUser();
		$this->authorize($user, self::READ_ROLES);
		try {
			$statement = $this->db->prepare(
				'SELECT id, patient_id, prescriber_id, medication_name, dosage, frequency,
						instructions, start_date, end_date, status, created_at, updated_at
				 FROM prescriptions WHERE id = :id'
			);
			$statement->execute(['id' => $id]);
			$prescription = $statement->fetch();
			if (!$prescription) {
				$this->respond(['error' => 'Prescription not found'], 404);
			}
			if ($user['role'] === 'patient' && (int) $prescription['patient_id'] !== $user['id']) {
				$this->respond(['error' => 'Forbidden'], 403);
			}
			$this->respond(['data' => $prescription]);
		} catch (PDOException) {
			$this->respond(['error' => 'Unable to retrieve prescription'], 500);
		}
	}

	public function store(): never
	{
		$user = $this->authenticatedUser();
		$this->authorize($user, self::WRITE_ROLES);
		$data = $this->requestData();
		$errors = $this->validate($data, true);
		if ($errors !== []) {
			$this->respond(['error' => 'Validation failed', 'details' => $errors], 422);
		}

		try {
			$statement = $this->db->prepare(
				'INSERT INTO prescriptions
					(patient_id, prescriber_id, medication_name, dosage, frequency, instructions,
					 start_date, end_date, status, created_at, updated_at)
				 VALUES (:patient_id, :prescriber_id, :medication_name, :dosage, :frequency, :instructions,
						 :start_date, :end_date, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
			);
			$statement->execute([
				'patient_id' => (int) $data['patient_id'],
				'prescriber_id' => $user['id'],
				'medication_name' => trim($data['medication_name']),
				'dosage' => trim($data['dosage']),
				'frequency' => trim($data['frequency']),
				'instructions' => isset($data['instructions']) ? trim($data['instructions']) : null,
				'start_date' => $data['start_date'],
				'end_date' => ($data['end_date'] ?? '') !== '' ? $data['end_date'] : null,
				'status' => $data['status'] ?? 'active',
			]);
			$this->respond(['message' => 'Prescription created', 'id' => (int) $this->db->lastInsertId()], 201);
		} catch (PDOException) {
			$this->respond(['error' => 'Unable to create prescription'], 500);
		}
	}

	public function update(int $id): never
	{
		$user = $this->authenticatedUser();
		$this->authorize($user, self::WRITE_ROLES);
		$data = $this->requestData();
		$errors = $this->validate($data, false);
		if ($errors !== []) {
			$this->respond(['error' => 'Validation failed', 'details' => $errors], 422);
		}

		$editable = ['medication_name', 'dosage', 'frequency', 'instructions', 'start_date', 'end_date', 'status'];
		$assignments = [];
		$parameters = ['id' => $id];
		foreach ($editable as $field) {
			if (array_key_exists($field, $data)) {
				$assignments[] = "$field = :$field";
				$parameters[$field] = in_array($field, ['medication_name', 'dosage', 'frequency', 'instructions'], true)
					? trim((string) $data[$field])
					: ($field === 'end_date' && $data[$field] === '' ? null : $data[$field]);
			}
		}
		if ($assignments === []) {
			$this->respond(['error' => 'No editable fields supplied'], 422);
		}
		$assignments[] = 'updated_at = CURRENT_TIMESTAMP';

		try {
			$statement = $this->db->prepare(
				'UPDATE prescriptions SET ' . implode(', ', $assignments) . ' WHERE id = :id'
			);
			$statement->execute($parameters);
			if ($statement->rowCount() === 0 && !$this->prescriptionExists($id)) {
				$this->respond(['error' => 'Prescription not found'], 404);
			}
			$this->respond(['message' => 'Prescription updated']);
		} catch (PDOException) {
			$this->respond(['error' => 'Unable to update prescription'], 500);
		}
	}

	/** Deletion is restricted to administrators to support clinical record retention. */
	public function destroy(int $id): never
	{
		$this->authorize($this->authenticatedUser(), ['admin']);
		try {
			$statement = $this->db->prepare('DELETE FROM prescriptions WHERE id = :id');
			$statement->execute(['id' => $id]);
			if ($statement->rowCount() === 0) {
				$this->respond(['error' => 'Prescription not found'], 404);
			}
			$this->respond(['message' => 'Prescription deleted']);
		} catch (PDOException) {
			$this->respond(['error' => 'Unable to delete prescription'], 500);
		}
	}

	private function authenticatedUser(): array
	{
		$user = $_SESSION['user'] ?? null;
		if (!is_array($user) || !isset($user['id'], $user['role']) || !is_numeric($user['id'])) {
			$this->respond(['error' => 'Unauthenticated'], 401);
		}
		return ['id' => (int) $user['id'], 'role' => (string) $user['role']];
	}

	private function authorize(array $user, array $roles): void
	{
		if (!in_array($user['role'], $roles, true)) {
			$this->respond(['error' => 'Forbidden'], 403);
		}
	}

	private function requestData(): array
	{
		$data = json_decode(file_get_contents('php://input') ?: '', true);
		if (!is_array($data)) {
			$this->respond(['error' => 'Request body must be valid JSON'], 400);
		}
		return $data;
	}

	private function validate(array $data, bool $creating): array
	{
		$errors = [];
		foreach (['medication_name', 'dosage', 'frequency', 'start_date'] as $field) {
			if ($creating && (!isset($data[$field]) || trim((string) $data[$field]) === '')) {
				$errors[$field] = 'This field is required';
			}
		}
		if ($creating && (!isset($data['patient_id']) || filter_var($data['patient_id'], FILTER_VALIDATE_INT) === false || (int) $data['patient_id'] < 1)) {
			$errors['patient_id'] = 'Must be a positive integer';
		}
		foreach (['medication_name' => 200, 'dosage' => 120, 'frequency' => 120, 'instructions' => 2000] as $field => $limit) {
			if (isset($data[$field]) && (!is_string($data[$field]) || mb_strlen($data[$field]) > $limit)) {
				$errors[$field] = "Must be text no longer than $limit characters";
			}
		}
		foreach (['start_date', 'end_date'] as $field) {
			if (isset($data[$field]) && $data[$field] !== '' && !$this->isValidDate((string) $data[$field])) {
				$errors[$field] = 'Must use YYYY-MM-DD format';
			}
		}
		if (isset($data['status']) && !in_array($data['status'], ['active', 'completed', 'cancelled'], true)) {
			$errors['status'] = 'Must be active, completed, or cancelled';
		}
		return $errors;
	}

	private function isValidDate(string $value): bool
	{
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		return $date !== false && $date->format('Y-m-d') === $value;
	}

	private function prescriptionExists(int $id): bool
	{
		$statement = $this->db->prepare('SELECT 1 FROM prescriptions WHERE id = :id');
		$statement->execute(['id' => $id]);
		return (bool) $statement->fetchColumn();
	}

	private function respond(array $payload, int $status = 200): never
	{
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		exit;
	}
}
