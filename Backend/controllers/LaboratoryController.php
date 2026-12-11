<?php
declare(strict_types=1);

/**
 * Framework-neutral laboratory order controller.
 * The application should inject authentication and patient-access policies,
 * and map these response arrays to its HTTP framework's response type.
 */
final class LaboratoryController
{
    /** @var callable(int, int): bool */
    private $canAccessPatient;

    public function __construct(
        private PDO $database,
        callable $canAccessPatient
    ) {
        $this->canAccessPatient = $canAccessPatient;
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    /** List a patient's laboratory orders. */
    public function index(int $userId, int $patientId): array
    {
        if ($patientId < 1 || !$this->authorized($userId, $patientId)) {
            return $this->respond(403, ['error' => 'Access denied.']);
        }

        $query = $this->database->prepare(
            'SELECT id, patient_id, ordered_by, test_name, status, result, ordered_at, completed_at
             FROM laboratory_orders WHERE patient_id = :patient_id ORDER BY ordered_at DESC'
        );
        $query->execute(['patient_id' => $patientId]);

        return $this->respond(200, ['data' => $query->fetchAll()]);
    }

    /** View a single order. */
    public function show(int $userId, int $orderId): array
    {
        $order = $this->findOrder($orderId);
        if ($order === null) {
            return $this->respond(404, ['error' => 'Laboratory order not found.']);
        }
        if (!$this->authorized($userId, (int) $order['patient_id'])) {
            return $this->respond(403, ['error' => 'Access denied.']);
        }

        return $this->respond(200, ['data' => $order]);
    }

    /** Create a pending order. */
    public function store(int $userId, array $input): array
    {
        $patientId = filter_var($input['patient_id'] ?? null, FILTER_VALIDATE_INT);
        $rawTestName = $input['test_name'] ?? null;
        if ($patientId === false || $patientId < 1 || !is_string($rawTestName)) {
            return $this->respond(422, ['error' => 'Valid patient_id and test_name are required.']);
        }

        $testName = trim($rawTestName);
        if ($testName === '' || strlen($testName) > 200) {
            return $this->respond(422, ['error' => 'Valid patient_id and test_name are required.']);
        }
        if (!$this->authorized($userId, $patientId)) {
            return $this->respond(403, ['error' => 'Access denied.']);
        }

        $query = $this->database->prepare(
            "INSERT INTO laboratory_orders (patient_id, ordered_by, test_name, status, ordered_at)
             VALUES (:patient_id, :ordered_by, :test_name, 'pending', CURRENT_TIMESTAMP)"
        );
        $query->execute([
            'patient_id' => $patientId,
            'ordered_by' => $userId,
            'test_name' => $testName,
        ]);

        return $this->respond(201, ['data' => $this->findOrder((int) $this->database->lastInsertId())]);
    }

    /** Save a result and complete the order. */
    public function recordResult(int $userId, int $orderId, array $input): array
    {
        $rawResult = $input['result'] ?? null;
        if (!is_string($rawResult)) {
            return $this->respond(422, ['error' => 'A result of up to 10000 characters is required.']);
        }

        $result = trim($rawResult);
        if ($result === '' || strlen($result) > 10000) {
            return $this->respond(422, ['error' => 'A result of up to 10000 characters is required.']);
        }

        $order = $this->findOrder($orderId);
        if ($order === null) {
            return $this->respond(404, ['error' => 'Laboratory order not found.']);
        }
        if (!$this->authorized($userId, (int) $order['patient_id'])) {
            return $this->respond(403, ['error' => 'Access denied.']);
        }
        if ($order['status'] !== 'pending') {
            return $this->respond(409, ['error' => 'This laboratory order has already been completed.']);
        }

        $query = $this->database->prepare(
            "UPDATE laboratory_orders
             SET result = :result, status = 'completed', completed_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status = 'pending'"
        );
        $query->execute(['result' => $result, 'id' => $orderId]);

        if ($query->rowCount() !== 1) {
            return $this->respond(409, ['error' => 'This laboratory order is no longer pending.']);
        }

        return $this->respond(200, ['data' => $this->findOrder($orderId)]);
    }

    private function findOrder(int $orderId): ?array
    {
        if ($orderId < 1) {
            return null;
        }

        $query = $this->database->prepare(
            'SELECT id, patient_id, ordered_by, test_name, status, result, ordered_at, completed_at
             FROM laboratory_orders WHERE id = :id'
        );
        $query->execute(['id' => $orderId]);
        $order = $query->fetch();

        return $order === false ? null : $order;
    }

    private function authorized(int $userId, int $patientId): bool
    {
        return $userId > 0 && (bool) ($this->canAccessPatient)($userId, $patientId);
    }

    private function respond(int $status, array $body): array
    {
        return ['status' => $status, 'body' => $body];
    }
}