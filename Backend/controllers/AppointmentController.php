<?php

declare(strict_types=1);

namespace Backend\Controllers;

use PDO;
use InvalidArgumentException;
use RuntimeException;

/** Appointment CRUD controller for a medical management system. */
final class AppointmentController
{
	private const STATUSES = ['scheduled', 'confirmed', 'completed', 'cancelled'];

	public function __construct(private PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	}

	/** List only records visible to the authenticated user. */
	public function index(int $userId, string $role): array
	{
		$this->checkIdentity($userId, $role);
		if ($role === 'admin') {
			$query = $this->db->query('SELECT * FROM appointments ORDER BY appointment_date DESC');
		} else {
			$column = $role === 'doctor' ? 'doctor_id' : 'patient_id';
			$query = $this->db->prepare("SELECT * FROM appointments WHERE {$column} = :user_id ORDER BY appointment_date DESC");
			$query->execute(['user_id' => $userId]);
		}
		return $query->fetchAll();
	}

	public function show(int $id, int $userId, string $role): array
	{
		$this->checkIdentity($userId, $role);
		$appointment = $this->find($id);
		$this->authorize($appointment, $userId, $role);
		return $appointment;
	}

	/** Patients book for themselves; admins can specify a patient_id. */
	public function store(array $data, int $userId, string $role): array
	{
		$this->checkIdentity($userId, $role);
		if (!in_array($role, ['patient', 'admin'], true)) {
			throw new RuntimeException('Only patients and admins may book appointments.');
		}

		$patientId = $role === 'admin' ? $this->positiveId($data['patient_id'] ?? null, 'patient_id') : $userId;
		$doctorId = $this->positiveId($data['doctor_id'] ?? null, 'doctor_id');
		$date = $this->futureDate($data['appointment_date'] ?? null);
		$reason = $this->reason($data['reason'] ?? null);

		$query = $this->db->prepare(
			'INSERT INTO appointments (patient_id, doctor_id, appointment_date, reason, status, created_at, updated_at)
			 VALUES (:patient_id, :doctor_id, :appointment_date, :reason, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
		);
		$query->execute([
			'patient_id' => $patientId,
			'doctor_id' => $doctorId,
			'appointment_date' => $date,
			'reason' => $reason,
			'status' => 'scheduled',
		]);
		return $this->find((int) $this->db->lastInsertId());
	}

	public function update(int $id, array $data, int $userId, string $role): array
	{
		$this->checkIdentity($userId, $role);
		$appointment = $this->find($id);
		$this->authorize($appointment, $userId, $role);
		$sets = [];
		$params = ['id' => $id];

		if (array_key_exists('appointment_date', $data)) {
			$sets[] = 'appointment_date = :appointment_date';
			$params['appointment_date'] = $this->futureDate($data['appointment_date']);
		}
		if (array_key_exists('reason', $data)) {
			$sets[] = 'reason = :reason';
			$params['reason'] = $this->reason($data['reason']);
		}
		if (array_key_exists('status', $data)) {
			if (!in_array($role, ['doctor', 'admin'], true)) {
				throw new RuntimeException('Only doctors or admins may update appointment status.');
			}
			if (!is_string($data['status']) || !in_array($data['status'], self::STATUSES, true)) {
				throw new InvalidArgumentException('Invalid appointment status.');
			}
			$sets[] = 'status = :status';
			$params['status'] = $data['status'];
		}
		if ($sets === []) {
			throw new InvalidArgumentException('No supported update fields provided.');
		}

		$sets[] = 'updated_at = CURRENT_TIMESTAMP';
		$query = $this->db->prepare('UPDATE appointments SET ' . implode(', ', $sets) . ' WHERE id = :id');
		$query->execute($params);
		return $this->find($id);
	}

	/** Soft-delete by marking the appointment cancelled. */
	public function destroy(int $id, int $userId, string $role): array
	{
		$this->checkIdentity($userId, $role);
		$appointment = $this->find($id);
		$this->authorize($appointment, $userId, $role);
		if ($appointment['status'] === 'completed') {
			throw new RuntimeException('Completed appointments cannot be cancelled.');
		}
		$query = $this->db->prepare(
			'UPDATE appointments SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
		);
		$query->execute(['status' => 'cancelled', 'id' => $id]);
		return $this->find($id);
	}

	private function find(int $id): array
	{
		if ($id < 1) {
			throw new InvalidArgumentException('Appointment ID must be positive.');
		}
		$query = $this->db->prepare('SELECT * FROM appointments WHERE id = :id');
		$query->execute(['id' => $id]);
		$row = $query->fetch();
		if ($row === false) {
			throw new RuntimeException('Appointment not found.');
		}
		return $row;
	}

	private function authorize(array $appointment, int $userId, string $role): void
	{
		$allowed = $role === 'admin'
			|| ($role === 'doctor' && (int) $appointment['doctor_id'] === $userId)
			|| ($role === 'patient' && (int) $appointment['patient_id'] === $userId);
		if (!$allowed) {
			throw new RuntimeException('You are not authorized to access this appointment.');
		}
	}

	private function checkIdentity(int $userId, string $role): void
	{
		if ($userId < 1 || !in_array($role, ['patient', 'doctor', 'admin'], true)) {
			throw new RuntimeException('Authentication is required.');
		}
	}

	private function positiveId(mixed $value, string $field): int
	{
		$id = filter_var($value, FILTER_VALIDATE_INT);
		if ($id === false || $id < 1) {
			throw new InvalidArgumentException($field . ' must be a positive integer.');
		}
		return $id;
	}

	private function futureDate(mixed $value): string
	{
		if (!is_string($value)) {
			throw new InvalidArgumentException('appointment_date must be a valid future date.');
		}
		try {
			$date = new \DateTimeImmutable($value);
		} catch (\Exception) {
			throw new InvalidArgumentException('appointment_date must be a valid future date.');
		}
		if ($date <= new \DateTimeImmutable()) {
			throw new InvalidArgumentException('Appointment date must be in the future.');
		}
		return $date->format('Y-m-d H:i:s');
	}

	private function reason(mixed $value): string
	{
		if (!is_string($value)) {
			throw new InvalidArgumentException('reason is required.');
		}
		$reason = trim($value);
		if ($reason === '' || strlen($reason) > 1000) {
			throw new InvalidArgumentException('reason must be between 1 and 1000 characters.');
		}
		return $reason;
	}
}
