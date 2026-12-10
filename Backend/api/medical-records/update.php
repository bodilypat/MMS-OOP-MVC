<!-- 
  OOP-MVC Medical Management System
  Backend/api/medical-records/update.php
  Handles API requests to update a specific medical record for the authenticated user.
-->
  
<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: PUT, PATCH, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'PATCH', 'POST'], true)) {
    header('Allow: PUT, PATCH, POST, OPTIONS');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

function sendJson(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $rawBody = (string) file_get_contents('php://input');
    $body = $rawBody === '' ? [] : json_decode($rawBody, true);

    if (!is_array($body) || json_last_error() !== JSON_ERROR_NONE) {
        sendJson(400, ['success' => false, 'message' => 'Invalid JSON request body']);
    }

    $rawRecordId = $body['id'] ?? $body['record_id'] ?? ($_GET['id'] ?? $_GET['record_id'] ?? null);
    $recordId = filter_var($rawRecordId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($recordId === false) {
        sendJson(422, ['success' => false, 'message' => 'A valid record id is required']);
    }

    $allowedFields = [
        'patient_id', 'doctor_id', 'visit_date', 'diagnosis', 'treatment',
        'notes', 'prescription', 'status'
    ];
    $updates = [];

    foreach ($allowedFields as $field) {
        if (!array_key_exists($field, $body)) {
            continue;
        }

        $value = $body[$field];
        if (is_string($value)) {
            $value = trim($value);
        }

        if (in_array($field, ['patient_id', 'doctor_id'], true) && $value !== null && $value !== '') {
            $validatedId = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($validatedId === false) {
                sendJson(422, ['success' => false, 'message' => "A valid {$field} is required"]);
            }
            $value = $validatedId;
        }

        $updates[$field] = $value === '' ? null : $value;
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
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $pdo->beginTransaction();

    $setClause = implode(', ', array_map(
        static fn(string $field): string => '`' . $field . '` = :' . $field,
        array_keys($updates)
    ));
    $stmt = $pdo->prepare("UPDATE medical_records SET {$setClause}, updated_at = CURRENT_TIMESTAMP WHERE id = :id");

    foreach ($updates as $field => $value) {
        if ($value === null) {
            $stmt->bindValue(':' . $field, null, PDO::PARAM_NULL);
        } elseif (in_array($field, ['patient_id', 'doctor_id'], true)) {
            $stmt->bindValue(':' . $field, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(':' . $field, $value, PDO::PARAM_STR);
        }
    }
    $stmt->bindValue(':id', $recordId, PDO::PARAM_INT);
    $stmt->execute();

    $check = $pdo->prepare('SELECT id FROM medical_records WHERE id = :id LIMIT 1');
    $check->execute([':id' => $recordId]);
    if ($check->fetchColumn() === false) {
        $pdo->rollBack();
        sendJson(404, ['success' => false, 'message' => 'Medical record not found']);
    }

    $record = $pdo->prepare('SELECT * FROM medical_records WHERE id = :id LIMIT 1');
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
