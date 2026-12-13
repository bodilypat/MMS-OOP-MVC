<?php
declare(strict_types=1);

/*
  OOP MVC Medical Management System
  Business Logic for Laboratory Services
  services/LaboratoryService.php
*/

namespace App\Backend\Services;

use PDO;

final class LaboratoryService
{
    public function __construct(private readonly PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function getTestResultsByPatientId(int $patientId): array
    {
        $query = $this->db->prepare('SELECT * FROM laboratory_tests WHERE patient_id = :patient_id');
        $query->execute(['patient_id' => $patientId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTestResultsByTestId(int $testId): array
    {
        $query = $this->db->prepare('SELECT * FROM laboratory_tests WHERE id = :test_id');
        $query->execute(['test_id' => $testId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTestResultByTestId(int $testId): ?array
    {
        $query = $this->db->prepare('SELECT * FROM laboratory_tests WHERE id = :test_id');
        $query->execute(['test_id' => $testId]);
        $result = $query->fetch(PDO::FETCH_ASSOC);

        return $result !== false ? $result : null;
    }

    public function getAllTestResults(): array
    {
        $query = $this->db->prepare('SELECT * FROM laboratory_tests');
        $query->execute();

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getTestResultsByPatientIdAndTestName(int $patientId, string $testName): array
    {
        $query = $this->db->prepare(
            'SELECT * FROM laboratory_tests
             WHERE patient_id = :patient_id AND test_name = :test_name'
        );
        $query->execute([
            'patient_id' => $patientId,
            'test_name' => $testName,
        ]);

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getMostRecentTestResultByPatientId(int $patientId): ?array
    {
        $query = $this->db->prepare(
            'SELECT * FROM laboratory_tests
             WHERE patient_id = :patient_id
             ORDER BY created_at DESC
             LIMIT 1'
        );
        $query->execute(['patient_id' => $patientId]);
        $result = $query->fetch(PDO::FETCH_ASSOC);

        return $result !== false ? $result : null;
    }

    public function addTestResult(
        int $patientId,
        string $testName,
        string $result,
        ?string $notes = null
    ): int {
        $query = $this->db->prepare(
            'INSERT INTO laboratory_tests (patient_id, test_name, result, notes, created_at)
             VALUES (:patient_id, :test_name, :result, :notes, CURRENT_TIMESTAMP)'
        );
        $query->execute([
            'patient_id' => $patientId,
            'test_name' => $testName,
            'result' => $result,
            'notes' => $notes,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function createTestResult(array $data): bool
    {
        $allowedFields = ['patient_id', 'test_name', 'result', 'notes'];
        $fields = array_values(array_intersect(array_keys($data), $allowedFields));

        if ($fields === []) {
            return false;
        }

        $placeholders = array_map(static fn(string $field): string => ':' . $field, $fields);
        $params = [];

        foreach ($fields as $field) {
            $params[$field] = $data[$field];
        }

        $query = $this->db->prepare(
            'INSERT INTO laboratory_tests (' . implode(', ', $fields) . ')
             VALUES (' . implode(', ', $placeholders) . ')'
        );

        return $query->execute($params);
    }

    public function updateTestResultByTestId(
        int $testId,
        string $testName,
        string $result,
        ?string $notes = null
    ): bool {
        $query = $this->db->prepare(
            'UPDATE laboratory_tests
             SET test_name = :test_name,
                 result = :result,
                 notes = :notes,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :test_id'
        );

        return $query->execute([
            'test_id' => $testId,
            'test_name' => $testName,
            'result' => $result,
            'notes' => $notes,
        ]);
    }

    public function deleteTestResultByTestId(int $testId): bool
    {
        $query = $this->db->prepare('DELETE FROM laboratory_tests WHERE id = :test_id');

        return $query->execute(['test_id' => $testId]);
    }

    public function deleteTestResultsByPatientId(int $patientId): bool
    {
        $query = $this->db->prepare('DELETE FROM laboratory_tests WHERE patient_id = :patient_id');

        return $query->execute(['patient_id' => $patientId]);
    }
}
