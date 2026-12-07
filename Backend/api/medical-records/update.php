<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: PUT, PATCH, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'PATCH', 'POST'], true)) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

function sendJson(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

try {
    $body = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($body)) {
        sendJson(400, ['success' => false, 'message' => 'Invalid JSON request body']);
    }

    $recordId = filter_var($body['id'] ?? $body['record_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$recordId || $recordId < 1) {
        sendJson(422, ['success' => false, 'message' => 'A valid record id is required']);
    }

    $allowedFields = [
        'patient_id', 'doctor_id', 'visit_date', 'diagnosis', 'treatment',
        'notes', 'prescription', 'status'
    ];
    $updates = [];

    foreach ($allowedFields as $field) {
        if (array_key_exists($field, $body)) {
            $value = $body[$field];
            if (is_string($value)) {
                $value = trim($value);
            }
            $updates[$field] = $value;
        }
    }

    if ($updates === []) {
        sendJson(422, ['success' => false, 'message' => 'No valid fields provided for update']);
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1',
        $_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'medical_records'
    );
    $pdo = new PDO(
        $dsn,
        $_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root',
        $_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $pdo->beginTransaction();

    $setClause = implode(', ', array_map(static fn(string $field): string => '`' . $field . '` = :' . $field, array_keys($updates)));
    $stmt = $pdo->prepare("UPDATE medical_records SET $setClause, updated_at = CURRENT_TIMESTAMP WHERE id = :id");

    foreach ($updates as $field => $value) {
        $stmt->bindValue(':' . $field, $value);
    }
    $stmt->bindValue(':id', $recordId, PDO::PARAM_INT);
    $stmt->execute();

    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare('SELECT id FROM medical_records WHERE id = :id');
        $check->execute([':id' => $recordId]);
        if (!$check->fetchColumn()) {
            $pdo->rollBack();
            sendJson(404, ['success' => false, 'message' => 'Medical record not found']);
        }
    }

    $record = $pdo->prepare('SELECT * FROM medical_records WHERE id = :id');
    $record->execute([':id' => $recordId]);
    $updated = $record->fetch();

    $pdo->commit();
    sendJson(200, ['success' => true, 'message' => 'Medical record updated successfully', 'data' => $updated]);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($exception->getMessage());
    sendJson(500, ['success' => false, 'message' => 'Database operation failed']);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    sendJson(500, ['success' => false, 'message' => 'Internal server error']);
}
