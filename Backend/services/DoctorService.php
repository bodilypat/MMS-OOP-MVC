<?php

namespace App\Services;

use PDO;

class DoctorService
{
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

        if ($specialty !== null && $specialty !== '') {
            $sql .= ' AND d.specialty = :specialty';
            $params['specialty'] = $specialty;
        }

        if ($status !== null && $status !== '') {
            $sql .= ' AND d.status = :status';
            $params['status'] = $status;
        }

        $sql .= ' ORDER BY u.name';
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

        if ($specialty !== null && $specialty !== '') {
            $sql .= ' AND d.specialty = :specialty';
            $params['specialty'] = $specialty;
        }

        if ($date !== null && $date !== '') {
            $dayName = date('l', strtotime($date));
            $sql .= ' AND EXISTS (
                SELECT 1 FROM doctor_availability da
                WHERE da.doctor_id = d.id
                  AND da.day_of_week = :day_of_week
            )';
            $params['day_of_week'] = $dayName;
        }

        $sql .= ' ORDER BY u.name';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDoctor(int $doctorId): ?array
    {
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

        $stmt = $this->pdo->prepare(
            'INSERT INTO doctors
             (user_id, specialty, license_number, phone, status, created_at, updated_at)
             VALUES (:user_id, :specialty, :license_number, :phone, :status, NOW(), NOW())'
        );
        $stmt->execute([
            'user_id' => $data['user_id'],
            'specialty' => $data['specialty'],
            'license_number' => $data['license_number'] ?? null,
            'phone' => $data['phone'] ?? null,
            'status' => $data['status'] ?? 'active',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateDoctor(int $doctorId, array $data): bool
    {
        $allowed = ['specialty', 'license_number', 'phone', 'status'];
        $fields = [];
        $params = ['id' => $doctorId];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $fields[] = $field . ' = :' . $field;
                $params[$field] = $data[$field];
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
        $this->pdo->beginTransaction();

        try {
            $delete = $this->pdo->prepare('DELETE FROM doctor_availability WHERE doctor_id = :doctor_id');
            $delete->execute(['doctor_id' => $doctorId]);

            $insert = $this->pdo->prepare(
                'INSERT INTO doctor_availability
                 (doctor_id, day_of_week, start_time, end_time)
                 VALUES (:doctor_id, :day_of_week, :start_time, :end_time)'
            );

            foreach ($availability as $slot) {
                if (empty($slot['day_of_week']) || empty($slot['start_time']) || empty($slot['end_time'])) {
                    throw new \InvalidArgumentException('Each availability slot requires day_of_week, start_time, and end_time');
                }

                if ($slot['end_time'] <= $slot['start_time']) {
                    throw new \InvalidArgumentException('end_time must be later than start_time');
                }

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
             ), start_time'
        );
        $stmt->execute(['doctor_id' => $doctorId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDoctorAvailability(int $doctorId): array
    {
        return $this->getAvailability($doctorId);
    }
}
