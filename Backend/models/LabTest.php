<?php

/**
 * Lab test and result operations.
 */
class LabTest
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function create(array $data): int
    {
        $sql = 'INSERT INTO lab_tests
                    (patient_id, test_name, test_code, ordered_by, status, notes, ordered_at)
                VALUES
                    (:patient_id, :test_name, :test_code, :ordered_by, :status, :notes, :ordered_at)';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'patient_id' => $data['patient_id'],
            'test_name' => $data['test_name'],
            'test_code' => $data['test_code'] ?? null,
            'ordered_by' => $data['ordered_by'] ?? null,
            'status' => $data['status'] ?? 'pending',
            'notes' => $data['notes'] ?? null,
            'ordered_at' => $data['ordered_at'] ?? date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM lab_tests WHERE id = :id');
        $stmt->execute(['id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    public function forPatient(int $patientId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM lab_tests WHERE patient_id = :patient_id ORDER BY ordered_at DESC, id DESC'
        );
        $stmt->execute(['patient_id' => $patientId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateStatus(int $id, string $status): bool
    {
        $allowed = ['pending', 'collected', 'processing', 'completed', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Invalid laboratory test status.');
        }

        $stmt = $this->db->prepare('UPDATE lab_tests SET status = :status, updated_at = NOW() WHERE id = :id');
        return $stmt->execute(['status' => $status, 'id' => $id]);
    }

    public function addResult(int $labTestId, array $data): int
    {
        $sql = 'INSERT INTO lab_test_results
                    (lab_test_id, result_value, unit, reference_range, abnormal_flag,
                     remarks, performed_by, resulted_at)
                VALUES
                    (:lab_test_id, :result_value, :unit, :reference_range, :abnormal_flag,
                     :remarks, :performed_by, :resulted_at)';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'lab_test_id' => $labTestId,
            'result_value' => $data['result_value'],
            'unit' => $data['unit'] ?? null,
            'reference_range' => $data['reference_range'] ?? null,
            'abnormal_flag' => $data['abnormal_flag'] ?? null,
            'remarks' => $data['remarks'] ?? null,
            'performed_by' => $data['performed_by'] ?? null,
            'resulted_at' => $data['resulted_at'] ?? date('Y-m-d H:i:s'),
        ]);

        $this->updateStatus($labTestId, 'completed');
        return (int) $this->db->lastInsertId();
    }

    public function getResults(int $labTestId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM lab_test_results WHERE lab_test_id = :lab_test_id ORDER BY resulted_at DESC, id DESC'
        );
        $stmt->execute(['lab_test_id' => $labTestId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM lab_tests WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }
}
