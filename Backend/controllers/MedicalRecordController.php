<?php

/*
 * OOP-MVC Medical Management System
 * MedicalRecordController.php
 * Handles CRUD operations for medical records in the medical management system.
 */

namespace App\Controllers;

use PDO;
use PDOException;

/**
 * Medical-record API controller. Authentication middleware must pass a trusted
 * actor array: ['id' => int, 'role' => 'patient'|'clinician'|'admin'].
 */
final class MedicalRecordController
{
	private const FIELDS = ['diagnosis', 'notes', 'treatment'];

	public function __construct(private PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	}

	/** List records visible to the authenticated actor. */
	public function index(array $actor, int $limit = 50, int $offset = 0): array
	{
		if (!$this->validActor($actor)) {
			return $this->reply(401, ['error' => 'Authentication required.']);
		}

		[$scope, $params] = $this->scope($actor);
		try {
			$stmt = $this->db->prepare(
				"SELECT id, patient_id, clinician_id, diagnosis, notes, treatment, created_at, updated_at
				 FROM medical_records WHERE {$scope} ORDER BY created_at DESC LIMIT :limit OFFSET :offset"
			);
			foreach ($params as $key => $value) {
				$stmt->bindValue($key, $value, PDO::PARAM_INT);
			}
			$stmt->bindValue(':limit', max(1, min($limit, 100)), PDO::PARAM_INT);
			$stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
			$stmt->execute();
			return $this->reply(200, ['data' => $stmt->fetchAll()]);
		} catch (PDOException) {
			return $this->reply(500, ['error' => 'Unable to retrieve records.']);
		}
	}

	/** Retrieve one record, enforcing patient/clinician ownership. */
	public function show(array $actor, int $recordId): array
	{
		if (!$this->validActor($actor)) {
			return $this->reply(401, ['error' => 'Authentication required.']);
		}
		if ($recordId < 1) {
			return $this->reply(400, ['error' => 'Invalid record ID.']);
		}

		[$scope, $params] = $this->scope($actor);
		try {
			$stmt = $this->db->prepare(
				"SELECT id, patient_id, clinician_id, diagnosis, notes, treatment, created_at, updated_at
				 FROM medical_records WHERE id = :id AND {$scope}"
			);
			$stmt->execute([':id' => $recordId] + $params);
			$record = $stmt->fetch();
			return $record
				? $this->reply(200, ['data' => $record])
				: $this->reply(404, ['error' => 'Medical record not found.']);
		} catch (PDOException) {
			return $this->reply(500, ['error' => 'Unable to retrieve record.']);
		}
	}

	/** Get a patient's complete chronological medical history. */
	public function history(array $actor, int $patientId, int $limit = 100, int $offset = 0): array
	{
		if (!$this->validActor($actor)) {
			return $this->reply(401, ['error' => 'Authentication required.']);
		}
		if ($patientId < 1) {
			return $this->reply(400, ['error' => 'Invalid patient ID.']);
		}
		if ($actor['role'] === 'patient' && (int) $actor['id'] !== $patientId) {
			return $this->reply(403, ['error' => 'You may only view your own medical history.']);
		}

		$params = [':patient_id' => $patientId];
		$scope = 'patient_id = :patient_id';
		if ($actor['role'] === 'clinician') {
			$scope .= ' AND clinician_id = :actor_id';
			$params[':actor_id'] = $actor['id'];
		}

		try {
			$stmt = $this->db->prepare(
				"SELECT id, patient_id, clinician_id, diagnosis, notes, treatment, created_at, updated_at
				 FROM medical_records WHERE {$scope}
				 ORDER BY created_at ASC, id ASC LIMIT :limit OFFSET :offset"
			);
			foreach ($params as $key => $value) {
				$stmt->bindValue($key, $value, PDO::PARAM_INT);
			}
			$stmt->bindValue(':limit', max(1, min($limit, 500)), PDO::PARAM_INT);
			$stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
			$stmt->execute();

			$countStmt = $this->db->prepare("SELECT COUNT(*) FROM medical_records WHERE {$scope}");
			$countStmt->execute($params);

			return $this->reply(200, [
				'data' => $stmt->fetchAll(),
				'patient_id' => $patientId,
				'total' => (int) $countStmt->fetchColumn(),
			]);
		} catch (PDOException) {
			return $this->reply(500, ['error' => 'Unable to retrieve medical history.']);
		}
	}

	/** Create a record; only clinicians and administrators may write. */
	public function store(array $actor, array $input): array
	{
		if (!$this->validActor($actor)) {
			return $this->reply(401, ['error' => 'Authentication required.']);
		}
		if (!in_array($actor['role'], ['clinician', 'admin'], true)) {
			return $this->reply(403, ['error' => 'Insufficient permissions.']);
		}

		$patientId = filter_var($input['patient_id'] ?? null, FILTER_VALIDATE_INT);
		$fields = $this->fields($input, true);
		if (!$patientId || $patientId < 1 || isset($fields['error'])) {
			return $this->reply(422, ['error' => $fields['error'] ?? 'A valid patient_id is required.']);
		}

		try {
			$stmt = $this->db->prepare(
				'INSERT INTO medical_records (patient_id, clinician_id, diagnosis, notes, treatment, created_at, updated_at)
				 VALUES (:patient_id, :clinician_id, :diagnosis, :notes, :treatment, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
			);
			$stmt->execute([
				':patient_id' => $patientId,
				':clinician_id' => $actor['id'],
				':diagnosis' => $fields['diagnosis'],
				':notes' => $fields['notes'],
				':treatment' => $fields['treatment'],
			]);
			return $this->reply(201, ['id' => (int) $this->db->lastInsertId()]);
		} catch (PDOException) {
			return $this->reply(500, ['error' => 'Unable to create record.']);
		}
	}

	/** Update editable fields; clinicians can update only their own records. */
	public function update(array $actor, int $recordId, array $input): array
	{
		if (!$this->validActor($actor)) {
			return $this->reply(401, ['error' => 'Authentication required.']);
		}
		if (!in_array($actor['role'], ['clinician', 'admin'], true)) {
			return $this->reply(403, ['error' => 'Insufficient permissions.']);
		}
		if ($recordId < 1) {
			return $this->reply(400, ['error' => 'Invalid record ID.']);
		}

		$fields = $this->fields($input, false);
		if (isset($fields['error']) || $fields === []) {
			return $this->reply(422, ['error' => $fields['error'] ?? 'No editable fields supplied.']);
		}

		[$scope, $scopeParams] = $this->scope($actor);
		try {
			$sets = [];
			$params = [':id' => $recordId];
			foreach ($fields as $field => $value) {
				$sets[] = "{$field} = :{$field}";
				$params[":" . $field] = $value;
			}
			$sets[] = 'updated_at = CURRENT_TIMESTAMP';
			$stmt = $this->db->prepare(
				'UPDATE medical_records SET ' . implode(', ', $sets) . " WHERE id = :id AND {$scope}"
			);
			$stmt->execute($params + $scopeParams);
			return $stmt->rowCount() > 0
				? $this->reply(200, ['message' => 'Medical record updated.'])
				: $this->reply(404, ['error' => 'Medical record not found.']);
		} catch (PDOException) {
			return $this->reply(500, ['error' => 'Unable to update record.']);
		}
	}

	private function scope(array $actor): array
	{
		return match ($actor['role']) {
			'admin' => ['1 = 1', []],
			'clinician' => ['clinician_id = :actor_id', [':actor_id' => $actor['id']]],
			default => ['patient_id = :actor_id', [':actor_id' => $actor['id']]],
		};
	}

	private function validActor(array $actor): bool
	{
		return isset($actor['id'], $actor['role'])
			&& filter_var($actor['id'], FILTER_VALIDATE_INT) !== false
			&& $actor['id'] > 0
			&& in_array($actor['role'], ['patient', 'clinician', 'admin'], true);
	}

	private function fields(array $input, bool $requireDiagnosis): array
	{
		$result = [];
		foreach (self::FIELDS as $field) {
			if (!array_key_exists($field, $input)) {
				continue;
			}
			if (!is_string($input[$field]) || strlen($input[$field]) > 10000) {
				return ['error' => "Invalid {$field} value."];
			}
			$result[$field] = trim($input[$field]);
		}
		if ($requireDiagnosis && ($result['diagnosis'] ?? '') === '') {
			return ['error' => 'A diagnosis is required.'];
		}
		if ($requireDiagnosis) {
			$result += ['notes' => '', 'treatment' => ''];
		}
		return $result;
	}

	private function reply(int $status, array $body): array
	{
		return ['status' => $status, 'body' => $body];
	}
}
