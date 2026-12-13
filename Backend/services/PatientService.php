<?php

declare(strict_types=1);

namespace Backend;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Patient registration and management rules backed by a `patients` table.
 * Expected columns: id, first_name, last_name, date_of_birth, gender, email,
 * phone, address, status, created_at, updated_at.
 */
final class PatientService
{
    private const ALLOWED_GENDERS = ['female', 'male', 'non_binary', 'other', 'prefer_not_to_say'];
    private const ALLOWED_STATUSES = ['active', 'inactive'];

    public function __construct(private readonly PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    /** Register a patient; email, when supplied, must be unique. */
    public function register(array $input): array
    {
        $patient = $this->validate($input, true);
        $patient['status'] = 'active';

        try {
            $statement = $this->db->prepare(
                'INSERT INTO patients (first_name, last_name, date_of_birth, gender, email, phone, address, status, created_at, updated_at)
                 VALUES (:first_name, :last_name, :date_of_birth, :gender, :email, :phone, :address, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
            );
            $statement->execute($patient);
        } catch (PDOException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                throw new InvalidArgumentException('A patient with this email already exists.', 0, $exception);
            }
            throw $exception;
        }

        return $this->getById((int) $this->db->lastInsertId());
    }

    /** Update only supported patient fields; an empty update is rejected. */
    public function update(int $id, array $input): array
    {
        $this->requireId($id);
        $this->getById($id);

        $allowed = ['first_name', 'last_name', 'date_of_birth', 'gender', 'email', 'phone', 'address'];
        $changes = array_intersect_key($input, array_flip($allowed));
        if ($changes === []) {
            throw new InvalidArgumentException('No supported fields were provided.');
        }

        $changes = $this->validate($changes, false);
        $sets = [];
        $params = ['id' => $id];
        foreach ($changes as $field => $value) {
            $sets[] = "{$field} = :{$field}";
            $params[$field] = $value;
        }
        $sets[] = 'updated_at = CURRENT_TIMESTAMP';

        try {
            $statement = $this->db->prepare('UPDATE patients SET ' . implode(', ', $sets) . ' WHERE id = :id');
            $statement->execute($params);
        } catch (PDOException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                throw new InvalidArgumentException('A patient with this email already exists.', 0, $exception);
            }
            throw $exception;
        }

        return $this->getById($id);
    }

    /** Mark a patient inactive rather than deleting their medical record. */
    public function deactivate(int $id): array
    {
        $this->requireId($id);
        $this->getById($id);
        $statement = $this->db->prepare(
            "UPDATE patients SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE id = :id"
        );
        $statement->execute(['id' => $id]);

        return $this->getById($id);
    }

    /** Reactivate a previously inactive patient. */
    public function activate(int $id): array
    {
        $this->requireId($id);
        $this->getById($id);
        $statement = $this->db->prepare(
            "UPDATE patients SET status = 'active', updated_at = CURRENT_TIMESTAMP WHERE id = :id"
        );
        $statement->execute(['id' => $id]);

        return $this->getById($id);
    }

    public function getById(int $id): array
    {
        $this->requireId($id);
        $statement = $this->db->prepare('SELECT * FROM patients WHERE id = :id');
        $statement->execute(['id' => $id]);
        $patient = $statement->fetch(PDO::FETCH_ASSOC);
        if ($patient === false) {
            throw new RuntimeException('Patient not found.');
        }

        return $patient;
    }

    /** Return a bounded, newest-first page of patients. */
    public function list(int $limit = 50, int $offset = 0, string $status = 'active'): array
    {
        if ($limit < 1 || $limit > 100 || $offset < 0) {
            throw new InvalidArgumentException('Limit must be 1–100 and offset must be non-negative.');
        }
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new InvalidArgumentException('Invalid patient status.');
        }

        $statement = $this->db->prepare(
            'SELECT * FROM patients WHERE status = :status ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':status', $status, PDO::PARAM_STR);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function validate(array $input, bool $requireNames): array
    {
        $fields = ['first_name', 'last_name', 'date_of_birth', 'gender', 'email', 'phone', 'address'];
        $data = array_intersect_key($input, array_flip($fields));

        foreach (['first_name', 'last_name'] as $required) {
            if ($requireNames && (!isset($data[$required]) || trim((string) $data[$required]) === '')) {
                throw new InvalidArgumentException("{$required} is required.");
            }
            if (array_key_exists($required, $data)) {
                $data[$required] = $this->text($data[$required], $required, 100, false);
            }
        }

        if (array_key_exists('date_of_birth', $data)) {
            $value = trim((string) $data['date_of_birth']);
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value || $date > new DateTimeImmutable('today')) {
                throw new InvalidArgumentException('date_of_birth must be a valid date no later than today (YYYY-MM-DD).');
            }
            $data['date_of_birth'] = $value;
        } elseif ($requireNames) {
            throw new InvalidArgumentException('date_of_birth is required.');
        }

        if (array_key_exists('gender', $data)) {
            $gender = strtolower(trim((string) $data['gender']));
            if ($gender !== '' && !in_array($gender, self::ALLOWED_GENDERS, true)) {
                throw new InvalidArgumentException('Invalid gender value.');
            }
            $data['gender'] = $gender === '' ? null : $gender;
        } elseif ($requireNames) {
            $data['gender'] = null;
        }

        if (array_key_exists('email', $data)) {
            $email = trim((string) $data['email']);
            if ($email !== '' && (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                throw new InvalidArgumentException('email must be a valid email address.');
            }
            $data['email'] = $email === '' ? null : strtolower($email);
        } elseif ($requireNames) {
            $data['email'] = null;
        }

        foreach (['phone' => 40, 'address' => 500] as $field => $maxLength) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->text($data[$field], $field, $maxLength, true);
            } elseif ($requireNames) {
                $data[$field] = null;
            }
        }

        return $data;
    }

    private function text(mixed $value, string $field, int $maxLength, bool $nullable): ?string
    {
        $text = trim((string) $value);
        if ($text === '' && $nullable) {
            return null;
        }
        if ($text === '' || strlen($text) > $maxLength) {
            throw new InvalidArgumentException("{$field} must be non-empty and no longer than {$maxLength} characters.");
        }

        return $text;
    }

    private function requireId(int $id): void
    {
        if ($id < 1) {
            throw new InvalidArgumentException('Patient ID must be a positive integer.');
        }
    }

    private function isUniqueConstraintViolation(PDOException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[0] ?? $exception->getCode()), ['23000', '23505'], true);
    }
}