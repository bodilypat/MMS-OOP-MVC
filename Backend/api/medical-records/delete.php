<?php
declare(strict_types=1);

// POST /api/medical-records/delete.php
// JSON body: {"record_id": 123, "reason": "..."}
// Requires a session established by the application and a PDO database setup.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$role = $_SESSION['role'] ?? '';
if (!$userId || !in_array($role, ['clinician', 'admin'], true)) {
    respond(401, ['error' => 'Authentication required']);
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$sessionCsrf = $_SESSION['csrf_token'] ?? '';
if (!is_string($csrf) || !is_string($sessionCsrf) || $sessionCsrf === '' || !hash_equals($sessionCsrf, $csrf)) {
    respond(403, ['error' => 'Invalid CSRF token']);
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    respond(400, ['error' => 'Request body must be valid JSON']);
}
$recordId = filter_var($body['record_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$reason = trim((string) ($body['reason'] ?? ''));
if (!$recordId || $reason === '' || strlen($reason) > 500) {
    respond(422, ['error' => 'record_id and a reason of 1–500 characters are required']);
}

try {
    $dsn = getenv('MEDICAL_RECORDS_DSN');
    if (!$dsn) {
        throw new RuntimeException('Database configuration is missing');
    }
    $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->beginTransaction();
    $query = $pdo->prepare('SELECT provider_user_id, deleted_at FROM medical_records WHERE id = :id FOR UPDATE');
    $query->execute(['id' => $recordId]);
    $record = $query->fetch(PDO::FETCH_ASSOC);

    // Hide records the caller is not allowed to manage.
    if (!$record || ($role !== 'admin' && (int) $record['provider_user_id'] !== $userId)) {
        $pdo->rollBack();
        respond(404, ['error' => 'Medical record not found']);
    }
    if ($record['deleted_at'] !== null) {
        $pdo->rollBack();
        respond(409, ['error' => 'Medical record is already deleted']);
    }

    $query = $pdo->prepare(
        'UPDATE medical_records
         SET deleted_at = CURRENT_TIMESTAMP, deleted_by = :user_id, deletion_reason = :reason
         WHERE id = :id AND deleted_at IS NULL'
    );
    $query->execute(['user_id' => $userId, 'reason' => $reason, 'id' => $recordId]);
    $pdo->commit();

    respond(200, ['success' => true]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Medical-record delete endpoint failed: ' . $e->getMessage());
    respond(500, ['error' => 'Unable to delete medical record']);
}