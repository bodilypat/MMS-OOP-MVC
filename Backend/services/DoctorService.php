<?php
/**
 * OOP-MVC Medical Management System (MMS)
 *
 * Service for handling doctor registration and management.
 *
 * services/DoctorService.php
 */
declare(strict_types=1);

namespace App\Services;

use PDO;

class DoctorService
{
    private const VALID_STATUSES = ['active', 'inactive'];

    public function __construct(private PDO $pdo)
    {
    }

    public function getAllDoctors(?string $specialty = null, ?string $status = null): array
    {
        $sql = 'SELECT d.*, u.name AS doctor_name, u.email
                FROM doctors d
                JOIN users u ON u.id = d.user_id
                WHERE 1 = 1';
        $params = [];

        $specialty = $specialty === null ? null : trim($specialty);
        if ($specialty !== null && $specialty !== '') {
            $sql .= ' AND d.specialty = :specialty';
            $params['specialty'] = $specialty;
        }

        $status = $status === null ? null : trim($status);
        if ($status !== null && $status !== '') {
            $sql .= ' AND d.status = :status';
            $params['status'] = $status;
        }

        $sql .= ' ORDER BY u.name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAvailableDoctors(?string $specialty = null, ?string $date = null): array
    {
        $sql = 'SELECT d.*, u.name AS doctor_name
                FROM doctors d
                JOIN users u ON u.id = d.user_id
                WHERE d.status = :status';
        $params = ['status' => 'active'];

        $specialty = $specialty === null ? null : trim($specialty);
        if ($specialty !== null && $specialty !== '') {
            $sql .= ' AND d.specialty = :specialty';
            $params['specialty'] = $specialty;
        }

        if ($date !== null && trim($date) !== '') {
            $date = trim($date);
            $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
            $errors = \DateTimeImmutable::getLastErrors();

            if (!$parsed || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
                || $parsed->format('Y-m-d') !== $date) {
                throw new \InvalidArgumentException('Invalid availability date; expected Y-m-d');
            }

            $sql .= ' AND EXISTS (
                SELECT 1 FROM doctor_availability da
                WHERE da.doctor_id = d.id
                  AND da.day_of_week = :day_of_week
                  AND da.start_time < da.end_time
            )';
            $params['day_of_week'] = $parsed->format('l');
        }

        $sql .= ' ORDER BY u.name ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDoctor(int $doctorId): ?array
    {
        if ($doctorId <= 0) {
            throw new \InvalidArgumentException('doctorId must be a positive integer');
        }

        $stmt = $this->pdo->prepare(
            'SELECT d.*, u.name AS doctor_name, u.email
             FROM doctors d
             JOIN users u ON u.id = d.user_id
             WHERE d.id = :id'
        );
        $stmt->execute(['id' => $doctorId]);

        $doctor = $stmt->fetch(PDO::FETCH_ASSOC);
        return $doctor ?: null;
    }

    public function getDoctorById(int $doctorId): ?array
    {
        return $this->getDoctor($doctorId);
    }

    public function createDoctor(array $data): int
    {
        if (empty($data['user_id']) || empty($data['specialty'])) {
            throw new \InvalidArgumentException('user_id and specialty are required');
        }

        $status = $data['status'] ?? 'active';
        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new \InvalidArgumentException('status must be active or inactive');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO doctors
             (user_id, specialty, license_number, phone, status, created_at, updated_at)
             VALUES (:user_id, :specialty, :license_number, :phone, :status, NOW(), NOW())'
        );
        $stmt->execute([
            'user_id' => (int) $data['user_id'],
            'specialty' => trim((string) $data['specialty']),
            'license_number' => $data['license_number'] ?? null,
            'phone' => $data['phone'] ?? null,
            'status' => $status,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateDoctor(int $doctorId, array $data): bool
    {
        $allowed = ['specialty', 'license_number', 'phone', 'status'];
        $fields = [];
        $params = ['id' => $doctorId];

        if (array_key_exists('status', $data)
            && !in_array($data['status'], self::VALID_STATUSES, true)) {
            throw new \InvalidArgumentException('status must be active or inactive');
        }

        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $fields[] = $field . ' = :' . $field;
                $params[$field] = $field === 'specialty' && is_string($data[$field])
                    ? trim($data[$field])
                    : $data[$field];
            }
        }

        if ($fields === []) {
            return false;
        }

        $fields[] = 'updated_at = NOW()';
        $sql = 'UPDATE doctors SET ' . implode(', ', $fields) . ' WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function deleteDoctor(int $doctorId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM doctors WHERE id = :id');
        return $stmt->execute(['id' => $doctorId]);
    }

    public function setAvailability(int $doctorId, array $availability): bool
    {
        $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $validatedSlots = [];

        foreach ($availability as $slot) {
            if (!is_array($slot)
                || empty($slot['day_of_week'])
                || empty($slot['start_time'])
                || empty($slot['end_time'])) {
                throw new \InvalidArgumentException('Each availability slot requires day_of_week, start_time, and end_time');
            }

            $day = trim((string) $slot['day_of_week']);
            $start = trim((string) $slot['start_time']);
            $end = trim((string) $slot['end_time']);

            if (!in_array($day, $validDays, true)) {
                throw new \InvalidArgumentException('Invalid day_of_week');
            }

            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $start)
                || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $end)) {
                throw new \InvalidArgumentException('Availability times must use HH:MM or HH:MM:SS format');
            }

            if (strcmp($end, $start) <= 0) {
                throw new \InvalidArgumentException('end_time must be later than start_time');
            }

            $validatedSlots[] = [
                'day_of_week' => $day,
                'start_time' => $start,
                'end_time' => $end,
            ];
        }

        $this->pdo->beginTransaction();

        try {
            $delete = $this->pdo->prepare('DELETE FROM doctor_availability WHERE doctor_id = :doctor_id');
            $delete->execute(['doctor_id' => $doctorId]);

            $insert = $this->pdo->prepare(
                'INSERT INTO doctor_availability
                 (doctor_id, day_of_week, start_time, end_time)
                 VALUES (:doctor_id, :day_of_week, :start_time, :end_time)'
            );

            foreach ($validatedSlots as $slot) {
                $insert->execute([
                    'doctor_id' => $doctorId,
                    'day_of_week' => $slot['day_of_week'],
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                ]);
            }

            $this->pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function setDoctorAvailability(int $doctorId, array $availability): bool
    {
        return $this->setAvailability($doctorId, $availability);
    }

    public function getAvailability(int $doctorId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT day_of_week, start_time, end_time
             FROM doctor_availability
             WHERE doctor_id = :doctor_id
             ORDER BY FIELD(day_of_week,
                 "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"
             ), start_time ASC'
        );
        $stmt->execute(['doctor_id' => $doctorId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDoctorAvailability(int $doctorId): array
    {
        return $this->getAvailability($doctorId);
    }
}
